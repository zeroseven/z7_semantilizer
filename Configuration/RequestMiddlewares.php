<?php

return [
    'frontend' => [
        'zeroseven/z7_semantilizer/request' => [
            'target' => \Zeroseven\Semantilizer\Middleware\Request::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
                'typo3/cms-frontend/tsfe'
            ],
            // The page cache is read in this middleware, so it must be disabled before
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering'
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
