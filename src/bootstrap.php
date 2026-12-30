<?php

declare(strict_types=1);

namespace DigisellerRosKassa;

ini_set('display_errors', '0');

foreach (['ModuleException', 'Http', 'Signature', 'RosKassaApi', 'Module'] as $class) {
    require_once __DIR__ . '/' . $class . '.php';
}

function load_config(): array
{
    $file = getenv('DIGISELLER_ROSKASSA_CONFIG') ?: dirname(__DIR__) . '/config.php';
    $config = is_file($file) ? require $file : null;
    if (!is_array($config)) {
        throw new ModuleException('config.php not found: copy config.example.php and fill it in', 500);
    }
    return $config;
}

/** Runs an endpoint and turns every failure into a proper HTTP status. */
function run(callable $endpoint): void
{
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $module = null;
    try {
        $module = new Module(load_config());
        $endpoint($module);
    } catch (ModuleException $e) {
        $module !== null ? $module->log($e->getMessage()) : error_log('digiseller-roskassa: ' . $e->getMessage());
        http_response_code($e->getCode() ?: 500);
        header('Content-Type: text/plain; charset=utf-8');
        echo $e->getMessage();
    } catch (\Throwable $e) {
        error_log('digiseller-roskassa: ' . $e);
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Internal error';
    }
}
