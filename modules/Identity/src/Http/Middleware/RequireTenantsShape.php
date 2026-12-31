<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Support\AccessRules;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides the pages about tenants in a product for one organization.
 *
 * The routes always exist, because the frontend imports them.
 */
class RequireTenantsShape
{
    public function __construct(private readonly AccessRules $rules) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->rules->hasTenants(), 404);

        return $next($request);
    }
}
