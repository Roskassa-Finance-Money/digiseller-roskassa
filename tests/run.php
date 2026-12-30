<?php

declare(strict_types=1);

// No dependencies: php tests/run.php. Nothing here touches the network.

require dirname(__DIR__) . '/src/bootstrap.php';

use DigisellerRosKassa\Http;
use DigisellerRosKassa\Module;
use DigisellerRosKassa\ModuleException;
use DigisellerRosKassa\Signature;

final class FakeHttp extends Http
{
    public array $orders = [];      // RosKassa orders, newest first
    public array $sent = [];        // statuses received by "Digiseller"
    public array $digisellerCodes = [];
    public bool $roskassaDown = false;

    public function request(string $method, string $url, string $body = '', array $headers = []): array
    {
        if (strpos($url, 'https://oplata.info/') === 0) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $this->sent[] = $query;
            return ['code' => array_shift($this->digisellerCodes) ?? 200, 'body' => 'ok'];
        }
        if ($this->roskassaDown) {
            return ['code' => 0, 'body' => ''];
        }
        same('Authorization: Bearer ' . hash_hmac('sha256', $body, 'api-key'), $headers[1], 'API request is signed');
        $request = json_decode($body, true);
        if (substr($url, -7) === '/order/') {
            foreach ($this->orders as $order) {
                if ($order['order_id'] === $request['payment_id']) {
                    return self::json('success', $order);
                }
            }
            return self::json('error', [], 'Order not found');
        }
        $found = array_values(array_filter($this->orders, static fn ($o) => $o['status'] === $request['status']));
        $found = array_slice($found, $request['page'], 100);
        return $found ? self::json('success', $found) : self::json('error', [], 'Order not found');
    }

    private static function json(string $type, array $data, string $desc = ''): array
    {
        return ['code' => 200, 'body' => json_encode(['type' => $type, 'desc' => $desc, 'data' => $data])];
    }
}

$checks = 0;
function same($expected, $actual, string $name): void
{
    global $checks;
    $checks++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: $name\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true) . "\n");
        exit(1);
    }
}
function fails(int $code, callable $fn, string $name): void
{
    try {
        $fn();
    } catch (ModuleException $e) {
        same($code, $e->getCode(), $name . ' (' . $e->getMessage() . ')');
        return;
    }
    same('exception', 'no exception', $name);
}
function order(array $o = []): array
{
    return $o + ['order_id' => 'digiseller-12345', 'status' => 1, 'amount' => 10, 'currency' => 'USD', 'test_order' => 0, 'date_created' => '2026-01-10 00:00:00'];
}
function notification(array $n = []): array
{
    $n += ['id' => 'abc', 'shop_id' => 'SHOP', 'date_created' => '2026-01-01 00:00:00', 'date_payed' => '2026-01-01 00:01:00',
        'status' => '1', 'payment_system' => '63', 'currency_id' => '2', 'currency' => 'USD', 'amount' => '10', 'fee' => '0.3',
        'order_id' => 'digiseller-12345', 'public_key' => 'SHOP'];
    return $n + ['sign' => Signature::roskassa($n, 'roskassa-secret')];
}
function payment(array $p = []): array
{
    $p += ['invoice_id' => '12345', 'amount' => '10.00', 'currency' => 'USD', 'payment_id' => '8'];
    $signature = Signature::digiseller($p, 'ds-secret');
    return $p + ['signature' => $signature, 'description' => 'товар', 'lang' => 'en-US', 'email' => 'buyer@example.com',
        'return_url' => 'https://www.oplata.info/info/buy.asp?id_i=12345&uid=FB49'];
}

ini_set('error_log', '/dev/null');
$config = ['module_url' => 'https://shop.example/ds/', 'roskassa_shop_id' => 'SHOP', 'roskassa_secret_key' => 'roskassa-secret',
    'roskassa_api_key' => 'api-key', 'digiseller_secret' => 'ds-secret', 'payment_methods' => [8 => 63]] + require dirname(__DIR__) . '/config.example.php';
$make = static function () use ($config): array {
    $http = new FakeHttp();
    return [new Module($config, $http), $http];
};

// Signatures: strings from the Digiseller and RosKassa documentation
same(hash_hmac('sha256', 'amount:10.00;currency:USD;invoice_id:12345;seller_id:8531;', 'k'),
    Signature::digiseller(['invoice_id' => '12345', 'amount' => '10.00', 'currency' => 'USD', 'seller_id' => '8531'], 'k'), 'Digiseller string');
same(md5('amount=100&currency=RUB&order_id=123&shop_id=D0F9' . 'k'),
    Signature::roskassa(['shop_id' => 'D0F9', 'amount' => 100, 'currency' => 'RUB', 'order_id' => '123'], 'k'), 'RosKassa string');
