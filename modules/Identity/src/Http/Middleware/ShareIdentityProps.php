<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\Registration;
use Modules\Identity\Support\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells every page whether people can register, and which tenant is open.
 */
class ShareIdentityProps
{
    public function __construct(
        private readonly AccessRules $rules,
        private readonly Registration $registration,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share([
            'canRegister' => fn (): bool => $this->registration->isOpen(),
            'tenancy' => fn (): ?array => $this->tenancy($request->user()),
        ]);

        return $next($request);
    }

    /**
     * Get the current tenant and the others to switch to, or null in a product for one organization.
     *
     * @return array{current: array{id: int, name: string}|null, others: list<array{id: int, name: string}>}|null
     */
    private function tenancy(?User $user): ?array
    {
        if (! $this->rules->hasTenants()) {
            return null;
        }

        $currentId = $this->tenants->current();
        $current = $currentId === null ? null : Tenant::query()->find($currentId, ['id', 'name']);

        return [
            'current' => $current === null ? null : $this->describe($current),
            'others' => $user === null ? [] : $this->others($user, $currentId),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function others(User $user, ?int $currentId): array
    {
        // A superadmin moves through the list of tenants instead.
        if ($user->isSuperadmin()) {
            return [];
        }

        return array_values($this->tenants->tenantsOf($user)
            ->reject(fn (Tenant $tenant): bool => $tenant->isSuspended() || $tenant->id === $currentId)
            ->map($this->describe(...))
            ->all());
    }

    /**
     * @return array{id: int, name: string}
     */
    private function describe(Tenant $tenant): array
    {
        return ['id' => $tenant->id, 'name' => $tenant->name];
    }
}
