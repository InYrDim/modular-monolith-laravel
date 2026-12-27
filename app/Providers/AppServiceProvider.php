<?php

namespace App\Providers;

use App\Support\ErrorPage;
use App\Support\ModuleScaffolder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ModuleScaffolder::class, fn (Application $app): ModuleScaffolder => new ModuleScaffolder(
            new Filesystem,
            $app->basePath(),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureLogViewerAccess();
        $this->configureLocalServer();

        Inertia::handleExceptionsUsing(new ErrorPage);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Lazy loading, unknown columns, and discarded attributes throw while
        // developing and testing, but never break a page in production.
        Model::shouldBeStrict(! app()->isProduction());

        // Text that users typed, such as a name, never becomes a link in a mail.
        Markdown::withSecuredEncoding();

        $this->configureUrlGeneration();

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Restrict Log Viewer to local development.
     *
     * The package only blocks unauthenticated access in production, which would
     * leave logs public on staging. The user is nullable so the gate also runs
     * for guests; extend the condition to grant access to specific users.
     */
    protected function configureLogViewerAccess(): void
    {
        Gate::define('viewLogViewer', fn (?Authenticatable $user = null): bool => app()->isLocal());
    }

    /**
     * Let `php artisan serve` pass the location of php.ini on to its server process.
     *
     * Flock sets that location in PHPRC. Without it the server knows no CA
     * certificates, so every outgoing HTTPS request fails with cURL error 60.
     */
    protected function configureLocalServer(): void
    {
        if ($this->app->runningConsoleCommand('serve')) {
            ServeCommand::$passthroughVariables[] = 'PHPRC';
        }
    }

    /**
     * Pin every generated absolute URL to the configured application origin.
     *
     * Without a forced root, Laravel builds absolute URLs — including password
     * reset and email verification links — from the request's Host header, so a
     * caller-supplied Host could place a valid token on a foreign origin.
     *
     * Wayfinder writes the forced root into the frontend routes, which would tie
     * a build to the APP_URL of the machine that made it. That command runs
     * without the pin, so the browser resolves its URLs against the page origin.
     */
    protected function configureUrlGeneration(): void
    {
        if ($this->app->runningConsoleCommand('wayfinder:generate')) {
            return;
        }

        URL::forceRootUrl((string) config('app.url'));

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
