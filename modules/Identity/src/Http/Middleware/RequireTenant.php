<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Support\Access;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops users who have an account, but no role in the product.
 *
 * Available on routes as "tenant". It runs after "auth", and before a record is
 * loaded from the URL.
 */
class RequireTenant
{
    public function __construct(private readonly Access $access) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->access->admits($request->user())) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403);

        return to_route('access.none');
    }
}
