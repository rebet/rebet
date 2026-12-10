<?php

declare(strict_types=1);

namespace Rebet\Routing\Middleware;

use Override;
use Rebet\Http\Request;
use Rebet\Http\Response;
use Rebet\Tools\Tinker\Tinker;
use Rebet\View\View;

/**
 * [Routing Middleware] Set Request Input Data To View Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class SetRequestInputDataToView implements RoutingMiddleware
{
    /**
     * Handle Set Request Input Data To View Middleware.
     *
     * @param  Request  $request
     * @param  \Closure $next
     * @return Response
     */
    #[Override]
    public function __invoke(Request $request, \Closure $next): Response
    {
        View::share('input', Tinker::promise(fn() => $request->input()));
        return $next($request);
    }
}
