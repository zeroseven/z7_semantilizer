<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'The Semantilizer',
    'description' => 'Simplify your semantic heading structure.',
    'category' => 'fe',
    'author' => 'Raphael Thanner, Lukas Dörr',
    'author_email' => 'r.thanner@zeroseven.de, info@visionbites.de',
    'author_company' => 'zeroseven design studios GmbH, visionbites GmbH',
    'state' => 'stable',
    'internal' => '',
    'uploadfolder' => 0,
    'createDirs' => '',
    'clearCacheOnLoad' => 1,
    'version' => '5.0.0',
    'constraints' => [
        'depends' => [
            'php' => '8.3.0-8.99.99',
            'typo3' => '14.3.0-14.4.99'
        ],
        'conflicts' => [
        ],
        'suggests' => [
            'fluid_styled_content' => ''
        ]
    ]
];
