<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Modules\Identity\Providers\IdentityServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Enable passkeys, which are off by default, and register their routes.
     */
    protected function enablePasskeys(): void
    {
        config(['fortify.features' => [
            ...config('fortify.features'),
            Features::passkeys(['confirmPassword' => true]),
        ]]);

        $this->app->register(FortifyServiceProvider::class, force: true);
        $this->app->register(IdentityServiceProvider::class, force: true);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }
}
