<?php

declare(strict_types=1);

// Local DDEV test instances only (linked as config/system/additional.php).
if (getenv('IS_DDEV_PROJECT') === 'true') {
    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($GLOBALS['TYPO3_CONF_VARS'], [
        'DB' => [
            'Connections' => [
                'Default' => [
                    'driver' => 'mysqli',
                    'host' => getenv('TYPO3_DB_HOST') ?: 'db',
                    'port' => (int)(getenv('TYPO3_DB_PORT') ?: 3306),
                    'dbname' => getenv('TYPO3_DB_DBNAME') ?: 'db',
                    'user' => getenv('TYPO3_DB_USERNAME') ?: 'db',
                    'password' => getenv('TYPO3_DB_PASSWORD') ?: 'db',
                ],
            ],
        ],
        'BE' => [
            'debug' => true,
        ],
        'FE' => [
            'debug' => true,
        ],
        'SYS' => [
            'devIPmask' => '*',
            'displayErrors' => 1,
            // The second domain belongs to the multisite test, see Build/Ddev/seed-e2e.php
            'trustedHostsPattern' => '^v(?:12|13|14)\.(?:semantilizer-multisite|' . preg_quote(getenv('DDEV_SITENAME') ?: 'z7-semantilizer', '/') . ')\.' . preg_quote(getenv('DDEV_TLD') ?: 'ddev.site', '/') . '$',
        ],
        'MAIL' => [
            'transport' => 'smtp',
            'transport_smtp_server' => 'localhost:1025',
        ],
    ]);
}
