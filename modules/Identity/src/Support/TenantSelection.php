<?php

namespace Modules\Identity\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

/**
 * Remembers in which tenant someone works, and checks it on every request.
 *
 * Someone who belongs to one tenant is in it without choosing. A superadmin is
 * outside every tenant until they enter one, also when they are a member somewhere,
 * because EnterTenant has to record it.
 */
class TenantSelection
{
    /**
     * The tenant of the page that sent a request. See resources/js/lib/tenant-header.ts.
     */
    public const HEADER = 'X-Tenant';

    private const CHOSEN = 'identity.tenant.chosen';

    private const ENTERED = 'identity.tenant.entered';

    public function __construct(
        private readonly Session $session,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * Get the tenant that the user may work in now, or null when they have to choose or cannot.
     */
    public function resolve(?User $user): ?int
    {
        // Otherwise the next superadmin in this session would be in the tenant without a record.
        if (! $user?->isSuperadmin()) {
            $this->session->forget(self::ENTERED);
        }

        if ($user === null) {
            return null;
        }

        $selectedId = $this->session->get($this->key($user));

        if ($user->isSuperadmin()) {
            return $selectedId === null ? null : Tenant::query()->whereKey($selectedId)->value('id');
        }

        $tenants = $this->tenants->tenantsOf($user);
        $tenant = $tenants->firstWhere('id', $selectedId) ?? ($tenants->count() === 1 ? $tenants->first() : null);

        return $tenant === null || $tenant->isSuspended() ? null : $tenant->id;
    }

    /**
     * Work in a tenant from the next request on. Whether the user may do that is decided elsewhere.
     */
    public function select(User $user, Tenant $tenant): void
    {
        $this->session->put($this->key($user), $tenant->id);

        // Pages of the previous tenant must not come back from the memory of the browser.
        Inertia::clearHistory();
    }

    public function leave(User $user): void
    {
        $this->session->forget($this->key($user));

        Inertia::clearHistory();
    }

    /**
     * Get the name of the route for someone who is not in a tenant.
     */
    public function entranceFor(User $user): string
    {
        return match (true) {
            $user->isSuperadmin() => 'tenants.index',
            $this->tenants->tenantsOf($user)->count() > 1 => 'tenants.choose',
            default => 'access.none',
        };
    }

    /**
     * Whether the page that sent the request was opened in another tenant than the current one.
     */
    public function hasChangedSince(Request $request): bool
    {
        $openedIn = $request->headers->get(self::HEADER);

        return $openedIn !== null && $openedIn !== (string) $this->tenants->current();
    }

    /**
     * Superadmins have a key of their own, so becoming one does not count as entering a tenant.
     */
    private function key(User $user): string
    {
        return $user->isSuperadmin() ? self::ENTERED : self::CHOSEN;
    }
}
