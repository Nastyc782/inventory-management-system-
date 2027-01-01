<?php
declare(strict_types=1);

$environmentKeys = [
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD',
    'DB_CHARSET',
];

$hasEnvironmentConfig = false;
foreach ($environmentKeys as $key) {
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        $hasEnvironmentConfig = true;
        break;
    }
}

if ($hasEnvironmentConfig) {
    return [
        'host' => (string)(getenv('DB_HOST') ?: ''),
        'port' => (int)(getenv('DB_PORT') ?: 3306),
        'database' => (string)(getenv('DB_DATABASE') ?: ''),
        'username' => (string)(getenv('DB_USERNAME') ?: ''),
        'password' => (string)(getenv('DB_PASSWORD') ?: ''),
        'charset' => (string)(getenv('DB_CHARSET') ?: 'utf8mb4'),
    ];
}

$localFile = __DIR__ . '/database.local.php';
$database = is_file($localFile)
    ? require $localFile
    : require __DIR__ . '/database.example.php';

return $database;
