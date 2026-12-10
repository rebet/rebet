<?php

declare(strict_types=1);

namespace Rebet\Routing\Middleware;

use Override;
use Rebet\Http\Request;
use Rebet\Http\Response;
use Rebet\Http\Session\Session;

/**
 * [Routing Middleware] Start Session Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class StartSession implements RoutingMiddleware
{
    /**
     * Handle Start Session Middleware.
     *
     * @param  Request  $request
     * @param  \Closure $next
     * @return Response
     */
    #[Override]
    public function __invoke(Request $request, \Closure $next): Response
    {
        $session = new Session();
        $session->start();
        $request->session($session);

        $response = $next($request);

        return $response;
    }

    /**
     * Terminate the middleware.
     *
     * @param  Request  $request
     * @param  Response $response
     * @return void
     */
    public function terminate(Request $request, Response $response): void
    {
        $request->session()->save();
    }
}
