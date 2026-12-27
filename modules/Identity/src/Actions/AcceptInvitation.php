<?php

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\LastAdminGuard;

/**
 * Gives an invited person the rights in their invitation. The only place that does.
 */
class AcceptInvitation
{
    public function __construct(
        private readonly AddMember $addMember,
        private readonly MakeSuperadmin $makeSuperadmin,
        private readonly LastAdminGuard $guard,
    ) {}

    /**
     * Accept the invitation behind a link, for the person it was sent to.
     *
     * @throws AuthorizationException when the user has another email address
     * @throws ValidationException when the link stopped working meanwhile, or the last admin would lose their role
     */
    public function handle(User $user, string $token): void
    {
        DB::transaction(function () use ($user, $token): void {
            // Lock it, so that two requests cannot use the same link.
            $invitation = Invitation::findByToken($token, lock: true) ?? throw ValidationException::withMessages([
                'invitation' => __('This invitation no longer works. Ask for a new one.'),
            ]);

            if ($invitation->email !== $user->email) {
                throw new AuthorizationException;
            }

            if (! $user->hasVerifiedEmail()) {
                // Someone else may have registered this address and left a passkey to get in with.
                $user->passkeys()->delete();
                $user->markEmailAsVerified();
            }

            if ($invitation->tenant_id === null) {
                $this->makeSuperadmin->handle($user);
            } else {
                $this->giveRole($user, $invitation->tenant_id, $invitation->role);
            }

            $invitation->delete();
        });
    }

    private function giveRole(User $user, int $tenantId, string $role): void
    {
        $membership = $user->memberships()->where('tenant_id', $tenantId)->first();

        if ($membership === null) {
            $this->addMember->handle($user, $tenantId, $role);

            return;
        }

        if ($role !== AccessRules::ADMIN) {
            $this->guard->ensureAdminRemains($membership, 'invitation');
        }

        $membership->update(['role' => $role]);
    }
}
