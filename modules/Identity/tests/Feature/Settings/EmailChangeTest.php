<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Modules\Identity\Database\Factories\UserFactory;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\ConfirmEmailChangeNotification;

beforeEach(function () {
    Notification::fake();
});

/**
 * Get the link in the last mail that asks to confirm an address.
 */
function emailChangeLink(string $email): string
{
    $url = '';

    Notification::assertSentOnDemand(
        ConfirmEmailChangeNotification::class,
        function (ConfirmEmailChangeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
            if ($notifiable->routeNotificationFor('mail') === $email) {
                $url = $notification->toMail($notifiable)->actionUrl;
            }

            return true;
        },
    );

    return $url;
}

test('changing the email needs the current password', function (array $input) {
    $user = User::factory()->create(['name' => 'Ada', 'email' => 'old@example.com']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => 'Eve', 'email' => 'new@example.com', ...$input])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('current_password');

    expect($user->refresh()->name)->toBe('Ada')
        ->and($user->email)->toBe('old@example.com')
        ->and($user->pending_email)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'missing, also after a recent confirmation' => [[]],
    'wrong' => [['current_password' => 'wrong-password']],
]);

test('an unverified email needs the current password too', function () {
    $user = User::factory()->unverified()->create(['email' => 'old@example.com']);

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => $user->name, 'email' => 'new@example.com'])
        ->assertSessionHasErrors('current_password');

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('changing only the name asks for nothing', function (User $user) {
    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Ada', 'email' => $user->email])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Ada');
    Notification::assertNothingSent();
})->with([
    'with a password' => [fn () => User::factory()->create()],
    'without a password' => [fn () => User::factory()->withoutPassword()->create()],
]);

test('an email that was stored with capitals counts as unchanged', function () {
    $user = User::factory()->create(['email' => 'Ada@Example.com']);

    $this->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Ada', 'email' => 'Ada@Example.com'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->name)->toBe('Ada');
    Notification::assertNothingSent();
});

test('a user without a password confirms it is them before changing the email', function () {
    $user = User::factory()->withoutPassword()->create(['email' => 'old@example.com']);
    $input = ['name' => $user->name, 'email' => 'new@example.com'];

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), $input)
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHas('url.intended', route('profile.edit'));

    expect($user->refresh()->pending_email)->toBeNull();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('profile.update'), $input)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->pending_email)->toBe('new@example.com');
});

test('the profile form cannot be used to guess the password', function () {
    $this->freezeTime();
    $this->actingAs(User::factory()->create());
    $input = ['name' => 'Ada', 'email' => 'new@example.com', 'current_password' => 'wrong-password'];

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->patch(route('profile.update'), $input)->assertSessionHasErrors('current_password');
    }

    $this->patch(route('profile.update'), $input)->assertTooManyRequests();
});

test('a verified email stays until the link in the mail is opened', function () {
    $user = User::factory()->withTwoFactor()->create(['email' => 'old@example.com']);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Ada',
            'email' => 'New@Example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Open the link we sent to new@example.com to change your email.');

    expect($user->refresh()->name)->toBe('Ada')
        ->and($user->email)->toBe('old@example.com')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->pending_email)->toBe('new@example.com');

    $this->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.pending_email', 'new@example.com'));

    $this->get(emailChangeLink('new@example.com'))
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success');

    expect($user->refresh()->email)->toBe('new@example.com')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->pending_email)->toBeNull()
        ->and($user->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('the link only works for the account that asked for it', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.com',
        'current_password' => 'password',
    ]);
    $link = emailChangeLink('new@example.com');

    $other = User::factory()->create(['email' => 'other@example.com', 'pending_email' => 'new@example.com']);
    $this->actingAs($other)->get($link)->assertForbidden();
    expect($other->refresh()->email)->toBe('other@example.com');

    auth()->logout();
    $this->get($link)->assertRedirect(route('login'));
    expect($user->refresh()->email)->toBe('old@example.com');
});

