<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\TenantContext;
use Modules\Identity\Support\TenantSelection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds out in which tenant the user works, on every request with a session.
 *
 * It never blocks anyone; the "tenant" middleware does that.
 */
class ResolveTenant
{
    public function __construct(
        private readonly AccessRules $rules,
        private readonly TenantContext $tenants,
        private readonly TenantSelection $selection,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->rules->hasTenants()) {
            return $next($request);
        }

        // Start from nothing, so the tenant of an earlier request never counts.
        $this->tenants->switchTo(null);
        $this->tenants->switchTo($this->selection->resolve($request->user()));

        // Only encrypted pages can be cleared from the memory of the browser.
        Inertia::encryptHistory();

        if ($this->selection->hasChangedSince($request)) {
            Inertia::clearHistory();
        }

        return $next($request);
    }
}
