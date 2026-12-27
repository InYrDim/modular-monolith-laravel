<?php

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'role' => app(AccessRules::class)->defaultRole(),
        ];
    }
}
