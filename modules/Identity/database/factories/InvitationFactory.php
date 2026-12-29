<?php

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\TenantContext;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): int => app(TenantContext::class)->id(),
            'email' => fake()->unique()->safeEmail(),
            'role' => app(AccessRules::class)->defaultRole(),
            'token_hash' => hash('sha256', fake()->unique()->uuid()),
            'invited_by' => null,
            'expires_at' => now()->addWeek(),
        ];
    }

    /**
     * Use a known token, so a test can open the link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn (array $attributes) => [
            'token_hash' => hash('sha256', $token),
        ]);
    }

    /**
     * Indicate that the invitation makes someone a superadmin.
     */
    public function forSuperadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'tenant_id' => null,
            'role' => Invitation::SUPERADMIN,
        ]);
    }

    /**
     * Indicate that the link no longer works.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinute(),
        ]);
    }
}
