<?php

namespace Modules\Identity\Http\Controllers\Tenants;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\Tenants\CreateTenant;
use Modules\Identity\Http\Requests\Tenants\TenantStoreRequest;
use Modules\Identity\Http\Requests\Tenants\TenantUpdateRequest;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\TenantEntry;
use Modules\Identity\Support\AccessOverview;
use Modules\Identity\Support\AccessRules;

/**
 * Lets superadmins manage the tenants, without entering them.
 */
class TenantController
{
    /**
     * Show every tenant, and the superadmins.
     */
    public function index(Request $request, AccessOverview $overview): Response
    {
        return Inertia::render('identity/tenants/index', [
            'tenants' => $this->summaries()
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25)
                ->through($this->summarize(...)),
            'superadmins' => $overview->superadmins($request->user()),
        ]);
    }

    /**
     * Create a tenant, and invite its first admin.
     */
    public function store(TenantStoreRequest $request, CreateTenant $createTenant): RedirectResponse
    {
        $createTenant->handle($request->validated('name'), $request->validated('email'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tenant created, and its admin invited.')]);

        return to_route('tenants.index');
    }

    /**
     * Show one tenant, and which superadmins entered it.
     */
    public function show(Tenant $tenant): Response
    {
        return Inertia::render('identity/tenants/show', [
            'tenant' => $this->summarize($this->summaries()->findOrFail($tenant->id)),
            'entries' => $tenant->entries()
                ->with('user:id,name')
                ->latest('entered_at')
                ->latest('id')
                ->paginate(25)
                ->through(fn (TenantEntry $entry): array => [
                    'id' => $entry->id,
                    'name' => $entry->user?->name,
                    'email' => $entry->user_email,
                    'enteredAt' => $entry->entered_at->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Rename a tenant, suspend it, or activate it again.
     */
    public function update(TenantUpdateRequest $request, Tenant $tenant): RedirectResponse
    {
        $tenant->fill($request->safe()->only('name'));

        if ($request->has('suspended')) {
            $tenant->suspended_at = $request->boolean('suspended') ? ($tenant->suspended_at ?? now()) : null;
        }

        $tenant->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $request->has('suspended') => __('Tenant renamed.'),
            $tenant->isSuspended() => __('Tenant suspended.'),
            default => __('Tenant activated.'),
        }]);

        return to_route('tenants.show', $tenant);
    }

    /**
     * @return Builder<Tenant>
     */
    private function summaries(): Builder
    {
        return Tenant::query()
            ->withCount('memberships')
            ->withExists(['memberships as has_admin' => fn (Builder $query) => $query->where('role', AccessRules::ADMIN)])
            ->with('invitations', fn ($query) => $query->where('role', AccessRules::ADMIN)->orderBy('id'));
    }

    /**
     * @return array{id: int, name: string, isSuspended: bool, members: int, hasAdmin: bool, invitedAdmin: string|null}
     */
    private function summarize(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'isSuspended' => $tenant->isSuspended(),
            'members' => (int) $tenant->getAttribute('memberships_count'),
            'hasAdmin' => (bool) $tenant->getAttribute('has_admin'),
            'invitedAdmin' => $tenant->invitations
                ->first(fn (Invitation $invitation): bool => ! $invitation->hasExpired())
                ?->email,
        ];
    }
}
