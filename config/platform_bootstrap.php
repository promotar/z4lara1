<?php

return [
    'default_super_admin' => [
        'name' => env('PLATFORM_DEFAULT_SUPER_ADMIN_NAME', 'Platform Administrator'),
        'email' => env('PLATFORM_DEFAULT_SUPER_ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('PLATFORM_DEFAULT_SUPER_ADMIN_PASSWORD'),
    ],
];
