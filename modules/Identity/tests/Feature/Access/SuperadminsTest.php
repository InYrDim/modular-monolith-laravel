<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;

test('the command makes a user with a verified email a superadmin', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);

    $this->artisan('identity:superadmin', ['email' => 'Ada@Example.com'])
        ->expectsOutputToContain('ada@example.com is now a superadmin')
        ->assertSuccessful();

    expect($user->refresh()->isSuperadmin())->toBeTrue();
});

test('the command refuses an unverified email', function () {
    $user = User::factory()->unverified()->create(['email' => 'ada@example.com']);

    $this->artisan('identity:superadmin', ['email' => 'ada@example.com'])
        ->expectsOutputToContain('has not verified')
        ->assertFailed();

    expect($user->refresh()->isSuperadmin())->toBeFalse()
        ->and(Invitation::query()->exists())->toBeFalse();
});

test('the command refuses something that is not an email', function () {
    $this->artisan('identity:superadmin', ['email' => 'ada'])->assertFailed();

    expect(Invitation::query()->exists())->toBeFalse();
});

test('the command prints an invitation link for an unknown email', function () {
    Notification::fake();

    $this->artisan('identity:superadmin', ['email' => 'New@Example.com'])
        ->expectsOutputToContain(url('/invitations/'))
        ->assertSuccessful();

    $invitation = Invitation::query()->sole();

    expect($invitation->email)->toBe('new@example.com')
        ->and($invitation->isForSuperadmin())->toBeTrue();
    Notification::assertNothingSent();
});

test('a superadmin sees the other superadmins on the users page', function () {
    $this->useSingleShape();
    $superadmin = User::factory()->superadmin()->create();
    Invitation::factory()->forSuperadmin()->create(['email' => 'next@example.com']);

    $this->actingAs($superadmin)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('superadmins.users', 1)
            ->where('superadmins.users.0.id', $superadmin->id)
            ->has('superadmins.invitations', 1)
            ->where('superadmins.invitations.0.email', 'next@example.com')
            ->where('invitations', []));
});

test('a superadmin can invite another one after confirming their password', function () {
    Notification::fake();
    $this->actingAs(User::factory()->superadmin()->create())->from(route('users.index'));

    $this->post(route('superadmins.store'), ['email' => 'next@example.com'])
        ->assertRedirect(route('password.confirm'));
    expect(Invitation::query()->exists())->toBeFalse();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('superadmins.store'), ['email' => 'Next@Example.com'])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    $invitation = Invitation::query()->sole();

    expect($invitation->email)->toBe('next@example.com')
        ->and($invitation->isForSuperadmin())->toBeTrue();
    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);
});

test('sending a superadmin invitation again needs a confirmed password', function () {
    Notification::fake();
    $invitation = Invitation::factory()->forSuperadmin()->create();
    $this->actingAs(User::factory()->superadmin()->create())->from(route('users.index'));

    $this->post(route('invitations.resend', $invitation))->assertRedirect(route('password.confirm'));
    Notification::assertNothingSent();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('invitations.resend', $invitation))
        ->assertRedirect(route('users.index'));
    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);
});

test('someone who is already a superadmin cannot be invited again', function () {
    User::factory()->superadmin()->create(['email' => 'ada@example.com']);

    $this->actingAs(User::factory()->superadmin()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('superadmins.store'), ['email' => 'ada@example.com'])
        ->assertSessionHasErrors('email');
});

test('a superadmin can remove another one after confirming their password', function () {
    $other = User::factory()->superadmin()->create();
    $this->actingAs(User::factory()->superadmin()->create())->from(route('users.index'));

    $this->delete(route('superadmins.destroy', $other))->assertRedirect(route('password.confirm'));
    expect($other->refresh()->isSuperadmin())->toBeTrue();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('superadmins.destroy', $other))
        ->assertRedirect(route('users.index'));

    expect($other->refresh()->isSuperadmin())->toBeFalse();
});

test('only a superadmin can make or remove superadmins', function () {
    $this->defineRoles();
    $superadmin = User::factory()->superadmin()->create();
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    $this->post(route('superadmins.store'), ['email' => 'next@example.com'])->assertForbidden();
    $this->post(route('superadmins.store'), ['email' => $admin->email])->assertForbidden();
    $this->delete(route('superadmins.destroy', $superadmin))->assertForbidden();

    expect(Invitation::query()->exists())->toBeFalse()
        ->and($superadmin->refresh()->isSuperadmin())->toBeTrue();
});

test('the last superadmin cannot be removed', function () {
    $superadmin = User::factory()->superadmin()->create();

    $this->actingAs($superadmin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('users.index'))
        ->delete(route('superadmins.destroy', $superadmin))
        ->assertRedirect(route('users.index'))
        ->assertSessionHasErrors('superadmin');

    expect($superadmin->refresh()->isSuperadmin())->toBeTrue();
});

test('the last superadmin cannot delete their account', function () {
    $superadmin = User::factory()->superadmin()->create();
    $this->actingAs($superadmin)->from(route('profile.edit'));

    $this->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('account');

    expect($superadmin->fresh())->not->toBeNull();

    User::factory()->superadmin()->create();

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

    expect($superadmin->fresh())->toBeNull();
});

test('nobody becomes a superadmin by registering or editing their profile', function () {
    $this->useSingleShape();
    $this->skipUnlessFortifyHas(Features::registration());

    $this->post(route('register.store'), [
        'name' => 'First User',
        'email' => 'first@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_superadmin' => true,
        'role' => 'admin',
    ]);

    $user = User::query()->sole();

    $this->patch(route('profile.update'), [
        'name' => 'First User',
        'email' => 'first@example.com',
        'is_superadmin' => true,
    ]);

    expect($user->refresh()->isSuperadmin())->toBeFalse()
        ->and($user->memberships()->sole()->role)->toBe(config('access.default_role'));
});
