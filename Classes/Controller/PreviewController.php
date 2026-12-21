<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use Zeroseven\Semantilizer\Preview\PreviewLoader;

/**
 * Delivers the frontend output of a page for the Semantilizer, if the page runs on another domain than the backend.
 * The browser would block such a request (CORS) and would not send the backend session along with it.
 */
#[AsController]
final class PreviewController
{
    public function __construct(
        private readonly PreviewLoader $previewLoader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function fetch(ServerRequestInterface $request): ResponseInterface
    {
        $pageUid = (int)($request->getQueryParams()['page'] ?? 0);
        $languageUid = (int)($request->getQueryParams()['language'] ?? 0);
        $token = $request->getHeaderLine('X-Semantilizer');
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        if ($pageUid <= 0 || $languageUid < 0 || !preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $this->createResponse(400);
        }

        if (!$backendUser instanceof BackendUserAuthentication
            || !BackendUtility::readPageAccess($pageUid, $backendUser->getPagePermsClause(Permission::PAGE_SHOW))
            || !$backendUser->checkLanguageAccess($languageUid)
        ) {
            return $this->createResponse(403);
        }

        try {
            $uri = PreviewUriBuilder::create($pageUid)->withLanguage($languageUid)->buildUri();

            if ($uri === null) {
                return $this->createResponse(404);
            }

            $normalizedParams = $request->getAttribute('normalizedParams');
            $sitePath = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSitePath() : '/';

            return $this->createResponse(200, $this->previewLoader->load($uri, $token, $backendUser, $sitePath));
        } catch (Throwable $exception) {
            $this->logger->error('The Semantilizer could not load page {page}: {message}', [
                'page' => $pageUid,
                'message' => $exception->getMessage(),
            ]);

            return $this->createResponse(502);
        }
    }

    /**
     * Send the page as plain text. It is only parsed by the Semantilizer and must never be rendered on the backend domain.
     */
    private function createResponse(int $status, string $content = ''): ResponseInterface
    {
        $response = new Response('php://temp', $status, [
            'Cache-Control' => 'no-store',
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
        $response->getBody()->write($content);

        return $response;
    }
}
