<?php

declare(strict_types=1);

// RosKassa returns the buyer here (success URL and fail URL); the buyer goes on to Digiseller.

require __DIR__ . '/src/bootstrap.php';

DigisellerRosKassa\run(static function (DigisellerRosKassa\Module $module): void {
    $cookie = DigisellerRosKassa\Module::returnCookie($_GET, 'order_id');
    $url = $module->returnUrl(['return_url' => $_COOKIE[$cookie] ?? '']);
    if ($url !== '') {
        header('Location: ' . $url, true, 303);
        return;
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo "Вернитесь на страницу заказа, чтобы получить товар.\nReturn to your order page to receive the goods.\n";
});
