<?php

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\LazyLoadingViolationException;
use Modules\Identity\Models\User;

test('a relationship that was not eager loaded is reported', function () {
    User::factory()->count(2)->create();

    User::all()->map(fn (User $user) => $user->socialAccounts);
})->throws(LazyLoadingViolationException::class);

test('a column that was not selected is reported', function () {
    User::factory()->create();

    User::query()->select('id')->firstOrFail()->email;
})->throws(MissingAttributeException::class);

test('an attribute that is not fillable is reported', function () {
    new User(['name' => 'Taylor', 'is_admin' => true]);
})->throws(MassAssignmentException::class);

test('production does not fail on these mistakes', function () {
    User::factory()->count(2)->create();

    $this->app->detectEnvironment(fn (): string => 'production');
    (new AppServiceProvider($this->app))->boot();

    expect(User::all()->map(fn (User $user) => $user->socialAccounts)->flatten())->toBeEmpty()
        ->and(User::query()->select('id')->firstOrFail()->email)->toBeNull()
        ->and((new User(['name' => 'Taylor', 'is_admin' => true]))->getAttributes())->toBe(['name' => 'Taylor']);
});
