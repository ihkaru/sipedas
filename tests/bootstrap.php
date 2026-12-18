<?php

if (file_exists(__DIR__ . '/../app/Support/IntlPolyfill.php')) {
    require_once __DIR__ . '/../app/Support/IntlPolyfill.php';
}

// Force testing env vars into $_SERVER/$_ENV/putenv so Docker env_file values
// (e.g. DB_CONNECTION=mysql, CACHE_STORE=redis) cannot override phpunit.xml.
$testingEnv = [
    'APP_ENV' => 'testing',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'BCRYPT_ROUNDS' => '4',
    'CACHE_STORE' => 'array',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'MAIL_MAILER' => 'array',
    'PULSE_ENABLED' => 'false',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'TELESCOPE_ENABLED' => 'false',
];

foreach ($testingEnv as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require_once __DIR__ . '/../vendor/autoload.php';

spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'Tests\\')) {
        $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, 6)) . '.php';
        if (file_exists($path)) {
            require_once $path;
        }
    }
});
