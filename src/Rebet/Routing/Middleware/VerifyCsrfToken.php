<?php

declare(strict_types=1);

namespace Rebet\Routing\Middleware;

use Override;
use Rebet\Http\Cookie\Cookie;
use Rebet\Http\Exception\TokenMismatchException;
use Rebet\Http\Request;
use Rebet\Http\Response;
use Rebet\Http\Session\Session;
use Rebet\Tools\Utility\Nets;
use Rebet\Tools\Utility\Securities;
use Rebet\Tools\Utility\Strings;

/**
 * [Routing Middleware] Verify Csrf Token Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class VerifyCsrfToken implements RoutingMiddleware
{
    /**
     * @var string[] list of excludes wildcard url pattern.
     */
    protected $excludes;

    /**
     * Indicates whether the XSRF-TOKEN cookie should be set on the response.
     *
     * @var bool
     */
    protected $is_support_xsrf;

    /**
     * The XSRF-TOKEN cookie life time.
     *
     * @var int
     */
    protected $xsrf_lifetime;

    /**
     * Create Verify Csrf Token Middleware
     *
     * @param array<int, string> $excludes        (default: [])
     * @param bool               $is_support_xsrf (default: false)
     * @param int|string|null    $xsrf_lifetime   (default: depend on configure 'Rebet\Http\Cookie.expire')
     */
    public function __construct(array $excludes = [], bool $is_support_xsrf = false, $xsrf_lifetime = null)
    {
        $this->excludes        = $excludes;
        $this->is_support_xsrf = $is_support_xsrf;
        $this->xsrf_lifetime   = $xsrf_lifetime;
    }

    /**
     * Handle Verify CSRF Token Middleware.
     *
     * @param  Request  $request
     * @param  \Closure $next
     * @return Response
     */
    #[Override]
    public function __invoke(Request $request, \Closure $next): Response
    {
        $request->session()->initReusableToken();

        if ($this->verifyToken($request)) {
            $response = $next($request);
            if ($this->is_support_xsrf) {
                // The XSRF-TOKEN cookie must be readable by client-side JavaScript (ex: Angular's
                // HttpClientXsrfModule, Axios' xsrfCookieName) so it can be echoed back as the
                // X-XSRF-TOKEN header, so http_only must be false here (unlike other cookies).
                $response->headers->setCookie(Cookie::create('XSRF-TOKEN', Nets::encodeBase64Url(Securities::encrypt($request->session()->token())), $this->xsrf_lifetime, http_only: false));
            }
            return $response;
        }

        throw new TokenMismatchException("CSRF token mismatch.");
    }

    /**
     * Verify the token.
     *
     * @param  Request $request
     * @return boolean
     */
    protected function verifyToken(Request $request): bool
    {
        // Determine if the HTTP request uses a ‘read’ verb.
        if (in_array($request->getMethod(), ['HEAD', 'GET', 'OPTIONS'])) {
            return true;
        }

        // Determine if the request has a URI that should pass through CSRF verification.
        if (Strings::wildmatch($request->getRequestPath(), $this->excludes)) {
            return true;
        }

        // Verify the token
        [$key, $value] = $this->getTokenFrom($request);
        if ($request->session()->verifyToken($value, ...Session::analyzeTokenScope($key))) {
            return true;
        }

        return false;
    }

    /**
     * Get CSRF token from given request.
     *
     * @param  Request                          $request
     * @return array{0: string, 1: string|null} [key, value]
     */
    protected function getTokenFrom(Request $request): array
    {
        $token = $request->input('_token')
              ?: $request->getHeader('X-CSRF-TOKEN')
              ?: ($this->is_support_xsrf ? Securities::decrypt(Nets::decodeBase64Url($request->getHeader('X-XSRF-TOKEN') ?? '')) : null)
        ;
        if ($token) {
            return ['_token', $token];
        }

        foreach ($request->input() as $key => $value) {
            if (Strings::startsWith($key, '_token:')) {
                return [$key, $value];
            }
        }

        return ['_token', null];
    }
}
