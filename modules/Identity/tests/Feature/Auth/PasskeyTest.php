<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Models\User;

test('passkey endpoints are not available by default', function (string $method, string $uri) {
    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->json($method, $uri)
        ->assertNotFound();
})->with([
    'login options' => ['GET', '/passkeys/login/options'],
    'login' => ['POST', '/passkeys/login'],
    'confirmation' => ['POST', '/passkeys/confirm'],
    'registration' => ['POST', '/user/passkeys'],
    'well-known' => ['GET', '/.well-known/passkey-endpoints'],
]);

test('login screen does not offer passkeys by default', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('passkeyRoutes', null),
        );
});

test('confirm password screen does not offer passkeys by default', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password')
            ->where('passkeyRoutes', null),
        );
});

test('security page does not offer passkeys by default', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->where('canManagePasskeys', false)
            ->where('passkeys', []),
        );
});

test('login screen offers passkeys when enabled', function () {
    $this->enablePasskeys();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('passkeyRoutes.options', '/passkeys/login/options')
            ->where('passkeyRoutes.submit', '/passkeys/login'),
        );

    $this->getJson('/passkeys/login/options')->assertOk();
});

test('confirm password screen offers passkeys when enabled', function () {
    $this->enablePasskeys();

    $this->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password')
            ->where('passkeyRoutes.options', '/passkeys/confirm/options')
            ->where('passkeyRoutes.submit', '/passkeys/confirm'),
        );
});

test('security page lists passkeys with their delete url when enabled', function () {
    $this->enablePasskeys();

    $user = User::factory()->create();
    $passkey = $user->passkeys()->forceCreate([
        'name' => 'Laptop',
        'credential_id' => 'credential-id',
        'credential' => [],
    ]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->where('canManagePasskeys', true)
            ->has('passkeys', 1)
            ->where('passkeys.0.name', 'Laptop')
            ->where('passkeys.0.destroy_url', "/user/passkeys/{$passkey->id}"),
        );
});
