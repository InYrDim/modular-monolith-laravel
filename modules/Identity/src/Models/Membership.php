<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Database\Factories\MembershipFactory;
use Modules\Identity\Support\TenantContext;

/**
 * The role that a user has in a tenant.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $role One of the roles in config/access.php.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['role'])]
#[UseFactory(MembershipFactory::class)]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => app(TenantContext::class)->forget());
        static::deleted(fn () => app(TenantContext::class)->forget());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
