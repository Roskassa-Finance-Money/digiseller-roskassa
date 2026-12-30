<?php

declare(strict_types=1);

// RosKassa posts payment notifications here. The module sets this address by itself.

require __DIR__ . '/src/bootstrap.php';

ignore_user_abort(true);

DigisellerRosKassa\run(static function (DigisellerRosKassa\Module $module): void {
    $module->handleNotification($_POST);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'OK';
});
