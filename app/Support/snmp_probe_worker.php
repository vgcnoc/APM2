<?php

// Credentials enter via stdin, not command-line arguments or log output.
ini_set('display_errors', '0');
error_reporting(0);
require dirname(__DIR__, 2).'/vendor/autoload.php';
try {
    $input = stream_get_contents(STDIN, 16385);
    if (strlen($input) > 16384) throw new RuntimeException('invalid_input');
    $config = json_decode($input, true, 32, JSON_THROW_ON_ERROR);
    $result = (new \App\Services\SnmpTelemetryReader)->read($config);
} catch (Throwable $error) {
    $code = in_array($error->getMessage(), ['extension_missing', 'security_unavailable'], true) ? $error->getMessage() : 'unreachable';
    $result = ['status' => 'unknown', 'error_code' => $code];
}
echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
