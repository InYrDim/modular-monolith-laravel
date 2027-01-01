<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialUser;
use Modules\Identity\Exceptions\SocialLoginRefused;
use Modules\Identity\Models\SocialAccount;
use Modules\Identity\Models\User;
use Modules\Identity\Support\OpenedInvitation;
use Modules\Identity\Support\Registration;
use Modules\Identity\Support\SocialProviders;

/**
 * Decides which local account a social login may open.
 */
class ResolveSocialUser
{
    public function __construct(
        private readonly SocialProviders $providers,
        private readonly AddMember $addMember,
        private readonly OpenedInvitation $openedInvitation,
        private readonly Registration $registration,
    ) {}

    /**
     * Find, link, or register the user behind a social login.
     *
     * An existing account is only linked when this application has verified the
     * email and the provider hosts its mailbox. Otherwise anyone could register an
     * address they do not own and wait for its owner to log in, or open an account
     * through an address they used to own.
     *
     * @throws SocialLoginRefused
     */
    public function handle(string $provider, SocialUser $socialUser): User
    {
        $providerId = (string) $socialUser->getId();
        $label = $this->providers->label($provider);

        if ($providerId === '') {
            throw new SocialLoginRefused(__('Could not continue with :provider. Please try again.', ['provider' => $label]));
        }

        $linkedAccount = SocialAccount::query()
            ->with('user')
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first();

        if ($linkedAccount !== null) {
            return $linkedAccount->user;
        }

        $email = $this->providers->verifiedEmail($provider, $socialUser);

        if ($email === null) {
            throw new SocialLoginRefused(__(':provider has not verified your email address.', ['provider' => $label]));
        }

        return DB::transaction(function () use ($provider, $providerId, $label, $email, $socialUser): User {
            $user = User::findByEmail($email);
            $hostsMailbox = $this->providers->hostsMailbox($provider, $socialUser);

            if ($user === null) {
                $user = $this->register($email, (string) $socialUser->getName(), $hostsMailbox);
            } elseif (! $user->hasVerifiedEmail()) {
                throw new SocialLoginRefused(__('An account with this email already exists. Log in with your password and verify your email, then try again.'));
            } elseif ($user->socialAccounts()->where('provider', $provider)->exists()) {
                throw new SocialLoginRefused(__('This account is already connected to a different :provider account.', ['provider' => $label]));
            } elseif (! $hostsMailbox) {
                throw new SocialLoginRefused(__('An account with this email already exists. Log in with your password.'));
            }

            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_id' => $providerId,
            ]);

            return $user;
        });
    }

    /**
     * Create an account, with a verified email if this person owns the address today.
     *
     * The provider proves that when it hosts the mailbox, and an opened invitation
     * because its link was sent there. Anyone else may be a former owner, so they
     * have to open the verification email.
     *
     * While registration is closed, only an invited person gets an account. They
     * have no role until they accept the invitation.
     */
    private function register(string $email, string $name, bool $hostsMailbox): User
    {
        $isOpen = $this->registration->isOpen();
        $isInvited = $this->openedInvitation->isFor($email);

        if (! $isOpen && ! $isInvited) {
            throw new SocialLoginRefused(__('There is no account for this email address.'));
        }

        $user = User::create([
            'name' => Str::limit(trim($name) ?: Str::before($email, '@'), 255, ''),
            'email' => $email,
        ]);

        if ($hostsMailbox || $isInvited) {
            $user->markEmailAsVerified();
        }

        if ($isOpen) {
            $this->addMember->handle($user);
        }

        return $user;
    }
}
