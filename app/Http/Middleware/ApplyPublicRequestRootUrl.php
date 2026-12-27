<?php

namespace App\Http\Middleware;

use App\Ark\Runtime\Surfaces\PublicRootUrlConfigurator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Boot may pin URL generation to APP_URL while the process request host is local.
 * Each public request must generate links on that request host.
 */
final class ApplyPublicRequestRootUrl
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        PublicRootUrlConfigurator::applyForRequest($request);

        return $next($request);
    }
}
