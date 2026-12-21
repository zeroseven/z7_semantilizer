<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

class Request extends AbstractMiddleware
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Disable cache on some conditions. TSFE->set_no_cache() would be ignored if "disableNoCacheParameter" is set
        try {
            if ($this->isSemantilizerRequest($request)
                && GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('backend.user', 'isLoggedIn', false)
            ) {
                $cacheInstruction = $request->getAttribute('frontend.cache.instruction') ?? new CacheInstruction();
                $cacheInstruction->disableCache(sprintf('Semantilizer frontend request (%s)', self::class));
                $request = $request->withAttribute('frontend.cache.instruction', $cacheInstruction);
            }
        } catch (AspectNotFoundException $e) {
        }

        // Go your way …
        return $handler->handle($request);
    }
}
