<?php

declare(strict_types=1);

// Re-send a payment status to Digiseller: php bin/resend.php <invoice_id>

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

try {
    $module = new DigisellerRosKassa\Module(DigisellerRosKassa\load_config());
    $status = $module->resend((string) ($argv[1] ?? ''));
    echo $status === 'wait' ? "Not paid in RosKassa yet, nothing was sent\n" : "Sent to Digiseller: $status. Answer: $module->lastAnswer\n";
} catch (DigisellerRosKassa\ModuleException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
