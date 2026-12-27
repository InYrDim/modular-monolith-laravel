<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Identity\Concerns\PasswordValidationRules;
use Modules\Identity\Concerns\ProfileValidationRules;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

/**
 * Creates the account of an invited person, and accepts their invitation.
 */
class RegisterInvitedUser
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly AcceptInvitation $acceptInvitation) {}

    /**
     * The email always comes from the invitation, never from the form.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Invitation $invitation, string $token, array $input): User
    {
        /** @var array{name: string, email: string, password: string} $attributes */
        $attributes = Validator::make([...$input, 'email' => $invitation->email], [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($attributes, $token): User {
            $user = User::create($attributes);

            $this->acceptInvitation->handle($user, $token);

            return $user;
        });
    }
}
