<?php

return [
    'frontend' => [
        'zeroseven/z7_semantilizer/cache-control' => [
            'target' => \Zeroseven\Semantilizer\Middleware\CacheControl::class,
            'after' => [
                'typo3/cms-frontend/tsfe'
            ],
            // The page cache is read in this middleware, so it must be disabled before
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering'
            ]
        ],
        'zeroseven/z7_semantilizer/cors-headers' => [
            'target' => \Zeroseven\Semantilizer\Middleware\CorsHeaders::class,
            'after' => [
                'typo3/cms-frontend/csp-headers'
            ]
        ],
        'zeroseven/z7_semantilizer/user-ts-config' => [
            'target' => \Zeroseven\Semantilizer\Middleware\UserTsConfig::class,
            'before' => [
                'typo3/cms-frontend/site'
            ]
        ]
    ]
];