ini_set('arg_separator.output', '&amp;');
same('a=1&b=2', Signature::query(['a' => 1, 'b' => 2]), 'hosting settings do not change signatures');
same(false, Signature::checkDigiseller([], '', Signature::digiseller([], '')), 'empty Digiseller key is refused');
same(false, Signature::checkRosKassa([], '', Signature::roskassa([], '')), 'empty RosKassa key is refused');

// Amounts
foreach ([['10', '10.00'], ['10.5', '10.50'], [10.5, '10.50'], [67108864.01, '67108864.01'], [999999999999.99, '999999999999.99'], [0.07, '0.07'], [805.77, '805.77'], [1000, '1000.00'], ['64.18000000', '64.18'], ['0.01', '0.01']] as [$in, $out]) {
    same($out, Module::money($in), 'money ' . $in);
}
foreach (['', 10.001, 100000.001, -1.5, NAN, INF, '-1', '1e3', '10.001', '1,5', "10\n"] as $bad) {
    fails(400, static fn () => Module::money($bad), 'bad money ' . var_export($bad, true));
}

// Step 1: payment
[$module] = $make();
$url = $module->paymentUrl(payment());
parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
same(0, strpos($url, 'https://roskassa.net/pay/?'), 'payment page');
same(md5('amount=10.00&currency=USD&order_id=digiseller-12345&shop_id=SHOP' . 'roskassa-secret'), $q['sign'], 'payment sign');
same(['63', 'en', 'buyer@example.com', 'https://shop.example/ds/notify.php'],
    [$q['payment_system'], $q['lang'], $q['email'], $q['notify_url']], 'payment fields');
same(payment()['return_url'], $module->returnUrl(payment()), 'Digiseller return_url');
same(true, (bool) $module->paymentUrl(['signature' => strtoupper(payment()['signature'])] + payment()), 'upper-case signature');
fails(403, static fn () => $module->paymentUrl(['amount' => '0.01'] + payment()), 'changed amount');
fails(403, static fn () => $module->paymentUrl(['payment_id' => '9'] + payment()), 'changed method');
fails(400, static fn () => $module->paymentUrl([]), 'empty request');
fails(400, static fn () => $module->paymentUrl(['invoice_id' => ['1']] + payment()), 'array instead of a string');
foreach (['https://evil.example/', 'https://oplata.info.evil.example/', 'https://eviloplata.info/', 'http://oplata.info/', 'https://oplata.info@evil.example/'] as $bad) {
    same('', $module->returnUrl(['return_url' => $bad]), 'foreign return_url ' . $bad);
}

[$module, $http] = $make();
$http->orders = [order()];
same(payment()['return_url'], $module->paymentUrl(payment()), 'a paid invoice is not charged again');
same('paid', $http->sent[0]['status'], 'and its status is repeated');
$http->sent = [];
$http->orders = [order(['status' => 0, 'amount' => 900, 'currency' => 'RUB']), order()];
same(payment()['return_url'], $module->paymentUrl(payment(['amount' => '900.00', 'currency' => 'RUB'])), 'nor after the currency is changed');
same(['10.00', 'USD'], [$http->sent[0]['amount'], $http->sent[0]['currency']], 'the amount really paid is repeated');
$http->roskassaDown = true;
fails(503, static fn () => $module->paymentUrl(payment()), 'no payment while the earlier state is unknown');
same(['digiseller_return_12345', 'digiseller_return_12345', '', ''], array_map(static fn ($id) => Module::returnCookie(['x' => $id], 'x'),
    ['12345', 'digiseller-12345', 'a=b', ['1']]), 'return cookie name');

// Step 2: notification
[$module, $http] = $make();
$other = order(['order_id' => 'other', 'date_created' => '2026-01-11 00:00:00']);
$http->orders = array_merge([order(['status' => 0])], array_fill(0, 250, $other), [order()]);
$module->handleNotification(notification());
same('paid', $http->sent[0]['status'], 'paid attempt behind 250 newer orders');
$http->orders = array_merge([order(['status' => 0])], array_fill(0, 2000, $other), [order()]);
fails(504, static fn () => $module->handleNotification(notification()), 'search limit is an error, not "wait"');
same(0, strpos($module->paymentUrl(payment()), 'https://roskassa.net/pay/?'), 'search limit does not stop sales');
$http->orders = array_merge([order(['status' => 0])], array_fill(0, 2000, order(['order_id' => 'other', 'date_created' => '2025-12-01 00:00:00'])));
same('digiseller-12345', $http->orders[0]['order_id'], 'one attempt and 2000 old orders');
same(0, strpos($module->paymentUrl(payment()), 'https://roskassa.net/pay/?'), 'the buyer is not held up by old orders');
fails(504, static fn () => $module->handleNotification(notification()), 'a known payment is searched without a date limit');
$old = order(['order_id' => 'other', 'date_created' => '2025-11-01 00:00:00']);
$http->orders = array_merge([order(['status' => 0])], array_fill(0, 100, $old), [order(['date_created' => '2025-10-01 00:00:00'])]);
same('paid', $module->resend('12345'), 'a very old paid attempt is found');

