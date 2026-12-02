<?php

declare(strict_types=1);

$httpHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isLocalHost = $httpHost === '' || str_starts_with($httpHost, 'localhost') || str_starts_with($httpHost, '127.0.0.1') || str_starts_with($httpHost, '[::1]');

return [
    'default' => env('DB_CONNECTION', 'mysql'),

    'connections' => [
        'mysql' => [
            'driver' => 'mysql',
            'host' => env('DB_HOST', 'localhost'),
            'port' => (int) env('DB_PORT', 3306),
            'database' => env('DB_DATABASE', $isLocalHost ? 'wtsbill_db' : 'u108715715_wtsbill'),
            'username' => env('DB_USERNAME', $isLocalHost ? 'root' : 'u108715715_wtsbill'),
            'password' => env('DB_PASSWORD', $isLocalHost ? '' : 'Wtsbill_123'),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'options' => [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
                \PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:30'",
            ],
        ],
    ],
];
