<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Events;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Fluid\View\StandaloneView;
use Zeroseven\Semantilizer\Utility\TranslationUtility;

class ValidationEvent
{
    protected const TEMPLATE = 'EXT:z7_semantilizer/Resources/Private/Templates/Backend/PageHeader.html';

    protected const IGNORED_DOKTYPES = [
        PageRepository::DOKTYPE_LINK,
        PageRepository::DOKTYPE_SHORTCUT,
        PageRepository::DOKTYPE_BE_USER_SECTION,
        PageRepository::DOKTYPE_MOUNTPOINT,
        PageRepository::DOKTYPE_SPACER,
        PageRepository::DOKTYPE_SYSFOLDER,
        255, // Recycler (removed in TYPO3 13, kept for TYPO3 12)
    ];

    protected int $pageUid = 0;
    protected int $languageUid = 0;
    protected array $tsConfig = [];

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        $request = $event->getRequest();

        $this->pageUid = (int)($request->getQueryParams()['id'] ?? 0);
        $this->languageUid = $this->resolveLanguageUid($event, $request);
        $this->tsConfig = $this->getTsConfig();

        $this->skipSemantilizer() || $event->addHeaderContent($this->render($request));
    }

    private function resolveLanguageUid(ModifyPageLayoutContentEvent $event, ServerRequestInterface $request): int
    {
        // TYPO3 >= 14: The page module provides a page context with the selected languages
        if (method_exists($event, 'getPageContext')) {
            return max(0, (int)$event->getPageContext()->getPrimaryLanguageId());
        }

        // TYPO3 12/13
        $moduleData = $request->getAttribute('moduleData');

        return $moduleData instanceof ModuleData ? max(0, (int)$moduleData->get('language')) : 0;
    }

    private function getTsConfig(): array
    {
        if ($this->pageUid > 0 && $pagesTsConfig = BackendUtility::getPagesTSconfig($this->pageUid)) {
            return $pagesTsConfig['tx_semantilizer.'] ?? [];
        }

        return [];
    }

    private function getPageData(): ?array
    {
        if ($this->pageUid <= 0 || !($backendUser = $this->getBackendUser())) {
            return null;
        }

        if (!BackendUtility::readPageAccess($this->pageUid, $backendUser->getPagePermsClause(Permission::PAGE_SHOW))) {
            return null;
        }

        if ($this->languageUid > 0) {
            return TranslationUtility::getTranslatedRecord('pages', $this->pageUid, $this->languageUid, $backendUser);
        }

        return BackendUtility::getRecord('pages', $this->pageUid) ?: null;
    }

    private function getPreviewUrl(ServerRequestInterface $request): ?UriInterface
    {
        $previewUrl = PreviewUriBuilder::create($this->pageUid)->withLanguage($this->languageUid)->buildUri();

        // The browser cannot load pages of other domains, so let the backend do it
        if ($previewUrl !== null && !$this->isSameOrigin($previewUrl, $request)) {
            return GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('ajax_semantilizer_preview', [
                'page' => $this->pageUid,
                'language' => $this->languageUid,
            ]);
        }

        return $previewUrl;
    }

    private function isSameOrigin(UriInterface $url, ServerRequestInterface $request): bool
    {
        if ($url->getHost() === '') {
            return true;
        }

        // The normalized params respect the configuration of reverse proxies
        $normalizedParams = $request->getAttribute('normalizedParams');
        $backendUrl = $normalizedParams instanceof NormalizedParams ? new Uri($normalizedParams->getRequestHost()) : $request->getUri();

        return ($url->getScheme() ?: $backendUrl->getScheme()) === $backendUrl->getScheme()
            && strcasecmp($url->getHost(), $backendUrl->getHost()) === 0
            && $url->getPort() === $backendUrl->getPort();
    }

    private function skipSemantilizer(): bool
    {
        return

            // The page must be available
            empty($pageData = $this->getPageData())

            // Ts configuration can be loaded
            || empty($this->tsConfig)

            // The "doktype" must not be disabled
            || in_array((int)($pageData['doktype'] ?? 0), array_merge(self::IGNORED_DOKTYPES, GeneralUtility::intExplode(',', (string)($this->tsConfig['disabledDoktypes'] ?? ''), true)), true)

            // The page uid must not be disabled
            || in_array($this->pageUid, GeneralUtility::intExplode(',', (string)($this->tsConfig['disabledPages'] ?? ''), true), true);
    }

    private function clearCache(): void
    {
        try {
            GeneralUtility::makeInstance(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_' . $this->pageUid]);
        } catch (NoSuchCacheGroupException) {
        }
    }

    private function renderView(ServerRequestInterface $request, string $identifier): string
    {
        // TYPO3 >= 13
        if (interface_exists(ViewFactoryInterface::class)) {
            $view = GeneralUtility::makeInstance(ViewFactoryInterface::class)->create(new ViewFactoryData(
                templatePathAndFilename: GeneralUtility::getFileAbsFileName(self::TEMPLATE),
                request: $request,
            ));
            $view->assign('identifier', $identifier);

            return $view->render();
        }

        // TYPO3 12
        $view = GeneralUtility::makeInstance(StandaloneView::class);
        $view->setTemplatePathAndFilename(GeneralUtility::getFileAbsFileName(self::TEMPLATE));
        $view->setRequest($request);
        $view->assign('identifier', $identifier);

        return $view->render();
    }

    private function render(ServerRequestInterface $request): string
    {
        // Define JavaScript parameters
        $url = (string)$this->getPreviewUrl($request);
        $identifier = uniqid('js-', false);
        $contentSelectors = GeneralUtility::trimExplode(',', (string)($this->tsConfig['contentSelectors'] ?? ''), true);

        // Configure page renderer
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $pageRenderer->addCssFile('EXT:z7_semantilizer/Resources/Public/Css/Backend/Styles.css');
        $pageRenderer->addInlineLanguageLabelFile('EXT:z7_semantilizer/Resources/Private/Language/locallang.xlf', 'overview');
        $pageRenderer->addInlineLanguageLabelFile('EXT:z7_semantilizer/Resources/Private/Language/locallang.xlf', 'notification');

        // Load module
        $target = JavaScriptModuleInstruction::create('@zeroseven/semantilizer/Semantilizer.js', 'Semantilizer')->instance($url, $identifier, ...$contentSelectors);
        $pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction($target);

        // Clear frontend cache
        $this->clearCache();

        // Render view
        return $this->renderView($request, $identifier);
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }
}
