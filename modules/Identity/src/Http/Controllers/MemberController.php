<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\ChangeMemberRole;
use Modules\Identity\Actions\RemoveMember;
use Modules\Identity\Http\Requests\Access\MemberUpdateRequest;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\TenantContext;

class MemberController
{
    /**
     * Show the members of the tenant and the open invitations.
     */
    public function index(Request $request, Access $access, TenantContext $tenants): Response
    {
        $user = $request->user();

        $members = Membership::query()
            ->with('user:id,name,email,email_verified_at')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('tenant_id', $tenants->id())
            ->orderBy('users.name')
            ->orderBy('memberships.id')
            ->select('memberships.*')
            ->paginate(25)
            ->through(fn (Membership $membership): array => [
                'id' => $membership->id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
                'isVerified' => $membership->user->hasVerifiedEmail(),
                'role' => $membership->role,
                'isYou' => $membership->user_id === $user->id,
                'canManage' => $user->can('update', $membership),
            ]);

        return Inertia::render('identity/users', [
            'members' => $members,
            'invitations' => $this->invitations($user, $tenants->id()),
            'roles' => $user->can('users.manage') ? $access->assignableRoles($user) : [],
            'superadmins' => $user->can('superadmin') ? [
                'users' => $this->superadmins($user),
                'invitations' => $this->invitations($user, null),
            ] : null,
        ]);
    }

    /**
     * Give a member another role.
     */
    public function update(MemberUpdateRequest $request, Membership $membership, ChangeMemberRole $changeRole): RedirectResponse
    {
        $changeRole->handle($request->user(), $membership, $request->validated('role'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role changed.')]);

        return $this->backToUsers();
    }

    /**
     * End the access of a member.
     */
    public function destroy(Request $request, Membership $membership, RemoveMember $removeMember): RedirectResponse
    {
        Gate::authorize('delete', $membership);

        $removeMember->handle($request->user(), $membership);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User removed.')]);

        return $this->backToUsers();
    }

    /**
     * Users who just gave up their own rights cannot see the list any more.
     */
    private function backToUsers(): RedirectResponse
    {
        return Gate::allows('users.view')
            ? back(fallback: route('users.index'))
            : redirect(config()->string('fortify.home'));
    }

    /**
     * @return list<array{id: int, email: string, role: string, invitedBy: string|null, hasExpired: bool, canManage: bool}>
     */
    private function invitations(User $user, ?int $tenantId): array
    {
        return array_values(Invitation::query()
            ->with('inviter:id,name')
            ->where('tenant_id', $tenantId)
            ->orderBy('email')
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role,
                'invitedBy' => $invitation->inviter?->name,
                'hasExpired' => $invitation->hasExpired(),
                'canManage' => $user->can('update', $invitation),
            ])
            ->all());
    }

    /**
     * @return list<array{id: int, name: string, email: string, isYou: bool}>
     */
    private function superadmins(User $user): array
    {
        return array_values(User::query()
            ->where('is_superadmin', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $superadmin): array => [
                'id' => $superadmin->id,
                'name' => $superadmin->name,
                'email' => $superadmin->email,
                'isYou' => $superadmin->is($user),
            ])
            ->all());
    }
}
