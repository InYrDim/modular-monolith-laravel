<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->useSingleShape();
    $this->defineRoles();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function invite(array $attributes = []): Invitation
{
    return Invitation::factory()->withToken('the-token')->create([
        'email' => 'ada@example.com',
        'role' => 'viewer',
        ...$attributes,
    ]);
}

/**
 * @return array<string, string>
 */
function newAccount(): array
{
    return ['name' => 'Ada', 'password' => 'password', 'password_confirmation' => 'password'];
}

function closeRegistration(): void
{
    config(['fortify.features' => array_values(array_diff(config('fortify.features'), [Features::registration()]))]);
}

function returnFromGoogle(string $email): void
{
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-123',
        'name' => 'Ada Lovelace',
        'email' => $email,
        'email_verified' => true,
    ]));
}

test('opening the link shows the invitation and changes nothing', function () {
    $invitation = invite();

    $this->get(route('invitations.show', 'the-token'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-invitation')
            ->where('state', 'register')
            ->where('email', 'ada@example.com')
            ->where('role', 'viewer')
            ->where('acceptUrl', '/invitations/the-token/accept'));

    $this->assertGuest();
    expect($invitation->fresh())->not->toBeNull()
        ->and(User::query()->exists())->toBeFalse();
});

test('a link that is unknown or expired does not work', function (Closure $arrange) {
    $arrange();

    $this->get(route('invitations.show', 'the-token'))
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid')->where('email', null));

    $this->post(route('invitations.accept', 'the-token'), newAccount())
        ->assertRedirect(route('invitations.show', 'the-token'));

    $this->assertGuest();
    expect(User::query()->exists())->toBeFalse();
})->with([
    'unknown' => fn () => null,
    'expired' => fn () => Invitation::factory()->expired()->withToken('the-token')->create(),
]);

test('an invited person can create an account', function () {
    Notification::fake();
    invite();

    $this->post(route('invitations.accept', 'the-token'), [
        ...newAccount(),
        'email' => 'someone-else@example.com',
        'role' => 'admin',
        'is_superadmin' => true,
    ])->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->sole();

    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Ada')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->isSuperadmin())->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->memberships()->sole()->role)->toBe('viewer')
        ->and(Invitation::query()->exists())->toBeFalse();
    Notification::assertNothingSent();

    auth()->logout();
    $this->get(route('invitations.show', 'the-token'))->assertNotFound();
});

test('a new account needs a name and a valid password', function () {
    invite();

    $this->post(route('invitations.accept', 'the-token'), ['name' => '', 'password' => 'short'])
        ->assertSessionHasErrors(['name', 'password']);

    $this->assertGuest();
    expect(User::query()->exists())->toBeFalse();
});

test('an account can be created while registration is closed', function () {
    closeRegistration();
    invite();

    $this->post(route('invitations.accept', 'the-token'), newAccount())
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('an invited superadmin gets every permission', function () {
    Invitation::factory()->forSuperadmin()->withToken('the-token')->create(['email' => 'ada@example.com']);

    $this->post(route('invitations.accept', 'the-token'), newAccount());

    $user = User::query()->sole();

    expect($user->isSuperadmin())->toBeTrue()
        ->and($user->memberships()->exists())->toBeFalse();
    $this->get(route('dashboard'))->assertOk();
});

test('someone with an account must log in first', function () {
    $user = User::factory()->withoutRole()->create(['email' => 'ada@example.com']);
    invite();

    $this->get(route('invitations.show', 'the-token'))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'login'));

    $this->post(route('invitations.accept', 'the-token'), newAccount())->assertRedirect(route('login'));
    $this->assertGuest();
    expect($user->memberships()->exists())->toBeFalse();

    $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'password'])
        ->assertRedirect(route('invitations.show', 'the-token'));

    $this->get(route('invitations.show', 'the-token'))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'accept'));

    $this->post(route('invitations.accept', 'the-token'))->assertRedirect(route('dashboard', absolute: false));

    expect($user->memberships()->sole()->role)->toBe('viewer')
        ->and(Invitation::query()->exists())->toBeFalse();
});

