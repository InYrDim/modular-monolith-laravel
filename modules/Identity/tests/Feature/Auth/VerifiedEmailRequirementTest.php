<?php

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;
use Modules\Identity\Models\User;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::emailVerification());
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
});

test('an unverified user cannot turn on two factor authentication', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))
        ->assertRedirect(route('verification.notice'));

    expect($user->refresh()->two_factor_secret)->toBeNull();
});

test('an unverified user cannot finish turning on two factor authentication', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->unverified()->create(['two_factor_secret' => encrypt($secret)]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('verification.notice'));

    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('an unverified user cannot add a passkey', function (string $method, string $uri) {
    $this->enablePasskeys();

    $this->actingAs(User::factory()->unverified()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    'options' => ['GET', '/user/passkeys/options'],
    'registration' => ['POST', '/user/passkeys'],
]);

test('a verified user can turn on two factor authentication', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))
        ->assertSessionHasNoErrors();

    $secret = decrypt($user->refresh()->two_factor_secret);

    $this->post(route('two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('a verified user can start adding a passkey', function () {
    $this->enablePasskeys();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->getJson('/user/passkeys/options')
        ->assertOk();
});

test('an unverified user can still turn off two factor authentication', function () {
    $user = User::factory()->unverified()->withTwoFactor()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertSessionHasNoErrors();

    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('resetting the password keeps two factor authentication', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('password.update'), [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'new-password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});
