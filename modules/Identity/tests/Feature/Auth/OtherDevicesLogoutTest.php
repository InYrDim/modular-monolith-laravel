<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\Identity\Models\SocialAccount;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\call;

/**
 * Send a request from one device, which keeps its own cookies like a browser.
 *
 * The application instance is shared by all requests of a test, so the state
 * that would leak from the previous device is cleared first.
 *
 * @param  array<string, string|null>  $cookies
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function requestFromDevice(array &$cookies, string $method, string $uri, array $data = []): TestResponse
{
    Auth::forgetGuards();
    Session::flush();
    Cookie::flushQueuedCookies();

    $response = call($method, $uri, $data, $cookies);

    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }

    return $response;
}

/**
 * Log in on a new device and return its cookies.
 *
 * @return array<string, string|null>
 */
function logInOnNewDevice(User $user, bool $remember = false): array
{
    $cookies = [];

    requestFromDevice($cookies, 'POST', route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => $remember,
    ])->assertRedirect(route('dashboard', absolute: false));

    requestFromDevice($cookies, 'GET', route('dashboard'))->assertOk();

    return $cookies;
}

/**
 * Log in through the linked Google account on a new device and return its cookies.
 *
 * @return array<string, string|null>
 */
function logInWithGoogleOnNewDevice(User $user): array
{
    $cookies = [];

    requestFromDevice($cookies, 'GET', route('social.callback', 'google'));

    if ($user->hasEnabledTwoFactorAuthentication()) {
        requestFromDevice($cookies, 'POST', route('two-factor.login.store'), [
            'recovery_code' => $user->refresh()->recoveryCodes()[0],
        ]);
    }

    requestFromDevice($cookies, 'GET', route('dashboard'))->assertOk();

    return $cookies;
}

/**
 * End the session of a device, which leaves only its "remember me" cookie.
 *
 * @param  array<string, string|null>  $cookies
 * @return array<string, string|null>
 */
function withExpiredSession(array $cookies): array
{
    unset($cookies[config()->string('session.cookie')]);

    return $cookies;
}

test('resetting the password logs out a device that is already logged in', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->create();
    $loggedInDevice = logInOnNewDevice($user);
    $resettingDevice = [];

    requestFromDevice($resettingDevice, 'POST', route('password.update'), [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('login'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
    requestFromDevice($loggedInDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
});

test('changing the password logs out other devices and keeps the current device logged in', function () {
    $user = User::factory()->create();
    $currentDevice = logInOnNewDevice($user);
    $otherDevice = logInOnNewDevice($user);

    requestFromDevice($currentDevice, 'PUT', route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
    requestFromDevice($otherDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
    requestFromDevice($currentDevice, 'GET', route('dashboard'))->assertOk();
});

test('changing the password keeps only the current device remembered', function () {
    $user = User::factory()->create();
    $currentDevice = logInOnNewDevice($user, remember: true);
    $otherDevice = logInOnNewDevice($user, remember: true);

    requestFromDevice($currentDevice, 'PUT', route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    $otherDevice = withExpiredSession($otherDevice);
    $currentDevice = withExpiredSession($currentDevice);

    requestFromDevice($otherDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
    requestFromDevice($currentDevice, 'GET', route('dashboard'))->assertOk();
});

describe('google users', function () {
    beforeEach(function () {
        $this->configureGoogleLogin();
        Socialite::fake('google', GoogleUser::fake(['id' => 'google-123']));
    });

    test('setting a first password logs out other devices and keeps the current device logged in', function (Closure $createUser) {
        $user = $createUser();
        SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
        $currentDevice = logInWithGoogleOnNewDevice($user);
        $otherDevice = logInWithGoogleOnNewDevice($user);

        requestFromDevice($currentDevice, 'GET', route('social.confirm', 'google'));
        requestFromDevice($currentDevice, 'GET', route('social.callback', 'google'));
        requestFromDevice($currentDevice, 'POST', route('user-password.store'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        expect(Hash::check('new-password', (string) $user->refresh()->password))->toBeTrue();
        requestFromDevice($otherDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
        requestFromDevice($currentDevice, 'GET', route('dashboard'))->assertOk();
        requestFromDevice($currentDevice, 'GET', route('dashboard'))->assertOk();
    })->with([
        'direct login' => [fn () => User::factory()->withoutPassword()->create()],
        'login with two factor authentication' => [fn () => User::factory()->withoutPassword()->withTwoFactor()->create()],
    ]);

    test('resetting the password logs out a device that logged in without one', function () {
        $this->skipUnlessFortifyHas(Features::resetPasswords());

        $user = User::factory()->withoutPassword()->create();
        SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
        $loggedInDevice = logInWithGoogleOnNewDevice($user);
        $resettingDevice = [];

        requestFromDevice($resettingDevice, 'POST', route('password.update'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'));

        requestFromDevice($loggedInDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
    });

    test('a user without a password stays logged in while browsing', function () {
        $user = User::factory()->withoutPassword()->create();
        SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
        $device = logInWithGoogleOnNewDevice($user);

        requestFromDevice($device, 'GET', route('profile.edit'))->assertOk();
        requestFromDevice($device, 'GET', route('appearance.edit'))->assertOk();
        requestFromDevice($device, 'GET', route('dashboard'))->assertOk();
    });

    test('changing the password after a google login keeps only the current device logged in', function () {
        $user = User::factory()->create();
        SocialAccount::factory()->for($user)->create(['provider_id' => 'google-123']);
        $currentDevice = logInWithGoogleOnNewDevice($user);
        $otherDevice = logInWithGoogleOnNewDevice($user);

        requestFromDevice($currentDevice, 'PUT', route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        requestFromDevice($otherDevice, 'GET', route('dashboard'))->assertRedirect(route('login'));
        requestFromDevice($currentDevice, 'GET', route('dashboard'))->assertOk();
    });
});
