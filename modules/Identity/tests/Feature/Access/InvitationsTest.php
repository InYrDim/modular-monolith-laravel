<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\InvitationNotification;

beforeEach(function () {
    $this->useSingleShape();
    $this->defineRoles();
    Notification::fake();
});

/**
 * Get the link in the last invitation that was sent to an address.
 */
function sentLink(string $email): string
{
    $url = null;

    Notification::assertSentOnDemand(
        InvitationNotification::class,
        function (InvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
            if ($notifiable->routeNotificationFor('mail') === $email) {
                $url = $notification->toMail($notifiable)->actionUrl;
            }

            return true;
        },
    );

    return (string) $url;
}

test('an admin can invite someone, and only a hash of the link is stored', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->freezeTime();
    $this->actingAs($admin)
        ->from(route('users.index'))
        ->post(route('invitations.store'), ['email' => 'New@Example.com', 'role' => 'viewer'])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    $invitation = Invitation::query()->sole();
    $token = Str::afterLast(sentLink('New@Example.com'), '/');

    expect($invitation->email)->toBe('new@example.com')
        ->and($invitation->role)->toBe('viewer')
        ->and($invitation->invited_by)->toBe($admin->id)
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->tenant_id)->toBe($admin->memberships()->sole()->tenant_id)
        ->and($invitation->expires_at->equalTo(now()->addDays(7)->startOfSecond()))->toBeTrue()
        ->and(json_encode(DB::table('invitations')->first()))->not->toContain($token);
});

test('inviting needs permission', function (string $role) {
    $this->actingAs(User::factory()->withRole($role)->create())
        ->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'member'])
        ->assertForbidden();

    expect(Invitation::query()->exists())->toBeFalse();
})->with(['member', 'viewer']);

test('nobody can invite someone to a role with a permission they lack', function (string $role) {
    $this->actingAs(User::factory()->withRole('manager')->create())
        ->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => $role])
        ->assertSessionHasErrors('role');

    Notification::assertNothingSent();
})->with(['admin', 'superadmin', 'unknown']);

test('the answer does not tell whether an address has an account', function () {
    $this->actingAs(User::factory()->withRole('admin')->create())->from(route('users.index'));
    User::factory()->withoutRole()->create(['email' => 'known@example.com']);

    $known = $this->post(route('invitations.store'), ['email' => 'known@example.com', 'role' => 'member']);
    $unknown = $this->post(route('invitations.store'), ['email' => 'unknown@example.com', 'role' => 'member']);

    expect($known->headers->get('Location'))->toBe($unknown->headers->get('Location'))
        ->and($known->status())->toBe($unknown->status());
    $unknown->assertSessionHasNoErrors();
    expect(Invitation::query()->count())->toBe(2);
});

test('a member cannot be invited again', function () {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->post(route('invitations.store'), ['email' => 'ADA@example.com', 'role' => 'admin'])
        ->assertSessionHasErrors('email');
});

test('the owner of an address can be invited when someone else registered it', function () {
    User::factory()->unverified()->create(['email' => 'boss@example.com']);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->post(route('invitations.store'), ['email' => 'boss@example.com', 'role' => 'admin'])
        ->assertSessionHasNoErrors();

    expect(sentLink('boss@example.com'))->not->toBeEmpty();
});

test('an open invitation is not replaced by someone who may not change it', function () {
    $invitation = Invitation::factory()->create(['email' => 'new@example.com', 'role' => 'admin']);
    $this->actingAs(User::factory()->withRole('manager')->create());

    $this->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'member'])
        ->assertSessionHasErrors('email');
    expect($invitation->fresh()?->role)->toBe('admin');
    Notification::assertNothingSent();

    $this->travel(8)->days();
    $this->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'member'])
        ->assertSessionHasNoErrors();
    expect($invitation->fresh()?->role)->toBe('member');
});

test('inviting the same address again replaces the first invitation', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $this->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'viewer']);
    $firstLink = sentLink('new@example.com');
    $this->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'admin']);

    expect(Invitation::query()->sole()->role)->toBe('admin');
    auth()->logout();
    $this->get($firstLink)->assertNotFound();
    $this->get(sentLink('new@example.com'))->assertOk();
});

test('an invitation can be sent again with a new link', function () {
    $invitation = Invitation::factory()->expired()->withToken('old-token')->create(['email' => 'new@example.com']);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->post(route('invitations.resend', $invitation))
        ->assertSessionHasNoErrors();

    auth()->logout();
    $this->get(route('invitations.show', 'old-token'))->assertNotFound();
    $this->get(sentLink('new@example.com'))->assertOk();
});

test('a withdrawn invitation no longer works', function () {
    $invitation = Invitation::factory()->withToken('the-token')->create();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->delete(route('invitations.destroy', $invitation))
        ->assertSessionHasNoErrors();

    expect($invitation->fresh())->toBeNull();
    $this->get(route('invitations.show', 'the-token'))->assertNotFound();
});

test('invitations of others are protected', function (string $role, bool $forSuperadmin, int $status) {
    $invitation = $forSuperadmin
        ? Invitation::factory()->forSuperadmin()->create()
        : Invitation::factory()->create(['role' => 'admin']);

    $this->actingAs(User::factory()->withRole($role)->create());

    $this->post(route('invitations.resend', $invitation))->assertStatus($status);
    $this->delete(route('invitations.destroy', $invitation))->assertStatus($status);

    expect($invitation->fresh())->not->toBeNull();
    Notification::assertNothingSent();
})->with([
    'without permission' => ['member', false, 403],
    'for a role with more rights' => ['manager', false, 403],
    'for a superadmin, by an admin' => ['admin', true, 404],
]);

test('the eleventh invitation within a minute is refused', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    foreach (range(1, 10) as $number) {
        $this->post(route('invitations.store'), ['email' => "new{$number}@example.com", 'role' => 'member'])
            ->assertSessionHasNoErrors();
    }

    $this->post(route('invitations.store'), ['email' => 'new11@example.com', 'role' => 'member'])
        ->assertTooManyRequests();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->post(route('invitations.store'), ['email' => 'new12@example.com', 'role' => 'member'])
        ->assertSessionHasNoErrors();
});

test('names in the mail stay plain text', function () {
    $html = (string) (new InvitationNotification(
        url('/invitations/token'),
        'member',
        '[Click here](https://evil.example) <a href="https://evil.example">now</a>',
    ))->toMail(new AnonymousNotifiable)->render();

    expect($html)
        ->toContain('Click here')
        ->toContain(url('/invitations/token'))
        ->not->toMatch('/<a [^>]*evil\.example/');
});
