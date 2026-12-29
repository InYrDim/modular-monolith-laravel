<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;

test('addresses of tenants do not exist in a product for one organization', function (string $method, string $route) {
    $this->useSingleShape();
    $parameters = str_contains($route, 'enter') || in_array($route, ['tenants.show', 'tenants.update'], true)
        ? [Tenant::query()->sole()]
        : [];

    $this->{$method}(route($route, $parameters))->assertNotFound();

    $this->actingAs(User::factory()->superadmin()->create())
        ->{$method}(route($route, $parameters))
        ->assertNotFound();
})->with([
    ['get', 'tenants.index'],
    ['post', 'tenants.store'],
    ['get', 'tenants.show'],
    ['patch', 'tenants.update'],
    ['get', 'tenants.choose'],
    ['post', 'tenants.enter'],
    ['post', 'tenants.leave'],
]);

test('pages of a product for one organization know nothing about tenants', function () {
    $this->useSingleShape();
    $user = User::factory()->superadmin()->create();
    $invitation = Invitation::factory()->withToken('the-token')->create();

    $this->get(route('invitations.show', 'the-token'))
        ->assertInertia(fn (Assert $page) => $page->where('email', $invitation->email)->where('tenant', null));

    $this->actingAs($user)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('tenancy', null)->has('superadmins.users', 1));
});

test('registration is closed in a product with tenants', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->useTenantsShape();

    $this->get(route('register'))->assertNotFound();
    $this->post(route('register.store'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::query()->exists())->toBeFalse();
});

test('pages know whether people can register', function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $this->useSingleShape();
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', true));
    $this->get(route('register'))->assertOk();

    $this->useTenantsShape();
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
});

test('google creates no account without an invitation in a product with tenants', function () {
    $this->configureGoogleLogin();
    $this->useTenantsShape();
    Socialite::fake('google', GoogleUser::fake(['email' => 'ada@gmail.com', 'email_verified' => true]));

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'There is no account for this email address.');

    expect(User::query()->exists())->toBeFalse();
});

test('an invitation names the tenant in a product with tenants', function () {
    Notification::fake();
    $this->useTenantsShape();
    $tenant = Tenant::factory()->create(['name' => 'Acme']);
    $admin = User::factory()->withRole('admin')->memberOf($tenant)->create(['name' => 'Ada']);

    $this->actingAs($admin)
        ->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'member'])
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(InvitationNotification::class, function (InvitationNotification $mail) {
        $text = implode(' ', $mail->toMail(new stdClass)->introLines);

        return str_contains($text, 'Ada invites you to Acme on '.config('app.name').' as member.');
    });
});

test('someone who accepts an invitation starts in that tenant', function () {
    $this->useTenantsShape();
    [$old, $new] = Tenant::factory()->count(2)->create();
    $user = User::factory()->memberOf($old)->create();
    Invitation::factory()->for($new)->withToken('the-token')->create(['email' => $user->email, 'role' => 'viewer']);

    $this->actingAs($user)
        ->get(route('invitations.show', 'the-token'))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'accept')->where('tenant', $new->name));

    $this->post(route('invitations.accept', 'the-token'))->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenancy.current.id', $new->id)
            ->where('auth.can', ['users.view']));

    expect(Membership::query()->where('user_id', $user->id)->pluck('role', 'tenant_id')->all())
        ->toEqual([$old->id => 'member', $new->id => 'viewer']);
});

test('a member who becomes a superadmin starts outside the tenants', function () {
    $this->useTenantsShape();
    $user = User::factory()->memberOf(...Tenant::factory()->count(2)->create())->create();
    Invitation::factory()->forSuperadmin()->withToken('the-token')->create(['email' => $user->email]);

    $this->actingAs($user)->post(route('tenants.enter', $user->tenants()->firstOrFail()));
    $this->get(route('dashboard'))->assertOk();

    $this->post(route('invitations.accept', 'the-token'))->assertRedirect(route('dashboard'));

    // Otherwise they would have every permission in the tenant without a record of it.
    $this->get(route('dashboard'))->assertRedirect(route('tenants.index'));
});
