<?php

namespace Modules\Identity\Actions\Fortify;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Modules\Identity\Actions\CancelEmailChange;
use Modules\Identity\Concerns\PasswordValidationRules;
use Modules\Identity\Models\User;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly CancelEmailChange $cancelEmailChange) {}

    /**
     * Validate and reset the user's forgotten password.
     *
     * A reset is also how an owner takes back an account someone else got into,
     * so linked social accounts and a waiting email change are removed. The owner's
     * own account is linked again at their next social login.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill([
                'password' => $input['password'],
            ])->save();

            $user->socialAccounts()->delete();
            $this->cancelEmailChange->handle($user);
        });
    }
}
