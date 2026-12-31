<?php

namespace Modules\Identity\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Context;
use LogicException;
use Modules\Identity\Contracts\CurrentTenant;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

/**
 * Knows the current tenant, and what a user has to do with it.
 *
 * With tenants, ResolveTenant sets the current one on every request. It is kept as
 * hidden data in Laravel's Context, which travels with queued jobs. Without tenants,
 * it is the one that the first migration created.
 *
 * What it finds is remembered for one request, and forgotten when a tenant or a
 * membership changes.
 */
class TenantContext implements CurrentTenant
{
    private const KEY = 'identity.tenant_id';

    private ?int $onlyTenantId = null;

    /** @var array<int, string|null> */
    private array $roles = [];

    /** @var array<int, Collection<int, Tenant>> */
    private array $tenants = [];

    public function __construct(private readonly AccessRules $rules) {}

    /**
     * Get the id of the current tenant.
     *
     * @throws LogicException when there is no tenant, or when it is unclear which one is meant
     */
    public function id(): int
    {
        return $this->current() ?? throw new LogicException(
            'There is no current tenant. Protect the route with "tenant", or dispatch the job from a request in a tenant.',
        );
    }

    /**
     * Get the id of the current tenant, or null outside every tenant.
     */
    public function current(): ?int
    {
        return $this->rules->hasTenants()
            ? Context::getHidden(self::KEY)
            : $this->onlyTenantId ??= $this->onlyTenantId();
    }

    /**
     * Work in a tenant from now on, or outside every tenant.
     */
    public function switchTo(?int $tenantId): void
    {
        $this->forget();

        Context::addHidden(self::KEY, $tenantId);
    }

    /**
     * Get the role of the user in the current tenant, or null when they have none.
     */
    public function roleOf(User $user): ?string
    {
        if (! array_key_exists($user->id, $this->roles)) {
            $tenantId = $this->current();

            $this->roles[$user->id] = $tenantId === null ? null : Membership::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->id)
                ->value('role');
        }

        return $this->roles[$user->id];
    }

    /**
     * Get the tenants that the user belongs to, suspended ones included.
     *
     * @return Collection<int, Tenant>
     */
    public function tenantsOf(User $user): Collection
    {
        return $this->tenants[$user->id] ??= $user->tenants()
            ->orderBy('tenants.name')
            ->orderBy('tenants.id')
            ->get(['tenants.id', 'tenants.name', 'tenants.suspended_at'])
            ->toBase();
    }

    public function forget(): void
    {
        $this->onlyTenantId = null;
        $this->roles = [];
        $this->tenants = [];
    }

    private function onlyTenantId(): int
    {
        $ids = Tenant::query()->limit(2)->pluck('id');

        if ($ids->count() !== 1) {
            throw new LogicException($ids->isEmpty()
                ? 'There is no tenant. A product for one organization needs the one that its first migration creates.'
                : 'There is more than one tenant, but config/access.php says that the product is for one organization.');
        }

        return $ids->sole();
    }
}
