<?php
// Скопируйте этот файл в config.php и заполните. / Copy to config.php and fill in.

return [
    // Публичный адрес папки с модулем, без слэша в конце.
    // Public HTTPS address of this folder, no trailing slash.
    'module_url' => 'https://example.com/digiseller',

    // RosKassa → настройки магазина / shop settings
    'roskassa_shop_id'    => '',  // Shop ID (публичный ключ)
    'roskassa_secret_key' => '',  // Секретный ключ / Secret key
    'roskassa_api_key'    => '',  // API-ключ / API key

    // Digiseller → Продажи → Способы оплаты → API → «Секретный ключ»
    'digiseller_secret' => '',

    // Необязательно: сразу открывать нужный способ оплаты.
    // Слева ID способа из Digiseller (колонка «ID»), справа код способа RosKassa.
    // Не указан — покупатель выберет способ на странице RosKassa.
    // Optional: Digiseller payment method ID => RosKassa payment system ID.
    'payment_methods' => [
        // 101 => 63, // СБП / SBP
        // 102 => 64, // Банковская карта / Bank card
        // 103 => 58, // USDT TRC-20
        // 104 => 65, // USDT TON
    ],

    // Страница проверки настроек check.php. После настройки поставьте false.
    // Enables check.php. Set to false when you are done.
    'setup_mode' => true,

    // Файл журнала вне публичной папки. Пусто — обычный журнал ошибок PHP.
    // Log file outside the web root. Empty = PHP error log.
    'log_file' => '',

    // Менять не нужно / Normally left as is
    'roskassa_url'           => 'https://roskassa.net',
    'digiseller_callback' => 'https://oplata.info/callback/api',
    // Куда разрешено возвращать покупателя (вместе с поддоменами).
    // Hosts (and their subdomains) buyers may be returned to.
    'return_hosts' => ['oplata.info', 'digiseller.com', 'digiseller.ru', 'digiseller.market', 'plati.market', 'plati.ru'],
];
