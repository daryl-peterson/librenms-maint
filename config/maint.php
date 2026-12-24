<?php

return [
    'connection' => [
        'driver' => 'mysql',
        'host' => env('PLUGIN_DB_HOST', '127.0.0.1'),
        'port' => env('PLUGIN_DB_PORT', 3306),
        'database' => env('PLUGIN_DB_DATABASE', 'librenms_plugin_db'),
        'username' => env('PLUGIN_DB_USERNAME'),
        'password' => env('PLUGIN_DB_PASSWORD'),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'strict' => true,
        'options' => [PDO::ATTR_TIMEOUT => 5],
    ],
];
