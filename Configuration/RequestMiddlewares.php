<?php

declare(strict_types=1);

return [
    'frontend' => [
        'zeroseven/z7_semantilizer/request' => [
            'target' => \Zeroseven\Semantilizer\Middleware\Request::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            // The page cache is read right after the argument validation, so it must be disabled before
            'before' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
        ],
    ],
];
