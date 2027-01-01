<?php

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Actions\AddMember;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'pending_email' => null,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'is_superadmin' => false,
        ];
    }

    /**
     * Give every user the default role, as registering does. With tenants, they get one of their own.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            app(AddMember::class)->handle($user, $this->hasTenants() ? Tenant::factory()->create()->id : null);
        });
    }

    /**
     * Put the user in these tenants, instead of one of their own.
     */
    public function memberOf(Tenant ...$tenants): static
    {
        return $this->afterCreating(function (User $user) use ($tenants): void {
            $role = $user->memberships()->sole()->role;

            $this->removeAccess($user);

            foreach ($tenants as $tenant) {
                app(AddMember::class)->handle($user, $tenant->id, $role);
            }
        });
    }

    /**
     * Give the user another role than the default one.
     */
    public function withRole(string $role): static
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $user->memberships()->get()->each->update(['role' => $role]);
        });
    }

    /**
     * Indicate that the user has an account, but no role in the product.
     */
    public function withoutRole(): static
    {
        return $this->afterCreating(function (User $user): void {
            $this->removeAccess($user);
        });
    }

    /**
     * Indicate that the user has every permission.
     */
    public function superadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_superadmin' => true,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user signed up through a social provider and has no password.
     */
    public function withoutPassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function removeAccess(User $user): void
    {
        // The tenant that configure() made for them has no use without them.
        $this->hasTenants()
            ? $user->tenants()->get()->each->delete()
            : $user->memberships()->sole()->delete();
    }

    private function hasTenants(): bool
    {
        return app(AccessRules::class)->hasTenants();
    }
}
