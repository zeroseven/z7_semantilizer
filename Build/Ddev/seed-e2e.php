<?php

declare(strict_types=1);

/**
 * Seeds (or resets) the pages for the end-to-end tests (Tests/E2E) and prints their IDs as JSON.
 * The forged headings are written directly to the database, like an editor saving an HTML content element.
 * Runs inside a TYPO3 test instance, see Tests/E2E/support.ts.
 */

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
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
$now = time();
$pagePrefix = 'E2E ';

$rootPage = (int)$connectionPool->getConnectionForTable('pages')
    ->select(['uid'], 'pages', ['is_siteroot' => 1, 'deleted' => 0, 'sys_language_uid' => 0], [], ['uid' => 'ASC'])
    ->fetchOne();
$template = (int)$connectionPool->getConnectionForTable('sys_template')
    ->select(['uid'], 'sys_template', ['title' => 'Semantilizer test setup', 'deleted' => 0])
    ->fetchOne();
if ($rootPage === 0 || $template === 0) {
    throw new RuntimeException('Run "ddev setup" first, the test instance is not seeded.');
}

// Backend user that the forged admin flag targets
$users = $connectionPool->getConnectionForTable('be_users');
$victimUser = (int)$users->select(['uid'], 'be_users', ['username' => 'e2e-victim'])->fetchOne();
if ($victimUser === 0) {
    $users->insert('be_users', [
        'pid' => 0,
        'username' => 'e2e-victim',
        'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        'tstamp' => $now,
        'crdate' => $now,
    ]);
    $victimUser = (int)$users->lastInsertId();
}
$users->update('be_users', ['admin' => 0, 'disable' => 0, 'deleted' => 0], ['uid' => $victimUser]);

// Reset the TypoScript constants that the forged edit link targets
$connectionPool->getConnectionForTable('sys_template')->update('sys_template', ['constants' => ''], ['uid' => $template]);

// Recreate the test pages
$pages = $connectionPool->getConnectionForTable('pages');
$content = $connectionPool->getConnectionForTable('tt_content');
foreach ($pages->select(['uid'], 'pages', ['pid' => $rootPage])->fetchFirstColumn() as $uid) {
    $title = (string)$pages->select(['title'], 'pages', ['uid' => $uid])->fetchOne();
    if (str_starts_with($title, $pagePrefix)) {
        $content->delete('tt_content', ['pid' => (int)$uid]);
        $pages->delete('pages', ['uid' => (int)$uid]);
    }
}

