<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Tests\Unit\Preview;

use GuzzleHttp\Cookie\CookieJar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\CookieScope;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Zeroseven\Semantilizer\Preview\PreviewLoader;

final class PreviewLoaderTest extends UnitTestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef';

    private array $options = [];
    private ?CookieScope $cookieScope = null;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['BE']['cookieName'] = 'be_typo_user';
        $GLOBALS['TYPO3_CONF_VARS']['BE']['cookieDomain'] = '';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['cookieDomain'] = '';
    }

    private function load(string $url, ?ResponseInterface $response = null): string
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects($response ? self::once() : self::never())->method('request')
            ->willReturnCallback(function (string $uri, string $method, array $options) use ($response): ResponseInterface {
                $this->options = $options;

                return $response ?? new HtmlResponse('');
            });

        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([
            new Site('relative', 1, ['base' => '/', 'languages' => []]),
            new Site('example', 2, ['base' => 'https://www.example.com/', 'languages' => [
                ['languageId' => 0, 'title' => 'English', 'base' => '/', 'locale' => 'en_US.UTF-8'],
                ['languageId' => 1, 'title' => 'German', 'base' => 'https://www.example.de/', 'locale' => 'de_DE.UTF-8'],
            ]]),
            new Site('port', 3, ['base' => 'https://www.example.net:8443/', 'languages' => []]),
        ]);

        $session = $this->createMock(UserSession::class);
        $session->method('getJwt')->willReturnCallback(function (?CookieScope $scope): string {
            $this->cookieScope = $scope;

            return 'jwt';
        });
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->method('getSession')->willReturn($session);

        return (new PreviewLoader($requestFactory, $siteFinder))->load(new Uri($url), self::TOKEN, $backendUser, '/');
    }

    public static function allowedUrlDataProvider(): array
    {
        return [
            'domain of a site' => ['https://www.example.com/page', 'www.example.com'],
            'domain of a language' => ['https://www.example.de/seite', 'www.example.de'],
            'domain and port of a site' => ['https://www.example.net:8443/page', 'www.example.net'],
        ];
    }

    #[Test]
    #[DataProvider('allowedUrlDataProvider')]
    public function pageIsLoadedWithTokenAndSessionForItsDomain(string $url, string $host): void
    {
        self::assertSame('<h1>Headline</h1>', $this->load($url, new HtmlResponse('<h1>Headline</h1>')));

        self::assertSame(['X-Semantilizer' => self::TOKEN], $this->options['headers']);
        self::assertEquals(new CookieScope($host, true, '/'), $this->cookieScope);

        $cookies = $this->options['cookies'];
        self::assertInstanceOf(CookieJar::class, $cookies);
        self::assertSame('be_typo_user=jwt', $cookies->withCookieHeader(new \GuzzleHttp\Psr7\Request('GET', $url))->getHeaderLine('Cookie'));
        self::assertSame('', $cookies->withCookieHeader(new \GuzzleHttp\Psr7\Request('GET', 'https://other.example.org/'))->getHeaderLine('Cookie'));
    }

    #[Test]
    public function configuredCookieDomainIsRespected(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['cookieDomain'] = '/\.example\.(com|de)$/';
        $this->load('https://www.example.de/', new HtmlResponse(''));

        self::assertEquals(new CookieScope('example.de', false, '/'), $this->cookieScope);
    }

    public static function forbiddenUrlDataProvider(): array
    {
        return [
            'unknown host' => ['https://www.example.org/'],
            'local service' => ['http://127.0.0.1:6379/'],
            'other port of a site' => ['https://www.example.com:8983/'],
            'site with port without its port' => ['https://www.example.net/'],
        ];
    }

    #[Test]
    #[DataProvider('forbiddenUrlDataProvider')]
    public function unknownHostsAreNotRequested(string $url): void
    {
        $this->expectException(RuntimeException::class);
        $this->load($url);
    }

    #[Test]
    public function redirectsToUnknownHostsAreNotFollowed(): void
    {
        $this->load('https://www.example.com/', new HtmlResponse(''));
        $onRedirect = $this->options['allow_redirects']['on_redirect'];

        $onRedirect(new Request(), new HtmlResponse(''), new Uri('https://www.example.de/'));

        $this->expectException(RuntimeException::class);
        $onRedirect(new Request(), new HtmlResponse(''), new Uri('http://169.254.169.254/'));
    }

    #[Test]
    public function redirectsToOtherPortsOfAllowedHostsAreNotFollowed(): void
    {
        $this->load('https://www.example.com/', new HtmlResponse(''));
        $onRedirect = $this->options['allow_redirects']['on_redirect'];

        // The standard ports of HTTP and HTTPS are allowed, e.g. for a redirect to HTTPS
        $onRedirect(new Request(), new HtmlResponse(''), new Uri('http://www.example.com/'));
        $onRedirect(new Request(), new HtmlResponse(''), new Uri('https://www.example.com:443/'));

        $this->expectException(RuntimeException::class);
        $onRedirect(new Request(), new HtmlResponse(''), new Uri('http://www.example.com:8765/'));
    }

    public static function unusableResponseDataProvider(): array
    {
        return [
            'error page' => [new HtmlResponse('Not found', 404)],
            'no html' => [new JsonResponse([])],
        ];
    }

    #[Test]
    #[DataProvider('unusableResponseDataProvider')]
    public function unusableResponsesAreRejected(ResponseInterface $response): void
    {
        $this->expectException(RuntimeException::class);
        $this->load('https://www.example.com/', $response);
    }
}
