<?php

declare(strict_types=1);

return [
    'frontend' => [
        'zeroseven/z7_semantilizer/request' => [
            'target' => \Zeroseven\Semantilizer\Middleware\Request::class,
            'after' => [
                // TYPO3 >= 13: The cache instruction is available after the page argument validation
                'typo3/cms-frontend/page-argument-validator',
                // TYPO3 12/13: $GLOBALS['TSFE'] is available after this middleware (removed in TYPO3 14)
                'typo3/cms-frontend/tsfe',
            ],
            'before' => [
                // The cache instruction is evaluated here
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