[$module, $http] = $make();
$http->orders = [order()];
$module->handleNotification(notification());
$sent = ['invoice_id' => '12345', 'amount' => '10.00', 'currency' => 'USD', 'status' => 'paid'];
same([$sent + ['signature' => Signature::digiseller($sent, 'ds-secret'), 'integrator' => 'RosKassa']], $http->sent, 'paid is sent');

[$module, $http] = $make();
$http->orders = [order(['status' => 0]), order()];
$module->handleNotification(notification());
same('paid', $http->sent[0]['status'], 'the first of two attempts is paid');

[$module, $http] = $make();
$http->orders = [order()];
$form = ['shop_id' => 'SHOP', 'amount' => '10.00', 'currency' => 'USD', 'order_id' => 'digiseller-12345'];
fails(400, static fn () => $module->handleNotification($form + ['sign' => Signature::roskassa($form, 'roskassa-secret')]), 'payment form signature is not a notification');
fails(403, static fn () => $module->handleNotification(['amount' => '99'] + notification()), 'changed notification');
fails(403, static fn () => $module->handleNotification(notification(['shop_id' => 'OTHER'])), 'another shop');
fails(400, static fn () => $module->handleNotification(notification(['test' => '1'])), 'test payment');
fails(400, static fn () => $module->handleNotification(notification(['order_id' => '12345'])), 'order of another integration');

foreach ([
    'unpaid' => [order(['status' => 0])], 'on hold' => [order(['status' => 6])], 'unknown' => [],
    'other amount' => [order(['amount' => 1])], 'other currency' => [order(['currency' => 'RUB'])], 'test' => [order(['test_order' => 1])],
] as $name => $orders) {
    $http->orders = $orders;
    fails(409, static fn () => $module->handleNotification(notification()), 'signed but not confirmed: ' . $name);
}
$http->roskassaDown = true;
fails(503, static fn () => $module->handleNotification(notification()), 'RosKassa is down');
same([], $http->sent, 'nothing is sent without confirmation');

[$module, $http] = $make();
$http->orders = [order()];
$http->digisellerCodes = [500, 0, 200];
$module->handleNotification(notification());
same(3, count($http->sent), 'Digiseller is retried');
$http->digisellerCodes = [500, 500, 500];
fails(502, static fn () => $module->handleNotification(notification()), 'Digiseller is down');

// Step 3: status request
$ask = ['invoice_id' => '12345', 'amount' => '10.00', 'currency' => 'USD', 'seller_id' => '8531'];
$ask['signature'] = Signature::digiseller($ask, 'ds-secret');
foreach ([['paid', [order()]], ['wait', []], ['wait', [order(['status' => 0])]], ['refunded', [order(['status' => 8])]], ['wait', [order(['amount' => 9])]], ['paid', [order(['status' => 8]), order()]]] as [$status, $orders]) {
    [$module, $http] = $make();
    $http->orders = $orders;
    $answer = $module->statusResponse($ask);
    same($status, $answer['status'], 'status answer');
    same(Signature::digiseller(['invoice_id' => '12345', 'amount' => '10.00', 'currency' => 'USD', 'status' => $status], 'ds-secret'), $answer['signature'], 'status answer signature');
}
fails(403, static fn () => $module->statusResponse(['invoice_id' => '1'] + $ask), 'changed status request');
$http->roskassaDown = true;
fails(503, static fn () => $module->statusResponse($ask), 'an outage is not reported as "wait"');

// Manual re-send and configuration
[$module, $http] = $make();
$http->orders = [order()];
same('paid', $module->resend('12345'), 'resend');
$http->sent = [];
same('wait', $module->resend('777'), 'resend of an unknown invoice');
$http->orders = [order(['status' => 0, 'amount' => 900, 'currency' => 'RUB'])];
same('wait', $module->resend('12345'), 'resend of an unpaid invoice');
$http->orders = [order(['test_order' => 1])];
same('wait', $module->resend('12345'), 'resend of a test payment');
same([], $http->sent, 'nothing is sent for them');
$http->orders = [order(['status' => 0, 'amount' => 900, 'currency' => 'RUB']), order()];
same('paid', $module->resend('12345'), 'resend after the buyer changed the currency');
same(['10.00', 'USD'], [$http->sent[0]['amount'], $http->sent[0]['currency']], 'the paid amount is sent');
$http->orders = array_merge([order(['status' => 0])], array_fill(0, 3000, $other), [order()]);
same('paid', $module->resend('12345'), 'resend searches deeper than a web request');
$http->orders = [order(['status' => 8])];
same('refunded', $module->resend('12345'), 'resend of a refund');
fails(500, static fn () => new Module(['digiseller_secret' => ''] + $config), 'empty key in config');
fails(500, static fn () => new Module(['roskassa_url' => 'http://roskassa.net'] + $config), 'plain HTTP is refused');

echo "OK: $checks checks\n";
