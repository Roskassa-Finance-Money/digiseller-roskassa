<?php

declare(strict_types=1);

namespace DigisellerRosKassa;

final class RosKassaApi
{
    private const STATUS_NONE = -1;
    private const STATUS_PAID = 1;
    private const STATUS_REFUNDED = 8;
    private const PAGE = 100;
    private const MAX_PAGES = 20;
    private const SEARCH_DAYS = 30;

    /** Exception code: the paid orders are too many to search through. */
    public const SEARCH_LIMIT = 504;

    private string $url;
    private string $shopId;
    private string $apiKey;
    private Http $http;

    public function __construct(string $url, string $shopId, string $apiKey, Http $http)
    {
        $this->url = rtrim($url, '/');
        $this->shopId = $shopId;
        $this->apiKey = $apiKey;
        $this->http = $http;
    }

    /**
     * Status of an order in Digiseller terms: paid | refunded | wait.
     *
     * A buyer can open the payment page twice and pay the first attempt, so there may be
     * several RosKassa orders per invoice. The "order" method returns only the newest one;
     * if it is not paid, paid orders are searched back to 30 days before that attempt, or,
     * when a payment is known to exist ($deep), as far as MAX_PAGES allows.
     */
    public function status(string $orderId, string $amount, string $currency, bool $deep = false): string
    {
        $newest = $this->call('order', ['payment_id' => $orderId]);
        if ($newest === null) {
            return 'wait';
        }
        if ($this->matches($newest, $orderId, $amount, $currency) && (int) $newest['status'] === self::STATUS_PAID) {
            return 'paid';
        }

        if ($this->earlierPaid($newest, $orderId, $amount, $currency, $deep) !== null) {
            return 'paid';
        }

        if ($this->matches($newest, $orderId, $amount, $currency) && (int) $newest['status'] === self::STATUS_REFUNDED) {
            return 'refunded';
        }
        return 'wait';
    }

    private function earlierPaid(array $newest, string $orderId, ?string $amount, ?string $currency, bool $deep, int $maxPages = self::MAX_PAGES): ?array
    {
        $created = strtotime((string) ($newest['date_created'] ?? ''));
        $oldest = $deep || $created === false ? '' : date('Y-m-d H:i:s', $created - self::SEARCH_DAYS * 86400);

        for ($page = 0; $page < $maxPages; $page++) {
            // Despite its name, the API parameter "page" is a row offset.
            $orders = $this->call('orders', ['status' => self::STATUS_PAID, 'page' => $page * self::PAGE]) ?? [];
            foreach ($orders as $order) {
                if (is_array($order)
                    && $this->matches($order, $orderId, $amount, $currency)
                    && (int) $order['status'] === self::STATUS_PAID
                ) {
                    return $order;
                }
            }
            $last = end($orders);
            if (count($orders) < self::PAGE || (is_array($last) && (string) ($last['date_created'] ?? '') < $oldest)) {
                return null;
            }
        }
        throw new ModuleException('Too many orders to search, check the payment in RosKassa', self::SEARCH_LIMIT);
    }

    /**
     * The paid order of an invoice, otherwise the newest one if it was refunded.
     * The amount and currency are not known in advance: the buyer may have changed the currency.
     *
     * @param bool $deep     search without the date limit
     * @param int  $maxPages give up with SEARCH_LIMIT after this many pages of 100 paid orders
     * @return array{status:string, amount:string, currency:string}|null null when there is no payment
     */
    public function settled(string $orderId, bool $deep, int $maxPages = self::MAX_PAGES): ?array
    {
        $newest = $this->call('order', ['payment_id' => $orderId]);
        if ($newest === null) {
            return null;
        }
        $valid = $this->matches($newest, $orderId, null, null);
        $status = $valid ? (int) $newest['status'] : self::STATUS_NONE;

        $paid = $status === self::STATUS_PAID ? $newest : $this->earlierPaid($newest, $orderId, null, null, $deep, $maxPages);
        $order = $paid ?? ($status === self::STATUS_REFUNDED ? $newest : null);
        return $order === null ? null : [
            'status'   => $paid !== null ? 'paid' : 'refunded',
            'amount'   => Module::money($order['amount']),
            'currency' => (string) $order['currency'],
        ];
    }

    /** Throws if the keys are wrong or the API is unavailable. */
    public function ping(): void
    {
        $this->call('shops', []);
    }

    private function matches(array $order, string $orderId, ?string $amount, ?string $currency): bool
    {
        return isset($order['order_id'], $order['status'], $order['amount'], $order['currency'], $order['test_order'])
            && (string) $order['order_id'] === $orderId
            && (int) $order['test_order'] === 0
            && ($amount === null || Module::money($order['amount']) === $amount)
            && ($currency === null || (string) $order['currency'] === $currency);
    }

    /** @return array|null null when RosKassa has no such order */
    private function call(string $method, array $params): ?array
    {
        $body = (string) json_encode(['shop_id' => $this->shopId, 'nonce' => (int) (microtime(true) * 1000)] + $params);
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . hash_hmac('sha256', $body, $this->apiKey),
        ];

        $response = $this->http->request('POST', $this->url . '/api/' . $method . '/', $body, $headers);
        $json = json_decode($response['body'], true);

        if (is_array($json) && ($json['type'] ?? '') === 'success' && is_array($json['data'] ?? null)) {
            return $json['data'];
        }
        if (is_array($json) && ($json['type'] ?? '') === 'error' && ($json['desc'] ?? '') === 'Order not found') {
            return null;
        }

        // Anything else is "unknown", never "not paid".
        $reason = is_array($json) && is_string($json['desc'] ?? null) ? $json['desc'] : 'HTTP ' . $response['code'];
        throw new ModuleException('RosKassa API: ' . substr($reason, 0, 200), 503);
    }
}
