<?php

use Dotenv\Dotenv;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$env = static function (string $name): string {
    $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;

    if (!is_string($value)) {
        throw new RuntimeException("Missing required environment variable {$name}");
    }

    return $value;
};

// Hosted MySQL (e.g. Aiven) requires TLS: point DB_SSL_CA at the provider's CA certificate.
$sslCa = trim((string) ($_ENV['DB_SSL_CA'] ?? $_SERVER['DB_SSL_CA'] ?? ''));

return [
    'class' => \yii\db\Connection::class,
    'dsn' => $env('DB_DSN'),
    'username' => $env('DB_USERNAME'),
    'password' => $env('DB_PASSWORD'),
    'charset' => 'utf8mb4',
    'attributes' => $sslCa === '' ? [] : [PDO::MYSQL_ATTR_SSL_CA => $sslCa],

    // Schema cache options (for production environment)
    //'enableSchemaCache' => true,
    //'schemaCacheDuration' => 60,
    //'schemaCache' => 'cache',
];
