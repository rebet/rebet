<?php

declare(strict_types=1);

namespace Rebet\Routing\Middleware;

use Rebet\Http\Request;
use Rebet\Http\Response;

/**
 * Routing Middleware Interface
 *
 * The routing middleware is the callable that handles an incoming request and passes it to the next middleware (or the route).
 * The middleware can be defined in the configuration (Router.middlewares) or the route by the instantiation definition of the class
 * that implements this interface, or the closure like function(Request $request, \Closure $next): Response.
 *
 * @see \Rebet\Routing\Router
 * @see \Rebet\Pipeline\Pipeline
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
interface RoutingMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Request  $request
     * @param  \Closure $next    function(Request $request): Response
     * @return Response
     */
    public function __invoke(Request $request, \Closure $next): Response;
}
