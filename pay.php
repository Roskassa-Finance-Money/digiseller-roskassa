<?php

declare(strict_types=1);

// «URL оплаты» / Payment URL: Digiseller sends the buyer here with a POST form.

require __DIR__ . '/src/bootstrap.php';

DigisellerRosKassa\run(static function (DigisellerRosKassa\Module $module): void {
    $url = $module->paymentUrl($_POST);
    $returnUrl = $module->returnUrl($_POST);
    if ($returnUrl !== '') {
        setcookie(DigisellerRosKassa\Module::returnCookie($_POST, 'invoice_id'), $returnUrl, [
            'expires' => time() + 86400, 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
    header('Location: ' . $url, true, 303);
});
