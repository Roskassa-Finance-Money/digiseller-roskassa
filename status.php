<?php

declare(strict_types=1);

// «URL статуса платежа» / Payment status URL: Digiseller asks for the status with a GET request.

require __DIR__ . '/src/bootstrap.php';

DigisellerRosKassa\run(static function (DigisellerRosKassa\Module $module): void {
    $answer = $module->statusResponse($_GET);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($answer); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON, nosniff
});
