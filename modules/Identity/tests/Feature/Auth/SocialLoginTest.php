<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\Identity\Models\SocialAccount;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->configureGoogleLogin();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function fakeGoogleUser(array $attributes = []): void
{
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-123',
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'email_verified' => true,
        ...$attributes,
    ]));
}

test('login and register screens offer google when it is configured', function (string $route, string $component) {
    $this->useSingleShape();

    $this->get(route($route))
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->has('socialProviders', 1)
            ->where('socialProviders.0.name', 'google')
            ->where('socialProviders.0.label', 'Google')
            ->where('socialProviders.0.url', '/auth/google/redirect'),
        );
})->with([
    'login' => ['login', 'auth/login'],
    'register' => ['register', 'auth/register'],
]);

test('google is hidden and unreachable when it is not available', function (array $config) {
    config($config);

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('socialProviders', []));

    $this->get('/auth/google/redirect')->assertNotFound();
    $this->get('/auth/google/callback')->assertNotFound();
})->with([
    'without a client id' => [['services.google.client_id' => null]],
    'without a client secret' => [['services.google.client_secret' => '']],
    'switched off' => [['identity.social_providers' => []]],
]);

test('google is enabled by default', function () {
    $defaults = require base_path('modules/Identity/config/identity.php');

    expect($defaults['social_providers'])->toBe(['google']);
});

test('unknown providers return 404', function () {
    $this->get('/auth/unknown/redirect')->assertNotFound();
    $this->get('/auth/unknown/callback')->assertNotFound();
});

test('login redirects to google with the callback on the application url', function () {
    config(['app.url' => 'https://product.test']);

    $location = (string) $this->get(route('social.redirect', 'google'))->headers->get('Location');

    expect($location)
        ->toStartWith('https://accounts.google.com/')
        ->toContain('redirect_uri='.urlencode('https://product.test/auth/google/callback'))
        ->toContain('state=');
});

test('a linked google account logs its user in', function () {
    $user = User::factory()->create(['email' => 'old-address@example.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    fakeGoogleUser();

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1)
        ->and($user->refresh()->email)->toBe('old-address@example.com');
});

test('login returns the user to the page they wanted', function () {
    $user = User::factory()->create();
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    fakeGoogleUser();

    $this->get(route('profile.edit'))->assertRedirect(route('login'));

    $this->get(route('social.callback', 'google'))->assertRedirect(route('profile.edit'));
});

test('a new google account registers a verified user without a password', function () {
    $this->useSingleShape();
    fakeGoogleUser(['email' => 'Ada@Example.com', 'hd' => 'example.com']);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    $user = User::sole();

    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Ada Lovelace')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasPassword())->toBeFalse()
        ->and($user->socialAccounts()->sole()->only('provider', 'provider_id'))
        ->toBe(['provider' => 'google', 'provider_id' => 'google-123']);
});

test('a new google account needs no verification email when google hosts its mailbox', function (array $attributes) {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->useSingleShape();
    Notification::fake();
    fakeGoogleUser($attributes);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    expect(User::sole()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
    $this->get(route('dashboard'))->assertOk();
})->with([
    'gmail' => [['email' => 'ada@gmail.com']],
    'google workspace' => [['email' => 'ada@example.com', 'hd' => 'example.com']],
]);

test('a new google account has to verify its email when google does not host its mailbox', function (array $attributes) {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->skipUnlessFortifyHas(Features::emailVerification());
    $this->useSingleShape();
    $this->defineRoles();
    Notification::fake();
    fakeGoogleUser($attributes);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    $user = User::sole();

    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->hasPassword())->toBeFalse()
        ->and($user->socialAccounts()->sole()->provider_id)->toBe('google-123')
        ->and($user->memberships()->sole()->role)->toBe('member');
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
})->with([
    'another mail service' => [['email' => 'ada@example.com']],
    'empty workspace domain' => [['email' => 'ada@example.com', 'hd' => '']],
    'gmail lookalike' => [['email' => 'ada@notgmail.com']],
]);

test('logging in with google again does not verify the email', function () {
    $user = User::factory()->unverified()->withoutPassword()->create(['email' => 'ada@example.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    Notification::fake();
    fakeGoogleUser();

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
    Notification::assertNothingSent();
});

test('a google account without a name uses the start of the email', function () {
    $this->useSingleShape();
    fakeGoogleUser(['name' => null]);

    $this->get(route('social.callback', 'google'));

    expect(User::sole()->name)->toBe('ada');
});

test('a verified local account is linked when google hosts its mailbox', function (array $attributes) {
    $user = User::factory()->create(['email' => $attributes['email']]);
    fakeGoogleUser($attributes);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    expect($user->socialAccounts()->sole()->provider_id)->toBe('google-123')
        ->and($user->refresh()->hasPassword())->toBeTrue();
})->with([
    'gmail' => [['email' => 'ada@gmail.com']],
    'google workspace' => [['email' => 'ada@example.com', 'hd' => 'example.com']],
]);

test('a verified local account is not opened when google does not host its mailbox', function (array $attributes) {
    User::factory()->create(['email' => $attributes['email']]);
    fakeGoogleUser($attributes);

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'An account with this email already exists. Log in with your password.');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
})->with([
    'another mail service' => [['email' => 'ada@example.com']],
    'empty workspace domain' => [['email' => 'ada@example.com', 'hd' => '']],
    'gmail lookalike' => [['email' => 'ada@notgmail.com']],
]);

test('an unverified local account with the same email is not opened or linked', function () {
    User::factory()->unverified()->create(['email' => 'ada@example.com']);
    fakeGoogleUser();

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'An account with this email already exists. Log in with your password and verify your email, then try again.');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
});

test('a local account linked to another google account is not opened', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-999']);
    fakeGoogleUser();

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'This account is already connected to a different Google account.');

    $this->assertGuest();
    expect($user->socialAccounts()->sole()->provider_id)->toBe('google-999');
});

