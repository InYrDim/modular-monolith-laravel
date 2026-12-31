<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;

beforeEach(function () {
    $this->useTenantsShape();
});

test('a superadmin creates a tenant and its first admin is invited', function () {
    Notification::fake();

    $this->actingAs(User::factory()->superadmin()->withoutRole()->create())
        ->post(route('tenants.store'), ['name' => 'Acme', 'email' => 'Boss@Example.com'])
        ->assertRedirect(route('tenants.index'))
        ->assertSessionHasNoErrors();

    $invitation = Invitation::query()->sole();

    expect($invitation->tenant?->name)->toBe('Acme')
        ->and($invitation->email)->toBe('boss@example.com')
        ->and($invitation->role)->toBe('admin');
    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);

    $this->get(route('tenants.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('identity/tenants/index')
            ->has('tenants.data', 1)
            ->where('tenants.data.0.name', 'Acme')
            ->where('tenants.data.0.hasAdmin', false)
            ->where('tenants.data.0.invitedAdmin', 'boss@example.com')
            ->where('tenants.data.0.members', 0));
});

test('a tenant needs a name and the email of its admin', function (array $input, string $field) {
    $this->actingAs(User::factory()->superadmin()->withoutRole()->create())
        ->post(route('tenants.store'), $input)
        ->assertSessionHasErrors($field);

    expect(Tenant::query()->exists())->toBeFalse();
})->with([
    'no name' => [['email' => 'boss@example.com'], 'name'],
    'no email' => [['name' => 'Acme'], 'email'],
    'invalid email' => [['name' => 'Acme', 'email' => 'boss'], 'email'],
]);

test('there is no tenant when the invitation cannot be sent', function () {
    config(['mail.default' => 'does-not-exist']);

    $this->actingAs(User::factory()->superadmin()->withoutRole()->create())
        ->post(route('tenants.store'), ['name' => 'Acme', 'email' => 'boss@example.com'])
        ->assertServerError();

    expect(Tenant::query()->exists())->toBeFalse()
        ->and(Invitation::query()->exists())->toBeFalse();
});

test('a tenant stops waiting once its admin has accepted', function () {
    $tenant = Tenant::factory()->create(['name' => 'Acme']);
    Invitation::factory()->for($tenant)->expired()->create(['role' => 'admin']);
    $this->actingAs(User::factory()->superadmin()->withoutRole()->create());

    $this->get(route('tenants.show', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->component('identity/tenants/show')
            ->where('tenant.hasAdmin', false)
            ->where('tenant.invitedAdmin', null));

    User::factory()->withRole('admin')->memberOf($tenant)->create();

    $this->get(route('tenants.show', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.hasAdmin', true)
            ->where('tenant.members', 1));
});

test('a superadmin renames a tenant', function () {
    $tenant = Tenant::factory()->create();

    $this->actingAs(User::factory()->superadmin()->withoutRole()->create())
        ->patch(route('tenants.update', $tenant), ['name' => 'New name'])
        ->assertRedirect(route('tenants.show', $tenant));

    expect($tenant->refresh()->name)->toBe('New name')
        ->and($tenant->isSuspended())->toBeFalse();

    $this->patch(route('tenants.update', $tenant), ['name' => ''])->assertSessionHasErrors('name');
    expect($tenant->refresh()->name)->toBe('New name');
});

test('members of a suspended tenant are told so and see nothing else of it', function () {
    $tenant = Tenant::factory()->create(['name' => 'Acme']);
    $member = User::factory()->memberOf($tenant)->create();
    $superadmin = User::factory()->superadmin()->withoutRole()->create();
    $this->actingAs($member)->get(route('dashboard'))->assertOk();

    $this->actingAs($superadmin)->patch(route('tenants.update', $tenant), ['suspended' => true]);

    $this->actingAs($member)->get(route('dashboard'))->assertRedirect(route('access.none'));
    $this->get(route('access.none'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/no-access')
            ->where('suspendedTenant', 'Acme')
            ->where('tenancy.current', null)
            ->where('auth.can', []));
    $this->post(route('tenants.enter', $tenant))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk();

    $this->actingAs($superadmin)->patch(route('tenants.update', $tenant), ['suspended' => false]);

    $this->actingAs($member)->get(route('dashboard'))->assertOk();
});

test('only superadmins manage tenants', function (string $method, string $route) {
    $tenant = Tenant::factory()->create(['name' => 'Acme']);
    $parameters = in_array($route, ['tenants.show', 'tenants.update'], true) ? [$tenant] : [];

    $this->{$method}(route($route, $parameters))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->withRole('admin')->memberOf($tenant)->create())
        ->{$method}(route($route, $parameters), ['name' => 'Changed', 'email' => 'x@example.com', 'suspended' => true])
        ->assertForbidden();

    expect(Tenant::query()->sole()->only('name', 'suspended_at'))->toBe(['name' => 'Acme', 'suspended_at' => null]);
})->with([
    ['get', 'tenants.index'],
    ['post', 'tenants.store'],
    ['get', 'tenants.show'],
    ['patch', 'tenants.update'],
    ['post', 'tenants.leave'],
]);

test('superadmins manage each other on the page with the tenants', function () {
    Notification::fake();
    $superadmin = User::factory()->superadmin()->withoutRole()->create();
    $invitation = Invitation::factory()->forSuperadmin()->create(['email' => 'next@example.com']);
    $this->actingAs($superadmin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->from(route('tenants.index'))
        ->get(route('tenants.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('superadmins.users.0.id', $superadmin->id)
            ->where('superadmins.invitations.0.canManage', true));

    // From outside the tenants, where "tenant" would send them away.
    $this->from(route('tenants.index'))
        ->post(route('invitations.resend', $invitation))
        ->assertRedirect(route('tenants.index'));
    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);

    $this->delete(route('invitations.destroy', $invitation));
    expect(Invitation::query()->exists())->toBeFalse();
});
