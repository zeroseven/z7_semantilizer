<?php

declare(strict_types=1);

/**
 * Seeds a TYPO3 test instance with pages and content elements that cover the Semantilizer use cases.
 * Runs inside the instance directory (see setup-instance.sh) and only adds data once.
 */

use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

if (getenv('IS_DDEV_PROJECT') !== 'true' || !is_file(getcwd() . '/vendor/autoload.php')) {
    fwrite(STDERR, "Run this script from a TYPO3 test instance inside DDEV.\n");
    exit(2);
}

$classLoader = require getcwd() . '/vendor/autoload.php';
SystemEnvironmentBuilder::run(1, SystemEnvironmentBuilder::REQUESTTYPE_CLI);
Bootstrap::init($classLoader);
Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);

$connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
$templateTitle = 'Semantilizer test setup';
$now = time();

if ($connectionPool->getConnectionForTable('sys_template')->count('*', 'sys_template', ['title' => $templateTitle]) > 0) {
    echo "Test data already exists, skipping seed.\n";
    return;
}

$rootUid = $connectionPool->getConnectionForTable('pages')
    ->select(['uid'], 'pages', ['is_siteroot' => 1, 'deleted' => 0, 'sys_language_uid' => 0])
    ->fetchOne();
if ($rootUid === false) {
    throw new RuntimeException('Expected a root page created by "typo3 setup --create-site".');
}
$rootUid = (int)$rootUid;

// Replace TypoScript records created by the setup command with a known, minimal page setup
$connectionPool->getConnectionForTable('sys_template')->update('sys_template', ['deleted' => 1], ['pid' => $rootUid]);
$connectionPool->getConnectionForTable('sys_template')->insert('sys_template', [
    'pid' => $rootUid,
    'title' => $templateTitle,
    'root' => 1,
    'clear' => 3,
    'tstamp' => $now,
    'crdate' => $now,
    'include_static_file' => 'EXT:fluid_styled_content/Configuration/TypoScript/,EXT:z7_semantilizer/Configuration/TypoScript/',
    'config' => implode("\n", [
        'config.admPanel = 1',
        'page = PAGE',
        'page.10 = COA',
        'page.10.wrap = <main id="content">|</main>',
        'page.10.10 < styles.content.get',
        'page.20 = TEXT',
        'page.20.value = <footer><h2>Footer headline outside of the main content</h2></footer>',
    ]),
]);

// Remove example content created by the setup command (TYPO3 14)
$connectionPool->getConnectionForTable('tt_content')->update('tt_content', ['deleted' => 1], ['pid' => $rootUid]);

// Enable the admin panel for the admin user to verify that its markup is ignored
$connectionPool->getConnectionForTable('be_users')->update('be_users', ['TSconfig' => 'admPanel.enable.all = 1'], ['admin' => 1]);

$pages = $connectionPool->getConnectionForTable('pages');
$addPage = static function (string $title, string $slug, int $sorting) use ($pages, $rootUid, $now): int {
    $pages->insert('pages', [
        'pid' => $rootUid,
        'title' => $title,
        'slug' => $slug,
        'doktype' => 1,
        'sorting' => $sorting,
        'tstamp' => $now,
        'crdate' => $now,
        'perms_userid' => 1,
        'perms_user' => 31,
        'perms_group' => 27,
        'perms_everybody' => 0,
    ]);

    return (int)$pages->lastInsertId();
};

$content = $connectionPool->getConnectionForTable('tt_content');
$addContent = static function (int $pid, array $data, int $sorting) use ($content, $now): void {
    $content->insert('tt_content', array_merge([
        'pid' => $pid,
        'CType' => 'header',
        'colPos' => 0,
        'sorting' => $sorting,
        'tstamp' => $now,
        'crdate' => $now,
    ], $data));
};

// Home: valid structure, skipped level, RTE headline and both XSS payloads
$addContent($rootUid, ['header' => 'Semantilizer test page', 'header_type' => 1], 10);
$addContent($rootUid, [
    'header' => 'Second level headline',
    'header_type' => 2,
    'subheader' => 'Subheader <script>window.__semantilizerFrontendXss = true</script>',
], 20);
$addContent($rootUid, [
    'header' => 'Headline <img src="x" onerror="window.__semantilizerBackendXss = true">',
    'header_type' => 2,
], 30);
$addContent($rootUid, ['header' => 'Skipped heading level (H4 after H2)', 'header_type' => 4], 40);
$addContent($rootUid, [
    'CType' => 'text',
    'header' => 'Text element',
    'header_type' => 3,
    'bodytext' => '<h3>Headline from the rich text editor</h3><p>Lorem ipsum dolor sit amet.</p>',
], 50);

// A page without main headline
$pageWithoutH1 = $addPage('Missing main headline', '/missing-main-headline', 100);
$addContent($pageWithoutH1, ['header' => 'Only a second level headline', 'header_type' => 2], 10);
$addContent($pageWithoutH1, ['header' => 'Another second level headline', 'header_type' => 2], 20);

// A page with two main headlines
$pageWithTwoH1 = $addPage('Two main headlines', '/two-main-headlines', 200);
$addContent($pageWithTwoH1, ['header' => 'First main headline', 'header_type' => 1], 10);
$addContent($pageWithTwoH1, ['header' => 'Second main headline', 'header_type' => 1], 20);

echo "Seeded Semantilizer test data on root page {$rootUid}.\n";
