<?php

namespace Modules\Identity\Support;

/**
 * Reads the roles and permissions in config/access.php.
 */
class AccessRules
{
    /**
     * The role that manages the members of a tenant, and that a tenant never loses.
     */
    public const ADMIN = 'admin';

    /**
     * Whether the product serves several organizations, each with its own members.
     */
    public function hasTenants(): bool
    {
        return config()->boolean('access.tenants');
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return array_keys($this->permissionsPerRole());
    }

    /**
     * The role of people who register themselves.
     */
    public function defaultRole(): string
    {
        return config()->string('access.default_role');
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return array_values(config()->array('access.permissions'));
    }

    /**
     * Get the permissions of a role. A role or permission that is not in the file counts for nothing.
     *
     * @return list<string>
     */
    public function permissionsOf(string $role): array
    {
        return array_values(array_intersect($this->permissions(), $this->permissionsPerRole()[$role] ?? []));
    }

    /**
     * @return array<string, list<string>>
     */
    private function permissionsPerRole(): array
    {
        return config()->array('access.roles');
    }
}
