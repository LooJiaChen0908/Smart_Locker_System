<?php

return [
    'otp_secret' => env('PARCEL_OTP_SECRET'),

    'development_admins' => [
        'admin' => [
            'email' => env('DEV_ADMIN_EMAIL'),
            'password' => env('DEV_ADMIN_PASSWORD'),
        ],

        'security_admin' => [
            'email' => env('DEV_SECURITY_ADMIN_EMAIL'),
            'password' => env('DEV_SECURITY_ADMIN_PASSWORD'),
        ],

        'customer' => [
            'email' => env('DEV_CUSTOMER_EMAIL'),
            'password' => env('DEV_CUSTOMER_PASSWORD'),
        ],
    ],
];
