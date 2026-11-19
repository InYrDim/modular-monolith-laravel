<?php

namespace Modules\Identity\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
use Modules\Identity\Console\Commands\MakeSuperadminCommand;
use Modules\Identity\Contracts\CurrentTenant;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Http\Middleware\RefuseStaleTenant;
use Modules\Identity\Http\Middleware\RequireOpenRegistration;
use Modules\Identity\Http\Middleware\RequireTenant;
use Modules\Identity\Http\Middleware\RequireTenantsShape;
use Modules\Identity\Http\Middleware\RequireVerifiedEmail;
use Modules\Identity\Http\Middleware\ResolveTenant;
use Modules\Identity\Http\Middleware\ShareIdentityProps;
use Modules\Identity\Listeners\MarkSessionWithoutPassword;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\EloquentUserDirectory;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\SocialProviders;
use Modules\Identity\Support\TenantContext;

class IdentityServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/identity.php', 'identity');

        $this->app->scoped(TenantContext::class);
        $this->app->bind(CurrentTenant::class, TenantContext::class);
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
        $this->configureAccess();
        $this->configureMiddleware();

        Event::listen(Login::class, MarkSessionWithoutPassword::class);

        $this->commands([MakeSuperadminCommand::class]);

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
     * Turn the permissions in config/access.php into gates.
     *
     * There is no Gate::before for superadmins. They have every permission in the
     * file, and other gates and policies still decide for themselves.
     */
    private function configureAccess(): void
    {
        foreach (app(AccessRules::class)->permissions() as $permission) {
            Gate::define($permission, fn (User $user): bool => app(Access::class)->allows($user, $permission));
        }

        Gate::define('superadmin', fn (User $user): bool => $user->isSuperadmin());
    }

    /**
     * Find the current tenant on every request, and protect routes with "tenant".
     */
    private function configureMiddleware(): void
    {
        Route::aliasMiddleware('registration', RequireOpenRegistration::class);
        Route::aliasMiddleware('login-methods', RequireVerifiedEmail::class);
        Route::middlewareGroup('tenant', [RefuseStaleTenant::class, RequireTenant::class]);

        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if (! $kernel instanceof Kernel) {
                return;
            }

            $kernel->appendMiddlewareToGroup('web', ResolveTenant::class);
            $kernel->appendMiddlewareToGroup('web', ShareIdentityProps::class);

            // A page that does not exist must not ask for a login first.
            $kernel->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, RequireTenantsShape::class);

            // The tenant decides which records exist, so it comes before a record is loaded from the URL.
            foreach ([ResolveTenant::class, RefuseStaleTenant::class, RequireTenant::class] as $middleware) {
                $kernel->addToMiddlewarePriorityBefore(SubstituteBindings::class, $middleware);
            }
        });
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

        RateLimiter::for('invitations', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier());
        });

        RateLimiter::for('invitation-links', function (Request $request) {
            return Limit::perMinute(10)->by($request->route()?->getName().'|'.$request->ip());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
