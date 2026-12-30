<?php

declare(strict_types=1);

namespace DigisellerRosKassa;

final class Module
{
    /** Keeps Digiseller invoices apart from other orders of the same RosKassa shop. */
    private const ORDER_PREFIX = 'digiseller-';

    private array $config;
    private Http $http;
    private RosKassaApi $roskassa;

    public function __construct(array $config, ?Http $http = null)
    {
        foreach (['module_url', 'roskassa_shop_id', 'roskassa_secret_key', 'roskassa_api_key', 'digiseller_secret', 'roskassa_url', 'digiseller_callback'] as $key) {
            if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                throw new ModuleException('config.php: "' . $key . '" is empty', 500);
            }
            $config[$key] = trim($config[$key]);
        }
        foreach (['module_url', 'roskassa_url', 'digiseller_callback'] as $key) {
            if (strpos($config[$key], 'https://') !== 0) {
                throw new ModuleException('config.php: "' . $key . '" must start with https://', 500);
            }
        }
        $config['module_url'] = rtrim($config['module_url'], '/');
        $config['roskassa_url'] = rtrim($config['roskassa_url'], '/');

        $this->config = $config;
        $this->http = $http ?? new Http();
        $this->roskassa = new RosKassaApi($config['roskassa_url'], $config['roskassa_shop_id'], $config['roskassa_api_key'], $this->http);
    }

    /** Step 1. Digiseller sends the buyer here; returns the address to redirect the buyer to. */
    public function paymentUrl(array $post): string
    {
        $invoice = $this->invoice($post);
        $paymentId = self::text($post, 'payment_id');
        $signed = $invoice + ['payment_id' => $paymentId];
        $this->requireDigisellerSignature($signed, $post);

        $returnUrl = $this->returnUrl($post);
        if ($this->isSettled($invoice)) {
            if ($returnUrl !== '') {
                return $returnUrl;
            }
            throw new ModuleException('This order is already paid', 409);
        }

        $params = [
            'shop_id'  => $this->config['roskassa_shop_id'],
            'amount'   => $invoice['amount'],
            'currency' => $invoice['currency'],
            'order_id' => self::ORDER_PREFIX . $invoice['invoice_id'],
        ];
        $params['sign'] = Signature::roskassa($params, $this->config['roskassa_secret_key']);

        $params['notify_url'] = $this->config['module_url'] . '/notify.php';
        $params['lang'] = stripos(self::text($post, 'lang'), 'en') === 0 ? 'en' : 'ru';

        $email = self::text($post, 'email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $params['email'] = $email;
        }
        $method = (int) ($this->config['payment_methods'][$paymentId] ?? 0);
        if ($method > 0) {
            $params['payment_system'] = $method;
        }

        return $this->config['roskassa_url'] . '/pay/?' . Signature::query($params);
    }

    /** Allowed return_url from a payment request or from the cookie, otherwise an empty string. */
    public function returnUrl(array $input): string
    {
        $url = self::text($input, 'return_url');
        if ($url === '' || $this->isAllowedReturnUrl($url)) {
            return $url;
        }
        $this->log('return_url host is not in return_hosts: ' . (string) parse_url($url, PHP_URL_HOST));
        return '';
    }

    /** Cookie that remembers where to return the buyer; accepts "12345" and "digiseller-12345". */
    public static function returnCookie(array $input, string $key): string
    {
        $id = self::text($input, $key);
        $id = strpos($id, self::ORDER_PREFIX) === 0 ? substr($id, strlen(self::ORDER_PREFIX)) : $id;
        return preg_match('/^\d{1,20}$/D', $id) ? 'digiseller_return_' . $id : '';
    }

    /** Step 2. RosKassa reports a payment; it is confirmed via the API and passed to Digiseller. */
    public function handleNotification(array $post): void
    {
        $sign = self::text($post, 'sign');
        unset($post['sign']);

        // The payment form is signed with the same key and algorithm, and its signature is visible
        // to the buyer. "id" and "status" exist only in real notifications, so they are mandatory.
        foreach (['id', 'status', 'shop_id', 'order_id', 'amount', 'currency'] as $key) {
            if (self::text($post, $key) === '') {
                throw new ModuleException('Missing field: ' . $key, 400);
            }
        }
        if (!Signature::checkRosKassa($post, $this->config['roskassa_secret_key'], $sign)) {
            throw new ModuleException('Wrong signature', 403);
        }
        if (!hash_equals($this->config['roskassa_shop_id'], (string) $post['shop_id'])) {
            throw new ModuleException('Wrong shop', 403);
        }
        if (!empty($post['test'])) {
            throw new ModuleException('Test payments are not accepted', 400);
        }
        if (!preg_match('/^' . self::ORDER_PREFIX . '(\d{1,20})$/D', (string) $post['order_id'], $m)) {
            throw new ModuleException('Not a Digiseller order', 400);
        }

        $amount = self::money($post['amount']);
        $currency = (string) $post['currency'];

        // The notification is only a trigger. The RosKassa API decides whether the order is paid.
        $status = $this->roskassa->status((string) $post['order_id'], $amount, $currency, true);
        if ($status === 'wait') {
            throw new ModuleException('Payment is not confirmed by RosKassa', 409);
        }
        $this->sendToDigiseller($m[1], $amount, $currency, $status);
    }

    /** Step 3. Digiseller asks for the status itself; returns the signed answer. */
    public function statusResponse(array $get): array
    {
        $invoice = $this->invoice($get);
        $this->requireDigisellerSignature($invoice + ['seller_id' => self::text($get, 'seller_id')], $get);

        $status = $this->roskassa->status(self::ORDER_PREFIX . $invoice['invoice_id'], $invoice['amount'], $invoice['currency']);

        $answer = $invoice + ['status' => $status];
        $answer['signature'] = Signature::digiseller($answer, $this->config['digiseller_secret']);
        $answer['error'] = '';
        $answer['integrator'] = 'RosKassa';
        return $answer;
    }

    /** Last answer of Digiseller, for bin/resend.php. */
    public string $lastAnswer = '';

    /** Manual re-send for a stuck payment (bin/resend.php). Returns the status that was sent. */
    public function resend(string $invoiceId): string
    {
        if (!preg_match('/^\d{1,20}$/D', $invoiceId)) {
            throw new ModuleException('Invoice number must contain digits only', 400);
        }
        $order = $this->roskassa->settled(self::ORDER_PREFIX . $invoiceId, true, 1000);
        if ($order === null) {
            return 'wait';
        }
        $this->sendToDigiseller($invoiceId, $order['amount'], $order['currency'], $order['status']);
        return $order['status'];
    }

    public function checkRosKassa(): void
    {
        $this->roskassa->ping();
    }

    public function log(string $message): void
    {
        $line = 'digiseller-roskassa: ' . (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message);
        $file = (string) ($this->config['log_file'] ?? '');
        if ($file === '' || @file_put_contents($file, date('c') . ' ' . $line . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            error_log($line);
        }
    }

    /**
     * "10", "10.5", 10.0 → "10.00". Rejects anything that does not fit two decimals.
     *
     * @param mixed $value
     */
    public static function money($value): string
    {
        if (is_float($value)) {
            $rounded = number_format($value, 2, '.', '');
            // Allow only the error of the float itself, so that 10.001 is still refused.
            $value = abs($value - (float) $rounded) <= abs($value) * 1e-15 ? $rounded : '';
        }
        $value = (string) $value;
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2})0*)?$/D', $value, $m)) {
            throw new ModuleException('Wrong amount', 400);
        }
        return (ltrim($m[1], '0') ?: '0') . '.' . str_pad($m[2] ?? '', 2, '0');
    }

    /** Keeps the buyer from paying twice, and repeats the status in case Digiseller has missed it. */
    private function isSettled(array $invoice): bool
    {
        try {
            $order = $this->roskassa->settled(self::ORDER_PREFIX . $invoice['invoice_id'], false);
        } catch (ModuleException $e) {
            // Unknown is not "unpaid": taking the money twice is worse than asking to retry.
            // Only a very busy shop, where an earlier attempt cannot be searched for, may go on.
            if ($e->getCode() !== RosKassaApi::SEARCH_LIMIT) {
                throw $e;
            }
            $this->log($e->getMessage());
            return false;
        }
        if ($order === null) {
            return false;
        }
        try {
            $this->sendToDigiseller($invoice['invoice_id'], $order['amount'], $order['currency'], $order['status']);
        } catch (ModuleException $e) {
            $this->log($e->getMessage());
        }
        return true;
    }

    private function sendToDigiseller(string $invoiceId, string $amount, string $currency, string $status): void
    {
        $params = ['invoice_id' => $invoiceId, 'amount' => $amount, 'currency' => $currency, 'status' => $status];
        $params['signature'] = Signature::digiseller($params, $this->config['digiseller_secret']);
        $params['integrator'] = 'RosKassa';
        $url = $this->config['digiseller_callback'] . '?' . Signature::query($params);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $response = $this->http->request('GET', $url);
            $this->lastAnswer = 'HTTP ' . $response['code'] . ' ' . substr($response['body'], 0, 200);
            $this->log("invoice $invoiceId $status: Digiseller answered $this->lastAnswer");
            if ($response['code'] >= 200 && $response['code'] < 300) {
                return;
            }
            if ($attempt < 3) {
                usleep(500000 * $attempt);
            }
        }
        throw new ModuleException('Digiseller did not accept the status', 502);
    }

    /** @return array{invoice_id:string, amount:string, currency:string} */
    private function invoice(array $input): array
    {
        $invoice = [
            'invoice_id' => self::text($input, 'invoice_id'),
            'amount'     => self::text($input, 'amount'),
            'currency'   => self::text($input, 'currency'),
        ];
        if (!preg_match('/^\d{1,20}$/D', $invoice['invoice_id'])
            || !preg_match('/^\d{1,12}\.\d{2}$/D', $invoice['amount'])
            || (float) $invoice['amount'] <= 0
            || !in_array($invoice['currency'], ['RUB', 'USD', 'EUR'], true)
        ) {
            throw new ModuleException('Wrong invoice_id, amount or currency', 400);
        }
        return $invoice;
    }

    private function requireDigisellerSignature(array $signed, array $input): void
    {
        if (!Signature::checkDigiseller($signed, $this->config['digiseller_secret'], self::text($input, 'signature'))) {
            $this->log('wrong Digiseller signature, received fields: ' . substr(implode(',', array_keys($input)), 0, 300));
            throw new ModuleException('Wrong signature', 403);
        }
    }

    /** return_url is not covered by the Digiseller signature, hence the list of allowed hosts. */
    private function isAllowedReturnUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        foreach ((array) ($this->config['return_hosts'] ?? []) as $allowed) {
            if ($host === $allowed || substr($host, -strlen('.' . $allowed)) === '.' . $allowed) {
                return true;
            }
        }
        return false;
    }

    private static function text(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        return is_scalar($value) ? (string) $value : '';
    }
}
