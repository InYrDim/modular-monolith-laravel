<?php

namespace Modules\Identity\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Modules\Identity\Actions\Fortify\CreateNewUser;
use Modules\Identity\Actions\Fortify\ResetUserPassword;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Listeners\MarkSessionWithoutPassword;
use Modules\Identity\Queries\EloquentUserDirectory;
use Modules\Identity\Support\SocialProviders;

class IdentityServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/identity.php', 'identity');
        $this->app->bind(UserDirectory::class, EloquentUserDirectory::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();

        Event::listen(Login::class, MarkSessionWithoutPassword::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/../../routes/web.php');
        }
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'passkeyRoutes' => $this->passkeyRoutes('passkey.login-options', 'passkey.login'),
            'socialProviders' => app(SocialProviders::class)->loginButtons(),
            'socialError' => $request->session()->get('socialError'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'socialProviders' => app(SocialProviders::class)->loginButtons(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn (Request $request) => Inertia::render('auth/confirm-password', [
            'hasPassword' => $request->user()->hasPassword(),
            'passkeyRoutes' => $this->passkeyRoutes('passkey.confirm-options', 'passkey.confirm'),
            'socialProviders' => app(SocialProviders::class)->confirmationButtons($request->user()),
            'socialError' => $request->session()->get('socialError'),
        ]));
    }

    /**
     * Get the passkey verification URLs, or null when passkeys are disabled.
     *
     * The URLs are sent as props because Wayfinder does not generate the
     * passkey routes while the feature is disabled.
     *
     * @return array{options: string, submit: string}|null
     */
    private function passkeyRoutes(string $optionsRoute, string $submitRoute): ?array
    {
        if (! Features::canManagePasskeys()) {
            return null;
        }

        return [
            'options' => route($optionsRoute, absolute: false),
            'submit' => route($submitRoute, absolute: false),
        ];
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // Runs on every Fortify route, and limits the forms that Fortify leaves open.
        RateLimiter::for('guest-forms', function (Request $request) {
            $route = $request->route()?->getName();

            return in_array($route, ['register.store', 'password.email', 'password.update'], true)
                ? Limit::perMinute(10)->by($route.'|'.$request->ip())
                : Limit::none();
        });

        RateLimiter::for('social', function (Request $request) {
            return Limit::perMinute(10)->by($request->route()?->getName().'|'.$request->ip());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