$sorting = 1000;
$addPage = static function (string $title) use ($pages, $rootPage, $now, $pagePrefix, &$sorting): int {
    $pages->insert('pages', [
        'pid' => $rootPage,
        'title' => $pagePrefix . $title,
        'slug' => '/e2e-' . strtolower(str_replace(' ', '-', $title)),
        'doktype' => 1,
        'sorting' => $sorting += 10,
        'tstamp' => $now,
        'crdate' => $now,
        'perms_userid' => 1,
        'perms_user' => 31,
        'perms_group' => 27,
        'perms_everybody' => 0,
    ]);

    return (int)$pages->lastInsertId();
};
$addContent = static function (int $pid, array $data) use ($content, $now): int {
    static $sorting = 0;
    $content->insert('tt_content', array_merge([
        'pid' => $pid,
        'CType' => 'header',
        'colPos' => 0,
        'sorting' => $sorting += 10,
        'tstamp' => $now,
        'crdate' => $now,
    ], $data));

    return (int)$content->lastInsertId();
};
$addForgedHeading = static function (int $pid, array $editTarget, string $text) use ($addContent): void {
    $attribute = htmlspecialchars(json_encode($editTarget, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ENT_QUOTES);
    $addContent($pid, ['CType' => 'html', 'bodytext' => '<h2 data-semantilizer=\'' . $attribute . '\'>' . $text . '</h2>']);
};

// Page that the forged hidden flag targets
$victimPage = $addPage('Victim page');
$addContent($victimPage, ['header' => 'Victim page', 'header_type' => 1]);

// Forged edit target without sudo mode: pages.hidden of another page
$hiddenPage = $addPage('Forged hidden');
$addContent($hiddenPage, ['header' => 'Main headline', 'header_type' => 1]);
$legitHeadline = $addContent($hiddenPage, ['header' => 'Legit headline', 'header_type' => 2]);
$addForgedHeading($hiddenPage, ['table' => 'pages', 'uid' => $victimPage, 'field' => 'hidden'], 'Forged headline');

// Forged edit target with sudo mode: be_users.admin
$adminPage = $addPage('Forged admin');
$addContent($adminPage, ['header' => 'Main headline', 'header_type' => 1]);
$addForgedHeading($adminPage, ['table' => 'be_users', 'uid' => $victimUser, 'field' => 'admin'], 'Forged headline');

// Forged table name that adds another record and overrideVals to the edit link
$linkPage = $addPage('Forged link');
$addContent($linkPage, ['header' => 'Main headline', 'header_type' => 1]);
$addForgedHeading(
    $linkPage,
    [
        'table' => 'sys_template][' . $template . ']=edit&overrideVals[sys_template][constants]=' . rawurlencode('e2e.semantilizer.injected = 1') . '&x',
        'uid' => 1,
        'field' => 'header_type',
    ],
    'Forged headline'
);

// Second site on another domain than the backend. The domain is only requested by the server,
// not by the browser, and answered by the web container directly (HTTP, without the DDEV router)
$multisiteRoot = (int)$pages->select(['uid'], 'pages', ['slug' => '/', 'title' => 'Multisite', 'deleted' => 0])->fetchOne();
if ($multisiteRoot === 0) {
    $pages->insert('pages', ['pid' => 0, 'title' => 'Multisite', 'slug' => '/', 'doktype' => 1, 'is_siteroot' => 1, 'sorting' => 5000, 'tstamp' => $now, 'crdate' => $now, 'perms_userid' => 1, 'perms_user' => 31]);
    $multisiteRoot = (int)$pages->lastInsertId();
    $templates = $connectionPool->getConnectionForTable('sys_template');
    $templateRow = $templates->select(['*'], 'sys_template', ['uid' => $template])->fetchAssociative();
    unset($templateRow['uid']);
    $templates->insert('sys_template', array_merge($templateRow, ['pid' => $multisiteRoot, 'title' => 'Multisite']));
}
$multisitePage = $multisiteRoot;
$content->delete('tt_content', ['pid' => $multisitePage]);
$addContent($multisitePage, ['header' => 'Multisite headline', 'header_type' => 1]);
$multisiteHeadline = $addContent($multisitePage, ['header' => 'Second multisite headline', 'header_type' => 2]);

// Page of type "Link" on the second domain whose target is another port of the same host. The backend must not follow
// the redirect, because the server could reach services that are not public (the domain resolves to the container)
foreach ($pages->select(['uid'], 'pages', ['pid' => $multisitePage])->fetchFirstColumn() as $uid) {
    if (str_starts_with((string)$pages->select(['title'], 'pages', ['uid' => $uid])->fetchOne(), $pagePrefix)) {
        $pages->delete('pages', ['uid' => (int)$uid]);
    }
}
$otherPortUrl = 'http://v' . getenv('INSTANCE_MAJOR') . '.semantilizer-multisite.ddev.site:8765/';
$linkField = array_key_exists('link', $pages->createSchemaManager()->listTableColumns('pages')) ? 'link' : 'url';
$pages->insert('pages', [
    'pid' => $multisitePage,
    'title' => $pagePrefix . 'Other port',
    'slug' => '/e2e-other-port',
    'doktype' => PageRepository::DOKTYPE_LINK,
    $linkField => $otherPortUrl,
    'tstamp' => $now,
    'crdate' => $now,
    'perms_userid' => 1,
    'perms_user' => 31,
]);
$otherPortPage = (int)$pages->lastInsertId();

$siteConfiguration = getcwd() . '/config/sites/multisite/config.yaml';
if (!is_file($siteConfiguration)) {
    mkdir(dirname($siteConfiguration), 0775, true);
    file_put_contents($siteConfiguration, Yaml::dump([
        'rootPageId' => $multisiteRoot,
        'base' => 'http://v' . getenv('INSTANCE_MAJOR') . '.semantilizer-multisite.ddev.site/',
        'languages' => [['languageId' => 0, 'title' => 'English', 'enabled' => true, 'base' => '/', 'locale' => 'en_US.UTF-8', 'navigationTitle' => 'English', 'flag' => 'us']],
    ], 4));
    GeneralUtility::makeInstance(CacheManager::class)->flushCaches();
}

echo json_encode(compact('victimPage', 'victimUser', 'template', 'hiddenPage', 'adminPage', 'linkPage', 'legitHeadline', 'multisitePage', 'multisiteHeadline', 'otherPortPage', 'otherPortUrl'), JSON_THROW_ON_ERROR) . "\n";
