<?php

namespace Modules\Identity\Support;

use LogicException;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

/**
 * Knows the current tenant, and the role that a user has in it.
 *
 * What it finds is remembered for one request, and forgotten when a tenant or a
 * membership changes.
 */
class TenantContext
{
    private ?int $tenantId = null;

    /** @var array<int, string|null> */
    private array $roles = [];

    /**
     * Get the id of the current tenant.
     *
     * @throws LogicException when there is no tenant, or when it is unclear which one is meant
     */
    public function id(): int
    {
        return $this->tenantId ??= $this->onlyTenantId();
    }

    /**
     * Get the role of the user in the current tenant, or null when they have none.
     */
    public function roleOf(User $user): ?string
    {
        if (! array_key_exists($user->id, $this->roles)) {
            $this->roles[$user->id] = Membership::query()
                ->where('tenant_id', $this->id())
                ->where('user_id', $user->id)
                ->value('role');
        }

        return $this->roles[$user->id];
    }

    public function forget(): void
    {
        $this->tenantId = null;
        $this->roles = [];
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
