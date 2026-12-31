<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\TenantContext;
use Modules\Identity\Support\TenantSelection;

class NoAccessController
{
    /**
     * Tell a user without a role, or whose only tenant is suspended, why they see nothing.
     */
    public function __invoke(
        Request $request,
        Access $access,
        AccessRules $rules,
        TenantContext $tenants,
        TenantSelection $selection,
    ): Response|RedirectResponse {
        $user = $request->user();

        if ($access->admits($user) || $selection->entranceFor($user) !== 'access.none') {
            return redirect(config()->string('fortify.home'));
        }

        return Inertia::render('auth/no-access', [
            'suspendedTenant' => $rules->hasTenants() ? $tenants->tenantsOf($user)->first()?->name : null,
        ]);
    }
}
