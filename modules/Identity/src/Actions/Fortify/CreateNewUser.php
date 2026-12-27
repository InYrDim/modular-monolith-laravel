<?php

namespace Modules\Identity\Actions\Fortify;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Modules\Identity\Actions\AddMember;
use Modules\Identity\Concerns\PasswordValidationRules;
use Modules\Identity\Concerns\ProfileValidationRules;
use Modules\Identity\Models\User;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly AddMember $addMember) {}

    /**
     * Validate and create a newly registered user, with the default role.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $this->addMember->handle($user);

            return $user;
        });
    }
}
