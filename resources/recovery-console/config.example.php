<?php

/**
 * Recovery Console configuration.
 *
 * Copy this file to config.php and fill in the values. config.php contains a
 * database password, so it must never be emailed, committed, or copied to a
 * shared machine.
 *
 * The console prefers 'db' mode because it has to keep working when the web
 * application itself is down. Use 'api' mode only on a hosted installation
 * where the database is not reachable from the school machine.
 */

return [
    // 'db'  = connect straight to the school database (default, offline)
    // 'api' = ask the running site to perform the action
    'mode' => 'db',

    // Printed on the Recovery Card and shown on /recover. Copy it from the
    // site's Settings > Security screen. It is not a secret.
    'site_code' => '',

    // Console language: 'ar' or 'en'. The user can switch at runtime.
    'lang' => 'ar',

    // Leave false. Only a console deliberately published to a private
    // management network should set this to true.
    'allow_remote' => false,

    // Used when mode is 'db'.
    'db' => [
        'driver' => 'mysql',            // mysql | pgsql
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'nizam',
        'username' => 'nizam_recovery',
        'password' => '',
        'charset' => 'utf8mb4',
    ],

    // Used when mode is 'api'.
    'api' => [
        'base_url' => 'http://127.0.0.1:8080',
        'token' => '',
    ],
];
