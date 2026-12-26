<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Modules\Identity\Actions\Fortify\ChallengeSocialLogin;
use Modules\Identity\Actions\ResolveSocialUser;
use Modules\Identity\Exceptions\SocialLoginRefused;
use Modules\Identity\Models\User;
use Modules\Identity\Support\SocialProviders;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SocialLoginController
{
    /**
     * Holds the id of the user who asked to confirm their identity.
     */
    private const CONFIRMING = 'social.confirming';

    public function __construct(private readonly SocialProviders $providers) {}

    /**
     * Send a guest to the provider to log in.
     */
    public function redirect(string $provider): Response
    {
        abort_unless($this->providers->isAvailable($provider), 404);

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Send a logged in user to the provider to confirm their identity.
     */
    public function confirm(Request $request, string $provider): Response
    {
        abort_unless($this->providers->isAvailable($provider), 404);

        $request->session()->put(self::CONFIRMING, $request->user()->getKey());

        $driver = Socialite::driver($provider);

        if ($driver instanceof AbstractProvider) {
            $driver->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    /**
     * Handle the return from the provider, for a login or a confirmation.
     */
    public function callback(Request $request, string $provider, ResolveSocialUser $resolveUser): Response
    {
        abort_unless($this->providers->isAvailable($provider), 404);

        $confirmingId = $request->session()->pull(self::CONFIRMING);
        $user = $request->user();

        if ($user !== null && $confirmingId !== $user->getKey()) {
            return redirect()->intended(config()->string('fortify.home'));
        }

        $failureRoute = $user === null ? 'login' : 'password.confirm';
        $tryAgain = __('Could not continue with :provider. Please try again.', [
            'provider' => $this->providers->label($provider),
        ]);
        $socialUser = $this->socialUser($request, $provider);

        if ($socialUser === null) {
            return $this->failed($failureRoute, $tryAgain);
        }

        if ($user !== null) {
            return $this->confirmIdentity($request, $user, $provider, $socialUser);
        }

        try {
            return $this->logIn($request, $resolveUser->handle($provider, $socialUser));
        } catch (SocialLoginRefused $refusal) {
            return $this->failed($failureRoute, $refusal->getMessage());
        } catch (UniqueConstraintViolationException) {
            return $this->failed($failureRoute, $tryAgain);
        }
    }

    /**
     * Get the user from the provider, or null when they cancelled or the callback is invalid.
     */
    private function socialUser(Request $request, string $provider): ?SocialUser
    {
        if ($request->has('error')) {
            return null;
        }

        try {
            return Socialite::driver($provider)->user();
        } catch (InvalidStateException) {
            return null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Log the user in, unless they must pass the two-factor challenge first.
     */
    private function logIn(Request $request, User $user): Response
    {
        if ($user->wasRecentlyCreated) {
            event(new Registered($user));
        }

        $challenge = app(ChallengeSocialLogin::class)->challenge($request, $user);

        if ($challenge !== null) {
            return $challenge;
        }

        app(StatefulGuard::class)->login($user);

        $request->session()->regenerate();

        return app(LoginResponse::class)->toResponse($request);
    }

    /**
     * Treat the linked provider account as a password confirmation.
     */
    private function confirmIdentity(Request $request, User $user, string $provider, SocialUser $socialUser): Response
    {
        $isLinked = $user->socialAccounts()
            ->where('provider', $provider)
            ->where('provider_id', (string) $socialUser->getId())
            ->exists();

        if (! $isLinked) {
            return $this->failed('password.confirm', __('That :provider account is not connected to your account.', [
                'provider' => $this->providers->label($provider),
            ]));
        }

        $request->session()->put('auth.password_confirmed_at', now()->unix());

        return app(PasswordConfirmedResponse::class)->toResponse($request);
    }

    private function failed(string $route, string $message): RedirectResponse
    {
        return to_route($route)->with('socialError', $message);
    }
}
