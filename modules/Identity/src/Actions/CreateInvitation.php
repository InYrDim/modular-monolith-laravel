<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

class CreateInvitation
{
    /**
     * Create an invitation and return its link, which cannot be read again later.
     *
     * An open invitation for the same email is replaced, and its link stops working.
     * Without a tenant, accepting the invitation makes someone a superadmin.
     *
     * @throws ValidationException when the inviter may not change the open invitation
     */
    public function handle(?int $tenantId, string $email, string $role, ?User $inviter): string
    {
        $email = Str::lower($email);

        return DB::transaction(function () use ($tenantId, $email, $role, $inviter): string {
            $invitation = Invitation::query()
                ->where('tenant_id', $tenantId)
                ->where('email', $email)
                ->lockForUpdate()
                ->first() ?? new Invitation;

            if ($invitation->exists && ! $invitation->hasExpired() && $inviter?->cannot('update', $invitation)) {
                throw ValidationException::withMessages([
                    'email' => __('This person already has an open invitation that you cannot change.'),
                ]);
            }

            // Always set the email: MySQL may have found a lookalike of the address.
            $invitation->email = $email;
            $invitation->role = $role;
            $invitation->tenant_id = $tenantId;
            $invitation->inviter()->associate($inviter);

            $token = $invitation->renewToken();
            $invitation->save();

            return route('invitations.show', $token);
        });
    }
}
