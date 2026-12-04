<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Disables the page cache for Semantilizer requests, because the rendered headlines contain backend user specific
 * edit information that must neither be served from nor written to the page cache.
 */
class Request extends AbstractMiddleware
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->isSemantilizerRequest($request)) {
            $request = $this->disableCache($request, sprintf('Semantilizer frontend request (%s)', self::class));
        }

        return $handler->handle($request);
    }

    protected function disableCache(ServerRequestInterface $request, string $reason): ServerRequestInterface
    {
        // TYPO3 >= 13
        if (class_exists(CacheInstruction::class)) {
            $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
            if (!$cacheInstruction instanceof CacheInstruction) {
                $cacheInstruction = new CacheInstruction();
            }
            $cacheInstruction->disableCache($reason);

            return $request->withAttribute('frontend.cache.instruction', $cacheInstruction);
        }

        // TYPO3 12: Mark as internal request, otherwise "disableNoCacheParameter" would silently keep the cache enabled
        $frontendController = $GLOBALS['TSFE'] ?? null;
        if (is_object($frontendController) && method_exists($frontendController, 'set_no_cache')) {
            $frontendController->set_no_cache($reason, true);
        }

        return $request;
    }
}
