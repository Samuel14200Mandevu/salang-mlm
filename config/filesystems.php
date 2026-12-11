<?php

$publicUsesObjectStorage = filled(env('PUBLIC_AWS_BUCKET'))
    || (filled(env('AWS_BUCKET')) && env('PUBLIC_FILESYSTEM_DRIVER') === 's3');

$publicDisk = $publicUsesObjectStorage
    ? [
        // Object Storage (R2) — pas de ACL/visibility (bucket public côté Cloud).
        'driver' => 's3',
        'key' => env('PUBLIC_AWS_ACCESS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
        'secret' => env('PUBLIC_AWS_SECRET_ACCESS_KEY', env('AWS_SECRET_ACCESS_KEY')),
        'region' => env('PUBLIC_AWS_DEFAULT_REGION', env('AWS_DEFAULT_REGION', 'auto')),
        'bucket' => env('PUBLIC_AWS_BUCKET', env('AWS_BUCKET')),
        'url' => env('PUBLIC_AWS_URL', env('AWS_URL')),
        'endpoint' => env('PUBLIC_AWS_ENDPOINT', env('AWS_ENDPOINT', env('AWS_ENDPOINT_URL'))),
        'use_path_style_endpoint' => filter_var(
            env('PUBLIC_AWS_USE_PATH_STYLE_ENDPOINT', env('AWS_USE_PATH_STYLE_ENDPOINT', true)),
            FILTER_VALIDATE_BOOLEAN
        ),
        'throw' => false,
        'report' => false,
    ]
    : [
        'driver' => 'local',
        'root' => storage_path('app/public'),
        'url' => rtrim((string) env('APP_URL'), '/').'/storage',
        'visibility' => 'public',
        'throw' => false,
        'report' => false,
    ];

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => $publicDisk,

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT', env('AWS_ENDPOINT_URL')),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
