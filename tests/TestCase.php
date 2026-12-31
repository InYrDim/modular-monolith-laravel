<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Providers\IdentityServiceProvider;
use Modules\Identity\Support\TenantContext;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Use fixed roles, so a test does not depend on the roles of the product.
     */
    protected function defineRoles(): void
    {
        config([
            'access.default_role' => 'member',
            'access.roles' => [
                'member' => [],
                'viewer' => ['users.view'],
                'manager' => ['users.manage'],
                'admin' => ['users.view', 'users.manage'],
            ],
        ]);
    }

    /**
     * Test a product for one organization, whatever config/access.php says.
     */
    protected function useSingleShape(): void
    {
        config(['access.tenants' => false]);

        if (Tenant::query()->doesntExist()) {
            Tenant::factory()->create();
        }

        app(TenantContext::class)->forget();
    }

    /**
     * Test a product with tenants, whatever config/access.php says. It starts without any.
     */
    protected function useTenantsShape(): void
    {
        config(['access.tenants' => true]);
        $this->defineRoles();

        Tenant::query()->delete();
        app(TenantContext::class)->forget();
    }

    /**
     * Work in a tenant without a request, or outside every tenant.
     */
    protected function workIn(?Tenant $tenant): void
    {
        app(TenantContext::class)->switchTo($tenant?->id);
    }

    /**
     * Turn on Google login, which stays hidden until its credentials are set.
     */
    protected function configureGoogleLogin(): void
    {
        config([
            'identity.social_providers' => ['google'],
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
        ]);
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
