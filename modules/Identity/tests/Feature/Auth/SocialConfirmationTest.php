<?php

use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\Identity\Models\SocialAccount;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->configureGoogleLogin();
});

test('confirmation screen offers google to users with a linked account', function () {
    $user = User::factory()->withoutPassword()->create();
    SocialAccount::factory()->for($user)->create();

    $this->actingAs($user)
        ->get(route('password.confirm'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password')
            ->where('hasPassword', false)
            ->has('socialProviders', 1)
            ->where('socialProviders.0.url', '/auth/google/confirm'),
        );
});

test('confirmation screen does not offer google without a linked account', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasPassword', true)
            ->where('socialProviders', []),
        );
});

test('confirming asks google which account to use', function () {
    $location = (string) $this->actingAs(User::factory()->create())
        ->get(route('social.confirm', 'google'))
        ->headers->get('Location');

    expect($location)
        ->toStartWith('https://accounts.google.com/')
        ->toContain('prompt=select_account');
});

test('the linked google account confirms the user and returns to the requested page', function () {
    $user = User::factory()->withoutPassword()->create();
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    Socialite::fake('google', GoogleUser::fake(['id' => 'google-123']));

    $this->actingAs($user);
    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    $this->get(route('social.confirm', 'google'))->assertRedirect();

    $this->get(route('social.callback', 'google'))->assertRedirect(route('security.edit'));

    $this->get(route('security.edit'))->assertOk();
});

test('another google account does not confirm the user', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    SocialAccount::factory()->create(['provider_id' => 'google-999']);
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-999',
        'email' => 'ada@example.com',
        'email_verified' => true,
    ]));

    $this->actingAs($user);
    $this->get(route('social.confirm', 'google'));

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHas('socialError', 'That Google account is not connected to your account.')
        ->assertSessionMissing('auth.password_confirmed_at');

    $this->assertAuthenticatedAs($user);
});

test('a callback the logged in user did not ask for confirms nothing', function () {
    $user = User::factory()->create();
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    Socialite::fake('google', GoogleUser::fake(['id' => 'google-123']));

    $this->actingAs($user)
        ->get(route('social.callback', 'google'))
        ->assertRedirect(route('dashboard', absolute: false))
        ->assertSessionMissing('auth.password_confirmed_at');
});

test('a cancelled confirmation returns to the confirmation screen', function () {
    Socialite::fake('google');
    $this->actingAs(User::factory()->create());
    $this->get(route('social.confirm', 'google'));

    $this->get('/auth/google/callback?error=access_denied')
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHas('socialError')
        ->assertSessionMissing('auth.password_confirmed_at');
});

test('guests cannot start a confirmation', function () {
    $this->get(route('social.confirm', 'google'))->assertRedirect(route('login'));
});

test('confirmation is unreachable when google is switched off', function () {
    config(['identity.social_providers' => []]);

    $this->actingAs(User::factory()->create())
        ->get('/auth/google/confirm')
        ->assertNotFound();
});