test('a google account without a verified email is refused', function (array $attributes) {
    User::factory()->create(['email' => 'ada@example.com']);
    fakeGoogleUser($attributes);

    $this->get(route('social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'Google has not verified your email address.');

    $this->assertGuest();
    expect(User::count())->toBe(1)
        ->and(SocialAccount::count())->toBe(0);
})->with([
    'unverified' => [['email_verified' => false]],
    'verification unknown' => [['email_verified' => null]],
    'no email' => [['email' => null]],
]);

describe('closed registration', function () {
    beforeEach(function () {
        config(['fortify.features' => array_values(array_diff(
            config('fortify.features'),
            [Features::registration()],
        ))]);
        fakeGoogleUser();
    });

    test('new google accounts are refused', function () {
        $this->get(route('social.callback', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('socialError', 'There is no account for this email address.');

        $this->assertGuest();
        expect(User::count())->toBe(0);
    });

    test('existing users can still log in', function () {
        $user = User::factory()->create(['email' => 'ada@gmail.com']);
        fakeGoogleUser(['email' => 'ada@gmail.com']);

        $this->get(route('social.callback', 'google'));

        $this->assertAuthenticatedAs($user);
    });
});

test('two factor authentication is still required', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->withTwoFactor()->create();
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
    fakeGoogleUser();

    $this->get(route('social.callback', 'google'))->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);
    $this->assertAuthenticatedAs($user);
});

test('the session id changes on login', function () {
    $this->useSingleShape();
    fakeGoogleUser();
    $this->get(route('login'));
    $before = session()->getId();

    $this->get(route('social.callback', 'google'));

    $this->assertAuthenticated();
    expect(session()->getId())->not->toBe($before);
});

test('a cancelled or forged callback returns to the login screen', function (string $query) {
    $this->get('/auth/google/callback?'.$query)
        ->assertRedirect(route('login'))
        ->assertSessionHas('socialError', 'Could not continue with Google. Please try again.');

    $this->assertGuest();
})->with([
    'cancelled' => 'error=access_denied',
    'forged state' => 'code=stolen&state=forged',
    'empty' => '',
]);

test('the login screen shows why google login failed', function () {
    $this->withSession(['socialError' => 'Reason'])
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('socialError', 'Reason'));
});

test('google endpoints are rate limited', function () {
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->get(route('social.redirect', 'google'))->assertRedirect();
    }

    $this->get(route('social.redirect', 'google'))->assertTooManyRequests();
});

test('resetting the password locks out a google account that was linked before', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->withoutPassword()->unverified()->create(['email' => 'victim@example.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);

    $this->post(route('password.update'), [
        'token' => Password::createToken($user->fresh()),
        'email' => 'victim@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    fakeGoogleUser(['id' => 'google-123', 'email' => 'attacker@example.com']);
    $this->get(route('social.callback', 'google'));

    expect(auth()->id())->not->toBe($user->id)
        ->and($user->socialAccounts()->exists())->toBeFalse();
});

test('a user who reset their password is linked again at the next google login', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->withoutPassword()->create(['email' => 'ada@gmail.com']);
    SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);

    $this->post(route('password.update'), [
        'token' => Password::createToken($user),
        'email' => 'ada@gmail.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    fakeGoogleUser(['email' => 'ada@gmail.com']);
    $this->get(route('social.callback', 'google'));

    $this->assertAuthenticatedAs($user);
});

test('deleting a user removes the link', function () {
    $account = SocialAccount::factory()->create();

    $account->user->delete();

    $this->assertModelMissing($account);
});
