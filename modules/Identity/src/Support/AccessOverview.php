<?php

namespace Modules\Identity\Support;

use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

/**
 * Lists who has access and who is invited, as props for the pages that manage it.
 */
class AccessOverview
{
    /**
     * Get the open invitations to a tenant, or to become a superadmin when there is none.
     *
     * @return list<array{id: int, email: string, role: string, invitedBy: string|null, hasExpired: bool, canManage: bool}>
     */
    public function invitations(User $viewer, ?int $tenantId): array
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
                'canManage' => $viewer->can('update', $invitation),
            ])
            ->all());
    }

    /**
     * @return array{
     *     users: list<array{id: int, name: string, email: string, isYou: bool}>,
     *     invitations: list<array{id: int, email: string, role: string, invitedBy: string|null, hasExpired: bool, canManage: bool}>,
     * }
     */
    public function superadmins(User $viewer): array
    {
        $users = User::query()
            ->where('is_superadmin', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $superadmin): array => [
                'id' => $superadmin->id,
                'name' => $superadmin->name,
                'email' => $superadmin->email,
                'isYou' => $superadmin->is($viewer),
            ]);

        return [
            'users' => array_values($users->all()),
            'invitations' => $this->invitations($viewer, null),
        ];
    }
}
