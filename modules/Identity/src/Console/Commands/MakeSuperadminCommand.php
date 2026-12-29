<?php

namespace Modules\Identity\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Identity\Actions\CreateInvitation;
use Modules\Identity\Actions\MakeSuperadmin;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

#[Signature('identity:superadmin {email : The email address of the person}')]
#[Description('Make someone a superadmin, or print an invitation link when they have no account')]
class MakeSuperadminCommand extends Command
{
    public function handle(MakeSuperadmin $makeSuperadmin, CreateInvitation $createInvitation): int
    {
        $email = Str::lower($this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => ['email', 'max:255']])->fails()) {
            $this->components->error("[{$email}] is not an email address.");

            return self::FAILURE;
        }

        $user = User::findByEmail($email);

        if ($user === null) {
            $url = $createInvitation->handle(null, $email, Invitation::SUPERADMIN, null);

            $this->components->info("{$email} has no account yet. This link makes them a superadmin. It works once, and for 7 days:");
            $this->line($url);

            return self::SUCCESS;
        }

        // Anyone can register an address they do not own and wait for this command.
        if (! $user->hasVerifiedEmail()) {
            $this->components->error("{$email} has not verified their email address. Ask them to do that first.");

            return self::FAILURE;
        }

        $makeSuperadmin->handle($user);

        $this->components->info("{$email} is now a superadmin.");

        return self::SUCCESS;
    }
}
