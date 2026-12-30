<?php

declare(strict_types=1);

// Setup check: works only while 'setup_mode' => true. Never prints keys.

require __DIR__ . '/src/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

try {
    $config = DigisellerRosKassa\load_config();
    if (($config['setup_mode'] ?? false) !== true) {
        http_response_code(404);
        exit('Not found');
    }
    if (!extension_loaded('curl')) {
        throw new DigisellerRosKassa\ModuleException('PHP extension "curl" is not installed');
    }
    $module = new DigisellerRosKassa\Module($config);
    echo "[OK] config.php\n";
    $url = rtrim(trim($config['module_url']), '/');
    $module->checkRosKassa();
    echo "[OK] RosKassa: Shop ID, API key\n\n";
    echo "Digiseller → Способы оплаты → API:\n";
    echo "  URL оплаты:          $url/pay.php\n";
    echo "  URL статуса платежа: $url/status.php\n\n";
    echo "RosKassa → настройки магазина, URL успеха и URL ошибки:\n";
    echo "  $url/return.php\n\n";
    echo "Секретные ключи RosKassa и Digiseller проверит первый платёж.\n";
    echo "The RosKassa secret key and the Digiseller key are verified by the first payment.\n\n";
    echo "Готово? Поставьте 'setup_mode' => false в config.php.\n";
} catch (DigisellerRosKassa\ModuleException $e) {
    echo '[ERROR] ' . $e->getMessage() . "\n";
}
