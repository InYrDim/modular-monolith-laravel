<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Actions\AddMember;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TenantContext;

test('a user without a role is told that they have no access', function () {
    $user = User::factory()->withoutRole()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('access.none'));

    $this->get(route('access.none'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/no-access'));

    $this->get(route('profile.edit'))->assertOk();
});

test('a user without a role gets a 403 when they ask for json', function () {
    $this->actingAs(User::factory()->withoutRole()->create())
        ->getJson(route('dashboard'))
        ->assertForbidden();
});

test('a user with a role is sent from the no access page to the dashboard', function (User $user) {
    $this->actingAs($user)->get(route('access.none'))->assertRedirect(route('dashboard'));
})->with([
    'member' => fn () => User::factory()->create(),
    'superadmin without a role' => fn () => User::factory()->superadmin()->withoutRole()->create(),
]);

test('guests cannot see the no access page', function () {
    $this->get(route('access.none'))->assertRedirect(route('login'));
});

test('a user without a role is stopped before a record is loaded', function () {
    Route::middleware(['web', 'auth', 'tenant'])->get('/_test/users/{user}', fn (User $user) => $user->name);

    $this->actingAs(User::factory()->withoutRole()->create())
        ->get('/_test/users/999')
        ->assertRedirect(route('access.none'));

    $this->actingAs(User::factory()->create())->get('/_test/users/999')->assertNotFound();
});

test('a removed role and a changed role count from the next request', function () {
    $this->defineRoles();
    $user = User::factory()->withRole('admin')->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.can', ['users.view', 'users.manage']));

    $user->memberships()->sole()->update(['role' => 'viewer']);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.can', ['users.view']));

    $user->memberships()->sole()->delete();

    $this->get(route('dashboard'))->assertRedirect(route('access.none'));
});

test('pages know what the user may do but not the superadmin column', function () {
    $this->useSingleShape();
    $this->actingAs(User::factory()->superadmin()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can', [...config('access.permissions'), 'superadmin'])
            ->missing('auth.user.is_superadmin'));
});

test('guests may do nothing', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('auth.can', []));
});

test('a user has one role in a tenant', function () {
    $this->useSingleShape();
    $user = User::factory()->create();

    app(AddMember::class)->handle($user);
})->throws(UniqueConstraintViolationException::class);

test('the product stops when it is unclear which tenant is meant', function (Closure $arrange) {
    $this->useSingleShape();
    $user = User::factory()->create();
    $arrange();

    $this->actingAs($user)->get(route('dashboard'))->assertServerError();

    expect(fn () => app(TenantContext::class)->id())->toThrow(LogicException::class);
})->with([
    'no tenant' => fn () => Tenant::query()->sole()->delete(),
    'two tenants' => fn () => Tenant::factory()->create(),
]);

test('users from before roles existed get the default role', function () {
    $this->useSingleShape();
    $migration = 'modules/Identity/database/migrations/2026_12_28_000002_create_memberships_table.php';
    $users = User::factory()->count(2)->create();

    Artisan::call('migrate:rollback', ['--path' => $migration]);
    expect(DB::getSchemaBuilder()->hasTable('memberships'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $migration]);

    expect(Membership::query()->pluck('role', 'user_id')->all())
        ->toBe($users->mapWithKeys(fn (User $user) => [$user->id => config('access.default_role')])->all());
});