test('two factor authentication still comes before accepting', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    User::factory()->withTwoFactor()->withoutRole()->create(['email' => 'ada@example.com']);
    invite();

    $this->get(route('invitations.show', 'the-token'));
    $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

test('someone logged in with another email cannot accept', function () {
    $user = User::factory()->withoutRole()->create(['email' => 'grace@example.com']);
    invite();

    $this->actingAs($user)
        ->get(route('invitations.show', 'the-token'))
        ->assertInertia(fn (Assert $page) => $page->where('state', 'wrong-account'));

    $this->post(route('invitations.accept', 'the-token'))->assertForbidden();

    expect($user->memberships()->exists())->toBeFalse()
        ->and(Invitation::query()->exists())->toBeTrue();
});

test('accepting verifies the email, because the link was sent there', function () {
    $user = User::factory()->unverified()->withoutRole()->create(['email' => 'ada@example.com']);
    invite();

    $this->actingAs($user)->post(route('invitations.accept', 'the-token'));

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue()
        ->and($user->memberships()->sole()->role)->toBe('viewer');
});

test('accepting removes passkeys that someone else may have added before', function () {
    invite();
    $user = User::factory()->unverified()->create(['email' => 'ada@example.com']);
    $user->passkeys()->create(['name' => 'Unknown', 'credential_id' => 'abc', 'credential' => []]);

    $this->actingAs($user)->post(route('invitations.accept', 'the-token'));

    expect($user->passkeys()->exists())->toBeFalse();
});

test('accepting keeps the passkeys of someone with a verified email', function () {
    invite();
    $user = User::factory()->create(['email' => 'ada@example.com']);
    $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'abc', 'credential' => []]);

    $this->actingAs($user)->post(route('invitations.accept', 'the-token'));

    expect($user->passkeys()->exists())->toBeTrue();
});

test('the link cannot be read in the stored session', function () {
    config(['session.driver' => 'database']);
    invite();

    $this->get(route('invitations.show', 'the-token'))->assertOk();

    $session = DB::table('sessions')->sole();

    expect($session->payload.base64_decode($session->payload))->not->toContain('the-token');
});

test('accepting replaces the role that someone already has', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    invite();

    $this->actingAs($user)->post(route('invitations.accept', 'the-token'));

    expect($user->memberships()->sole()->role)->toBe('viewer');
});

test('accepting never takes the last admin away', function () {
    $admin = User::factory()->withRole('admin')->create(['email' => 'ada@example.com']);
    invite();

    $this->actingAs($admin)
        ->from(route('invitations.show', 'the-token'))
        ->post(route('invitations.accept', 'the-token'))
        ->assertRedirect(route('invitations.show', 'the-token'))
        ->assertSessionHasErrors('invitation');

    expect($admin->memberships()->sole()->role)->toBe('admin');
});

test('google creates an account for an opened invitation while registration is closed', function () {
    $this->configureGoogleLogin();
    closeRegistration();
    returnFromGoogle('ada@example.com');
    invite();

    $this->get(route('social.callback', 'google'))->assertRedirect(route('login'));
    expect(User::query()->exists())->toBeFalse();

    $this->get(route('invitations.show', 'the-token'));
    $this->get(route('social.callback', 'google'))->assertRedirect(route('invitations.show', 'the-token'));

    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->memberships()->exists())->toBeFalse();

    $this->post(route('invitations.accept', 'the-token'))->assertRedirect(route('dashboard', absolute: false));

    expect($user->memberships()->sole()->role)->toBe('viewer');
});

test('an opened invitation verifies the email of a new google account', function (Closure $arrange) {
    $this->configureGoogleLogin();
    $arrange();
    Notification::fake();
    returnFromGoogle('ada@example.com');
    invite();

    $this->get(route('invitations.show', 'the-token'));
    $this->get(route('social.callback', 'google'))->assertRedirect(route('invitations.show', 'the-token'));

    expect(User::query()->sole()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
})->with([
    'registration open' => fn () => null,
    'registration closed' => fn () => closeRegistration(),
]);

test('an opened invitation does not verify the email of another google account', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->configureGoogleLogin();
    returnFromGoogle('grace@example.com');
    invite();

    $this->get(route('invitations.show', 'the-token'));
    $this->get(route('social.callback', 'google'));

    expect(User::query()->sole()->only('email', 'email_verified_at'))
        ->toBe(['email' => 'grace@example.com', 'email_verified_at' => null]);
});

test('an opened invitation does not let another google account in', function () {
    $this->configureGoogleLogin();
    closeRegistration();
    returnFromGoogle('grace@example.com');
    invite();

    $this->get(route('invitations.show', 'the-token'));
    $this->get(route('social.callback', 'google'))->assertRedirect(route('login'));

    $this->assertGuest();
    expect(User::query()->exists())->toBeFalse();
});

test('an invitation that expired after it was opened does not let google in', function () {
    $this->configureGoogleLogin();
    closeRegistration();
    returnFromGoogle('ada@example.com');
    invite();

    $this->get(route('invitations.show', 'the-token'));
    $this->travel(8)->days();
    $this->get(route('social.callback', 'google'))->assertRedirect(route('login'));

    expect(User::query()->exists())->toBeFalse();
});

test('opening links is rate limited', function () {
    foreach (range(1, 10) as $attempt) {
        $this->get(route('invitations.show', "wrong-{$attempt}"))->assertNotFound();
    }

    $this->get(route('invitations.show', 'wrong-11'))->assertTooManyRequests();
});