test('a changed or expired link is refused', function () {
    $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);
    $parameters = ['id' => $user->id, 'hash' => sha1('new@example.com')];

    $this->actingAs($user)->get(route('email-change.confirm', $parameters))->assertForbidden();

    $link = URL::temporarySignedRoute('email-change.confirm', now()->addMinutes(60), $parameters);
    $this->travel(61)->minutes();
    $this->get($link)->assertForbidden();

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('a link stops working when the change is replaced or withdrawn', function (string $method, string $route, array $input) {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'first@example.com',
        'current_password' => 'password',
    ]);
    $link = emailChangeLink('first@example.com');

    $this->{$method}(route($route), $input)->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    $this->get($link)
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'error');

    expect($user->refresh()->email)->toBe('old@example.com');
})->with([
    'replaced' => ['patch', 'profile.update', [
        'name' => 'Ada',
        'email' => 'second@example.com',
        'current_password' => 'password',
    ]],
    'withdrawn' => ['delete', 'email-change.destroy', []],
]);

test('saving the profile often does not block the link', function () {
    $this->freezeTime();
    $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);
    $link = URL::temporarySignedRoute('email-change.confirm', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1('new@example.com'),
    ]);
    $this->actingAs($user);

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->patch(route('profile.update'), ['name' => 'Ada', 'email' => 'old@example.com'])->assertRedirect();
    }

    $this->get($link)->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email)->toBe('new@example.com');
});

test('a new password withdraws the change', function (string $method, string $route, bool $hasPassword) {
    $user = User::factory()
        ->unless($hasPassword, fn (UserFactory $factory) => $factory->withoutPassword())
        ->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->{$method}(route($route), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->pending_email)->toBeNull();
})->with([
    'changed' => ['put', 'user-password.update', true],
    'set for the first time' => ['post', 'user-password.store', false],
]);

test('a link from before a password reset no longer works', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);
    $link = URL::temporarySignedRoute('email-change.confirm', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1('new@example.com'),
    ]);

    $this->post(route('password.update'), [
        'token' => Password::createToken($user),
        'email' => 'old@example.com',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user->refresh())
        ->get($link)
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'error');

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('an unverified account that is already secured waits for the link too', function (bool $hasPasskey) {
    $user = User::factory()
        ->unverified()
        ->unless($hasPasskey, fn (UserFactory $factory) => $factory->withTwoFactor())
        ->create(['email' => 'old@example.com']);

    if ($hasPasskey) {
        $user->passkeys()->forceCreate([
            'name' => 'Laptop',
            'credential_id' => 'credential',
            'credential' => [],
        ]);
    }

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.com',
        'current_password' => 'password',
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and($user->pending_email)->toBe('new@example.com');
})->with([
    'two factor authentication' => false,
    'passkey' => true,
]);

test('an address that got an account meanwhile is refused', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.com',
        'current_password' => 'password',
    ]);
    User::factory()->create(['email' => 'new@example.com']);

    $this->get(emailChangeLink('new@example.com'))
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'error');

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('a link to the old address does not verify the new one', function () {
    $user = User::factory()->unverified()->create(['email' => 'old@example.com']);
    $openedLink = User::query()->findOrFail($user->id);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.com',
        'current_password' => 'password',
    ]);

    expect($openedLink->markEmailAsVerified())->toBeFalse()
        ->and($user->refresh()->email)->toBe('new@example.com')
        ->and($user->hasVerifiedEmail())->toBeFalse();
});

test('an email that was verified meanwhile is not replaced at once', function () {
    $user = User::factory()->unverified()->create(['email' => 'old@example.com']);
    User::query()->findOrFail($user->id)->markEmailAsVerified();

    // The request still holds the user from before the link was opened.
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.com',
        'current_password' => 'password',
    ]);

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and($user->pending_email)->toBe('new@example.com');
});
