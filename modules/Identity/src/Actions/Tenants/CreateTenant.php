<?php

namespace Modules\Identity\Actions\Tenants;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Actions\SendInvitation;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;

class CreateTenant
{
    public function __construct(private readonly SendInvitation $sendInvitation) {}

    /**
     * Create a tenant and invite its first admin. When the mail cannot be sent, there is no tenant either.
     */
    public function handle(string $name, string $adminEmail, User $superadmin): Tenant
    {
        return DB::transaction(function () use ($name, $adminEmail, $superadmin): Tenant {
            $tenant = Tenant::create(['name' => $name]);

            $this->sendInvitation->handle($tenant->id, $adminEmail, AccessRules::ADMIN, $superadmin);

            return $tenant;
        });
    }
}
