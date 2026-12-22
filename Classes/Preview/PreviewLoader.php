<?php

declare(strict_types=1);

namespace Zeroseven\Semantilizer\Preview;

use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\CookieScope;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Loads a frontend page on the server with the session of the backend user.
 */
class PreviewLoader
{
    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly SiteFinder $siteFinder,
    ) {
    }

    /** @throws RuntimeException|\GuzzleHttp\Exception\GuzzleException */
    public function load(UriInterface $uri, string $token, BackendUserAuthentication $backendUser, string $sitePath): string
    {
        $allowedOrigins = $this->getAllowedOrigins();
        $this->assertAllowedUri($uri, $allowedOrigins);

        // The backend session token is bound to a domain, so issue the current session for the domain of the page
        $cookieScope = $this->createCookieScope($uri->getHost(), $sitePath);
        $sessionCookie = new SetCookie([
            'Name' => BackendUserAuthentication::getCookieName(),
            'Value' => $backendUser->getSession()->getJwt($cookieScope),
            'Domain' => $cookieScope->domain,
            'Path' => $cookieScope->path,
            'Secure' => $uri->getScheme() === 'https',
            'HttpOnly' => true,
            'Discard' => true,
        ]);

        $response = $this->requestFactory->request((string)$uri, 'GET', [
            'allow_redirects' => [
                'max' => 5,
                'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $redirectUri) use ($allowedOrigins): void {
                    $this->assertAllowedUri($redirectUri, $allowedOrigins);
                },
            ],
            'connect_timeout' => 5,
            'cookies' => new CookieJar(false, [$sessionCookie]),
            'headers' => ['X-Semantilizer' => $token],
            'http_errors' => false,
            'timeout' => 15,
        ]);

        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException(sprintf('The page returned the status code %d.', $response->getStatusCode()), 1797850001);
        }

        if (!str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html')) {
            throw new RuntimeException(sprintf('The page returned the content type "%s".', $response->getHeaderLine('Content-Type')), 1797850002);
        }

        return (string)$response->getBody();
    }

    /**
     * Only hosts of the site configuration (including languages with an own domain) may be requested by the server, and
     * only on the port of the configuration. Otherwise a redirect could reach services on other ports of these hosts that
     * are not public, e.g. if the domain resolves to the server itself.
     *
     * @return string[] Origins as "host" (standard port of HTTP and HTTPS) or "host:port"
     */
    private function getAllowedOrigins(): array
    {
        $origins = [];

        foreach ($this->siteFinder->getAllSites() as $site) {
            $origins[] = $this->getOrigin($site->getBase());

            foreach ($site->getAllLanguages() as $language) {
                $origins[] = $this->getOrigin($language->getBase());
            }
        }

        return array_values(array_unique(array_filter($origins)));
    }

    /** @param string[] $allowedOrigins */
    private function assertAllowedUri(UriInterface $uri, array $allowedOrigins): void
    {
        if (!in_array($uri->getScheme(), ['http', 'https'], true) || !in_array($this->getOrigin($uri), $allowedOrigins, true)) {
            throw new RuntimeException(sprintf('The host "%s" is not part of a site configuration.', $this->getOrigin($uri)), 1797850003);
        }
    }

    /**
     * The port is empty for the standard port of the scheme (PSR-7), so a redirect from HTTP to HTTPS is still possible.
     */
    private function getOrigin(UriInterface $uri): string
    {
        $host = strtolower($uri->getHost());

        return $host !== '' && $uri->getPort() !== null ? $host . ':' . $uri->getPort() : $host;
    }

    /**
     * Same rules as in \TYPO3\CMS\Core\Http\CookieScopeTrait, but for the domain of the page instead of the current one.
     */
    private function createCookieScope(string $host, string $sitePath): CookieScope
    {
        $cookieDomain = (string)(($GLOBALS['TYPO3_CONF_VARS']['BE']['cookieDomain'] ?? '') ?: ($GLOBALS['TYPO3_CONF_VARS']['SYS']['cookieDomain'] ?? ''));

        if (str_starts_with($cookieDomain, '/')) {
            $cookieDomain = @preg_match($cookieDomain, $host, $matches) ? $matches[0] : '';
        }

        $cookieDomain = trim($cookieDomain, '.');

        return $cookieDomain === '' ? new CookieScope($host, true, $sitePath) : new CookieScope($cookieDomain, false, '/');
    }
}
