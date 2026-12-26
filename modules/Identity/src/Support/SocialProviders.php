<?php

namespace Modules\Identity\Support;

use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialUser;
use Modules\Identity\Models\User;

/**
 * Decides which social login providers can be used, and what they vouch for.
 */
class SocialProviders
{
    /**
     * Whether the provider is switched on and has credentials.
     */
    public function isAvailable(string $provider): bool
    {
        return in_array($provider, $this->enabled(), true)
            && filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"));
    }

    /**
     * Get the buttons for logging in.
     *
     * @return list<array{name: string, label: string, url: string}>
     */
    public function loginButtons(): array
    {
        return $this->buttons($this->enabled(), 'social.redirect');
    }

    /**
     * Get the buttons that can confirm the user's identity.
     *
     * @return list<array{name: string, label: string, url: string}>
     */
    public function confirmationButtons(User $user): array
    {
        $linked = $user->socialAccounts()->pluck('provider')->all();

        return $this->buttons(array_values(array_intersect($this->enabled(), $linked)), 'social.confirm');
    }

    public function label(string $provider): string
    {
        return Str::headline($provider);
    }

    /**
     * Get the email address the provider has verified, or null.
     *
     * Each provider reports verification differently, so a new provider vouches
     * for nothing until it is added here.
     */
    public function verifiedEmail(string $provider, SocialUser $socialUser): ?string
    {
        $isVerified = match ($provider) {
            'google' => filter_var(data_get($socialUser, 'user.email_verified'), FILTER_VALIDATE_BOOLEAN),
            default => false,
        };

        $email = Str::lower(trim((string) $socialUser->getEmail()));

        return $isVerified && $email !== '' ? $email : null;
    }

    /**
     * Whether the provider hosts the mailbox, so its answer proves who owns it today.
     *
     * For any other address, Google only checked the owner when the Google account
     * was created. The address may belong to someone else by now.
     */
    public function hostsMailbox(string $provider, SocialUser $socialUser): bool
    {
        return match ($provider) {
            'google' => Str::endsWith(Str::lower((string) $socialUser->getEmail()), '@gmail.com')
                || filled(data_get($socialUser, 'user.hd')),
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    private function enabled(): array
    {
        return array_values(config()->array('identity.social_providers', []));
    }

    /**
     * @param  list<string>  $providers
     * @return list<array{name: string, label: string, url: string}>
     */
    private function buttons(array $providers, string $route): array
    {
        return array_map(fn (string $provider): array => [
            'name' => $provider,
            'label' => $this->label($provider),
            'url' => route($route, $provider, absolute: false),
        ], array_values(array_filter($providers, $this->isAvailable(...))));
    }
}
