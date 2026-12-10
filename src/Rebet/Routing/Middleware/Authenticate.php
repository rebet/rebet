<?php

declare(strict_types=1);

namespace Rebet\Routing\Middleware;

use Override;
use Rebet\Auth\Auth;
use Rebet\Http\Request;
use Rebet\Http\Response;

/**
 * [Routing Middleware] Authenticate Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Authenticate implements RoutingMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param  \Closure $next
     * @return Response
     */
    #[Override]
    public function __invoke(Request $request, \Closure $next): Response
    {
        return Auth::authenticate($request) ?? $next($request);
    }
}
