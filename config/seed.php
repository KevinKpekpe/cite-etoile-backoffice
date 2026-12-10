<?php

return [

    'superadmin' => [
        'email' => env('SEED_SUPERADMIN_EMAIL', 'superadmin@cite-etoile.cd'),
        'password' => env('SEED_SUPERADMIN_PASSWORD'),
        'first_name' => env('SEED_SUPERADMIN_FIRST_NAME', 'Super'),
        'last_name' => env('SEED_SUPERADMIN_LAST_NAME', 'Admin'),
        'phone' => env('SEED_SUPERADMIN_PHONE', '+243810000001'),
    ],

    'admin' => [
        'email' => env('SEED_ADMIN_EMAIL', 'admin@cite-etoile.cd'),
        'password' => env('SEED_ADMIN_PASSWORD'),
        'first_name' => env('SEED_ADMIN_FIRST_NAME', 'Alain'),
        'last_name' => env('SEED_ADMIN_LAST_NAME', 'Mukendi'),
        'phone' => env('SEED_ADMIN_PHONE', '+243810000002'),
    ],

];
