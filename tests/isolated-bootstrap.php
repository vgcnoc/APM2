<?php

// Opt-in standalone PHPUnit bootstrap: never use the local/production DB or
// external integrations. Invoke with --no-configuration --bootstrap this file.
foreach ([
    'APP_ENV' => 'testing',
    'APP_BASE_PATH' => dirname(__DIR__),
    'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'COMPANY_DOMAINS' => '{}',
    'RADIUS_ENABLED' => 'false',
    'RADIUS_VPN_ENABLED' => 'false',
    'RADIUS_NAS_AUTO_APPLY' => 'false',
    'RADIUS_DB_CONNECTION' => 'sqlite',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'null',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
