<?php

use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;

test('the access file only uses roles and permissions that it defines', function () {
    $rules = app(AccessRules::class);

    expect($rules->roles())->toContain($rules->defaultRole());

    foreach (config()->array('access.roles') as $role => $permissions) {
        expect(array_values(array_diff($permissions, $rules->permissions())))
            ->toBe([], "The role [{$role}] lists a permission that does not exist.");
    }

    if (config()->boolean('access.tenants')) {
        expect($rules->permissionsOf(AccessRules::ADMIN))->toContain('users.view', 'users.manage');
    }
});

test('a role gives the permissions it lists and no others', function (string $role, bool $canView, bool $canManage) {
    $this->useSingleShape();
    $this->defineRoles();

    $user = User::factory()->withRole($role)->create();

    expect($user->can('users.view'))->toBe($canView)
        ->and($user->can('users.manage'))->toBe($canManage)
        ->and($user->can('superadmin'))->toBeFalse();
})->with([
    'member' => ['member', false, false],
    'viewer' => ['viewer', true, false],
    'admin' => ['admin', true, true],
    'a role that was removed from the file' => ['former-role', false, false],
]);

test('a superadmin has every listed permission', function () {
    $user = User::factory()->superadmin()->create();

    foreach (app(AccessRules::class)->permissions() as $permission) {
        expect($user->can($permission))->toBeTrue();
    }

    expect($user->can('superadmin'))->toBeTrue();
});

test('a permission that is not listed is refused for a superadmin too', function () {
    config(['access.roles.member' => ['reports.export']]);

    expect(User::factory()->superadmin()->create()->can('reports.export'))->toBeFalse()
        ->and(User::factory()->create()->can('reports.export'))->toBeFalse();
});

test('a superadmin gets nothing from gates outside the access file', function () {
    Gate::define('closed', fn (): bool => false);

    $user = User::factory()->superadmin()->create();

    expect($user->can('closed'))->toBeFalse()
        ->and($user->can('viewLogViewer'))->toBeFalse();
});
