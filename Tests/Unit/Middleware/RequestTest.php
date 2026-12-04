<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Tests\Unit\Middleware;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Zeroseven\Semantilizer\Middleware\Request;

final class RequestTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private ?ServerRequestInterface $handledRequest = null;

    protected function tearDown(): void
    {
        unset($GLOBALS['TSFE']);
        parent::tearDown();
    }

    private function process(bool $withHeader, bool $loggedIn): ServerRequestInterface
    {
        $context = new Context();
        if ($loggedIn) {
            $backendUser = $this->getMockBuilder(BackendUserAuthentication::class)->disableOriginalConstructor()->getMock();
            $backendUser->user = ['uid' => 1, 'username' => 'admin'];
            $backendUser->userid_column = 'uid';
            $context->setAspect('backend.user', new UserAspect($backendUser));
        }
        GeneralUtility::setSingletonInstance(Context::class, $context);

        $request = new ServerRequest('https://example.com/', 'GET');
        if ($withHeader) {
            $request = $request->withHeader('X-Semantilizer', 'true');
        }

        $handler = new class($this) implements RequestHandlerInterface {
            public function __construct(private readonly RequestTest $test)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->setHandledRequest($request);

                return new Response();
            }
        };
        (new Request())->process($request, $handler);

        return $this->handledRequest;
    }

    public function setHandledRequest(ServerRequestInterface $request): void
    {
        $this->handledRequest = $request;
    }

    private function frontendController(): object
    {
        return new class() {
            public ?string $reason = null;
            public bool $internal = false;

            public function set_no_cache(string $reason = '', bool $internalRequest = false): void
            {
                $this->reason = $reason;
                $this->internal = $internalRequest;
            }
        };
    }

    #[Test]
    public function cacheIsDisabledForSemantilizerRequestOfBackendUser(): void
    {
        $GLOBALS['TSFE'] = $frontendController = $this->frontendController();
        $request = $this->process(true, true);

        if (class_exists(CacheInstruction::class)) {
            $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
            self::assertInstanceOf(CacheInstruction::class, $cacheInstruction);
            self::assertFalse($cacheInstruction->isCachingAllowed());
            self::assertNull($frontendController->reason);
        } else {
            self::assertNotNull($frontendController->reason);
            self::assertTrue($frontendController->internal, 'set_no_cache() must bypass disableNoCacheParameter');
        }
    }

    #[Test]
    public function cacheIsUntouchedWithoutBackendUser(): void
    {
        $GLOBALS['TSFE'] = $frontendController = $this->frontendController();
        $request = $this->process(true, false);

        self::assertNull($request->getAttribute('frontend.cache.instruction'));
        self::assertNull($frontendController->reason);
    }

    #[Test]
    public function cacheIsUntouchedWithoutSemantilizerHeader(): void
    {
        $GLOBALS['TSFE'] = $frontendController = $this->frontendController();
        $request = $this->process(false, true);

        self::assertNull($request->getAttribute('frontend.cache.instruction'));
        self::assertNull($frontendController->reason);
    }
}
