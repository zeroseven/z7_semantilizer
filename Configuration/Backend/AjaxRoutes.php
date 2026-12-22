<?php

declare(strict_types=1);

return [
    'semantilizer_preview' => [
        'path' => '/semantilizer/preview',
        'target' => \Zeroseven\Semantilizer\Controller\PreviewController::class . '::fetch',
        'methods' => ['GET'],
        'inheritAccessFromModule' => 'web_layout',
    ],
];
