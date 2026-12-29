<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\TenantSelection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops users who are not in a tenant, or have no role in the product.
 *
 * Part of "tenant" on routes. It runs after "auth", and before a record is loaded
 * from the URL.
 */
class RequireTenant
{
    public function __construct(
        private readonly Access $access,
        private readonly TenantSelection $selection,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($this->access->admits($user)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403);

        // Keep a message for the page that the user ends up on.
        $request->session()->reflash();

        return to_route($this->selection->entranceFor($user), status: 303);
    }
}
