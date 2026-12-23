<?php

return [
    'name' => 'Cms',
    'module_version' => '1.0',
    'pid' => 15,

    /*
     * Banco do WordPress officeimpresso.com.br, lido por `cms:import-wp-officeimpresso`.
     * O env() mora aqui porque fora de config ele devolve null com `config:cache`.
     */
    'wp_officeimpresso' => [
        'driver' => 'mysql',
        'host' => env('WP_OFFICEIMPRESSO_DB_HOST', 'localhost'),
        'port' => env('WP_OFFICEIMPRESSO_DB_PORT', '3306'),
        'database' => env('WP_OFFICEIMPRESSO_DB_NAME', ''),
        'username' => env('WP_OFFICEIMPRESSO_DB_USER', ''),
        'password' => env('WP_OFFICEIMPRESSO_DB_PASS', ''),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => env('WP_OFFICEIMPRESSO_DB_PREFIX', 'wp_'),
        'strict' => false,
    ],
];
