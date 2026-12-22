<?php

declare(strict_types=1);

// Prints the composer.json of a TYPO3 test instance. The extension is symlinked from the repository root.
$major = getenv('INSTANCE_MAJOR') ?: '';
$constraint = getenv('INSTANCE_CONSTRAINT') ?: '';
if (!in_array($major, ['12', '13', '14'], true) || $constraint === '') {
    fwrite(STDERR, "Source instance-environment.sh first.\n");
    exit(2);
}

$require = ['zeroseven/z7-semantilizer' => '@dev'];
foreach (['adminpanel', 'backend', 'core', 'extbase', 'extensionmanager', 'fluid', 'fluid-styled-content', 'frontend', 'install', 'tstemplate'] as $package) {
    $require['typo3/cms-' . $package] = $constraint;
}

$config = [
    'allow-plugins' => ['typo3/class-alias-loader' => true, 'typo3/cms-composer-installers' => true],
    'sort-packages' => true,
];
if ($major === '12') {
    // Public TYPO3 12.4 releases are flagged by security advisories (ELTS). Local test instance only.
    $config['audit'] = ['block-insecure' => false];
}

echo json_encode([
    'name' => 'zeroseven/z7-semantilizer-test-v' . $major,
    'type' => 'project',
    'license' => 'GPL-2.0-or-later',
    'repositories' => [['type' => 'path', 'url' => '/var/www/html', 'options' => ['symlink' => true]]],
    'require' => $require,
    'minimum-stability' => 'dev',
    'prefer-stable' => true,
    'config' => $config,
    'extra' => ['typo3/cms' => ['web-dir' => 'public']],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
