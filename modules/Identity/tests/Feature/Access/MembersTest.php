<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->useSingleShape();
    $this->defineRoles();
});

function membershipOf(User $user): Membership
{
    return $user->memberships()->sole();
}

test('the users page lists members and open invitations', function () {
    $viewer = User::factory()->withRole('viewer')->create(['name' => 'Ada']);
    User::factory()->create(['name' => 'Grace', 'email' => 'grace@example.com']);
    Invitation::factory()->for($viewer, 'inviter')->create(['email' => 'new@example.com', 'role' => 'admin']);

    $this->actingAs($viewer)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('identity/users')
            ->has('members.data', 2)
            ->where('members.data.0.name', 'Ada')
            ->where('members.data.1.email', 'grace@example.com')
            ->where('members.data.1.role', 'member')
            ->where('members.data.1.canManage', false)
            ->has('invitations', 1)
            ->where('invitations.0.email', 'new@example.com')
            ->where('invitations.0.role', 'admin')
            ->where('invitations.0.invitedBy', 'Ada')
            ->missing('invitations.0.token_hash')
            ->where('roles', [])
            ->where('superadmins', null));
});

test('the users page offers a manager only the roles they may give', function () {
    $manager = User::factory()->withRole('manager')->create();
    config(['access.roles.manager' => ['users.view', 'users.manage']]);
    config(['access.permissions' => ['users.view', 'users.manage', 'reports.export']]);
    config(['access.roles.accountant' => ['reports.export']]);

    $this->actingAs($manager)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('roles', ['member', 'viewer', 'manager', 'admin']));
});

test('the users page is closed without permission to view users', function (string $role) {
    $this->actingAs(User::factory()->withRole($role)->create())
        ->get(route('users.index'))
        ->assertForbidden();
})->with(['member', 'manager']);

test('an admin can change the role of a member', function () {
    $member = User::factory()->create();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->from(route('users.index'))
        ->patch(route('users.update', membershipOf($member)), ['role' => 'viewer'])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    expect(membershipOf($member)->role)->toBe('viewer');
});

test('changing a role changes nothing else about the user', function () {
    $member = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $password = $member->password;

    $this->actingAs(User::factory()->superadmin()->create())
        ->patch(route('users.update', membershipOf($member)), [
            'role' => 'viewer',
            'name' => 'Changed',
            'email' => 'changed@example.com',
            'password' => 'changed-password',
            'is_superadmin' => true,
        ]);

    $member->refresh();

    expect($member->name)->toBe('Ada')
        ->and($member->email)->toBe('ada@example.com')
        ->and($member->password)->toBe($password)
        ->and($member->isSuperadmin())->toBeFalse();
});

test('a role that does not exist is refused', function (mixed $role) {
    $member = User::factory()->create();

    $this->actingAs(User::factory()->superadmin()->create())
        ->patch(route('users.update', membershipOf($member)), ['role' => $role])
        ->assertSessionHasErrors('role');

    expect(membershipOf($member)->role)->toBe('member');
})->with(['superadmin', 'unknown', '', [['admin']]]);

test('members cannot be changed or removed without permission', function (string $role) {
    $member = User::factory()->create();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->patch(route('users.update', membershipOf($member)), ['role' => 'viewer'])->assertForbidden();
    $this->delete(route('users.destroy', membershipOf($member)))->assertForbidden();

    expect(membershipOf($member)->role)->toBe('member');
})->with(['member', 'viewer']);

test('nobody can give a role with a permission they lack', function () {
    $manager = User::factory()->withRole('manager')->create();
    $member = User::factory()->create();

    $this->actingAs($manager)
        ->patch(route('users.update', membershipOf($member)), ['role' => 'admin'])
        ->assertSessionHasErrors('role');

    $this->patch(route('users.update', membershipOf($manager)), ['role' => 'admin'])
        ->assertSessionHasErrors('role');

    expect(membershipOf($member)->role)->toBe('member')
        ->and(membershipOf($manager)->role)->toBe('manager');
});

test('nobody can change or remove someone with a permission they lack', function () {
    $viewer = User::factory()->withRole('viewer')->create();
    $this->actingAs(User::factory()->withRole('manager')->create());

    $this->patch(route('users.update', membershipOf($viewer)), ['role' => 'member'])->assertForbidden();
    $this->delete(route('users.destroy', membershipOf($viewer)))->assertForbidden();

    expect(membershipOf($viewer)->role)->toBe('viewer');
});

test('more permissions need a verified email, because anyone can register an address', function () {
    $impostor = User::factory()->unverified()->create(['name' => 'Zed', 'email' => 'boss@example.com']);
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Ada']))->from(route('users.index'));

    $this->patch(route('users.update', membershipOf($impostor)), ['role' => 'viewer'])
        ->assertSessionHasErrors('role');

    expect(membershipOf($impostor)->role)->toBe('member');
    $this->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.data.0.isVerified', true)
            ->where('members.data.1.isVerified', false));
});

test('someone with an unverified email can still lose permissions', function () {
    $member = User::factory()->unverified()->withRole('viewer')->create();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->patch(route('users.update', membershipOf($member)), ['role' => 'member'])
        ->assertSessionHasNoErrors();

    expect(membershipOf($member)->role)->toBe('member');
});

test('removing a member keeps the account and withdraws open invitations', function () {
    $member = User::factory()->create(['email' => 'ada@example.com']);
    Invitation::factory()->create(['email' => 'ada@example.com', 'role' => 'admin']);
    $other = Invitation::factory()->create();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->from(route('users.index'))
        ->delete(route('users.destroy', membershipOf($member)))
        ->assertRedirect(route('users.index'));

    expect($member->fresh())->not->toBeNull()
        ->and($member->memberships()->exists())->toBeFalse()
        ->and(Invitation::query()->pluck('id')->all())->toBe([$other->id]);
});

test('the last admin keeps their role', function (string $method, string $route, array $data) {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs(User::factory()->superadmin()->create())
        ->from(route('users.index'))
        ->{$method}(route($route, membershipOf($admin)), $data)
        ->assertRedirect(route('users.index'))
        ->assertSessionHasErrors('member');

    expect(membershipOf($admin)->role)->toBe('admin');
})->with([
    'removing' => ['delete', 'users.destroy', []],
    'another role' => ['patch', 'users.update', ['role' => 'member']],
]);

test('an admin can step down when another admin remains', function () {
    User::factory()->withRole('admin')->create();
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->patch(route('users.update', membershipOf($admin)), ['role' => 'member'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect(membershipOf($admin)->role)->toBe('member');
});

test('the last admin cannot delete their account', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('account');

    $this->assertAuthenticatedAs($admin);
    expect($admin->fresh())->not->toBeNull();

    User::factory()->withRole('admin')->create();

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

    expect($admin->fresh())->toBeNull();
});

test('a member of another tenant is not found', function () {
    $admin = User::factory()->withRole('admin')->create();
    $foreign = Membership::factory()->make(['tenant_id' => 999, 'user_id' => $admin->id]);

    expect(Gate::forUser($admin)->inspect('update', $foreign)->status())->toBe(404)
        ->and(Gate::forUser($admin)->inspect('delete', $foreign)->status())->toBe(404);
});
