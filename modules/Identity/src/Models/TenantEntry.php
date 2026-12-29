<?php

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The record that a superadmin entered a tenant. Written once, and never changed.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id Null after the account was deleted.
 * @property string $user_email The email at the moment of entering.
 * @property CarbonImmutable $entered_at
 * @property-read User|null $user
 */
class TenantEntry extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
        ];
    }
}
