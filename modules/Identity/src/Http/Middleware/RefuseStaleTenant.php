<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Support\Header;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Support\TenantContext;
use Modules\Identity\Support\TenantSelection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a form that was opened in one tenant and sent in another.
 *
 * All tabs of a browser share the current tenant, so someone can switch in one tab
 * while a page of the previous tenant is still open in another. Part of "tenant" on
 * routes.
 */
class RefuseStaleTenant
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly TenantSelection $selection,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->selection->hasChangedSince($request)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 409, $this->message());

        if ($request->isMethodSafe()) {
            // Part of a page would show the new tenant between data of the previous one.
            return $request->headers->has(Header::PARTIAL_COMPONENT)
                ? Inertia::location($request->fullUrl())
                : $next($request);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $this->message()]);

        return redirect(config()->string('fortify.home'), 303);
    }

    private function message(): string
    {
        $name = Tenant::query()->whereKey($this->tenants->current())->value('name');

        return $name === null
            ? __('Nothing was changed, because you are no longer in that tenant.')
            : __('Nothing was changed, because you now work in :tenant.', ['tenant' => $name]);
    }
}
