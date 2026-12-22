<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

abstract class AbstractMiddleware implements MiddlewareInterface
{
    /**
     * A Semantilizer request is sent by the backend module and is only accepted for logged in backend users.
     */
    protected function isSemantilizerRequest(ServerRequestInterface $request): bool
    {
        if (!$request->hasHeader('X-Semantilizer')) {
            return false;
        }

        try {
            return (bool)GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('backend.user', 'isLoggedIn', false);
        } catch (AspectNotFoundException) {
            return false;
        }
    }

    abstract public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface;
}
