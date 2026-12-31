<?php

namespace Modules\Identity\Http\Controllers\Tenants;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\Tenants\EnterTenant;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Support\TenantContext;
use Modules\Identity\Support\TenantSelection;

/**
 * Lets a user choose in which tenant they work.
 */
class CurrentTenantController
{
    /**
     * Show the choice to someone who belongs to several tenants.
     */
    public function create(Request $request, TenantContext $tenants): Response|RedirectResponse
    {
        $user = $request->user();
        $options = $tenants->tenantsOf($user);

        if ($user->isSuperadmin() || $options->count() < 2) {
            return redirect(config()->string('fortify.home'));
        }

        return Inertia::render('auth/choose-tenant', [
            'tenants' => $options
                ->map(fn (Tenant $tenant): array => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'isSuspended' => $tenant->isSuspended(),
                ])
                ->values(),
        ]);
    }

    /**
     * Enter a tenant, or switch to it.
     */
    public function store(Request $request, Tenant $tenant, EnterTenant $enterTenant): RedirectResponse
    {
        $enterTenant->handle($request->user(), $tenant);

        return redirect(config()->string('fortify.home'));
    }

    /**
     * Leave the current tenant, as a superadmin.
     */
    public function destroy(Request $request, TenantSelection $selection): RedirectResponse
    {
        $selection->leave($request->user());

        return to_route('tenants.index');
    }
}
