<?php

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\Identity\Database\Factories\InvitationFactory;

/**
 * An open invitation. It is deleted when it is accepted or withdrawn.
 *
 * @property int $id
 * @property int|null $tenant_id Null for an invitation to become a superadmin.
 * @property string $email Always lowercase.
 * @property string $role
 * @property string $token_hash
 * @property int|null $invited_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $inviter
 * @property-read Tenant|null $tenant
 */
#[Fillable(['email', 'role'])]
#[Hidden(['token_hash'])]
#[UseFactory(InvitationFactory::class)]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * The role of an invitation that makes someone a superadmin.
     */
    public const SUPERADMIN = 'superadmin';

    private const DAYS_VALID = 7;

    /**
     * Find the invitation behind a link, unless it has expired.
     */
    public static function findByToken(string $token, bool $lock = false): ?self
    {
        return self::query()
            ->where('token_hash', self::hash($token))
            ->where('expires_at', '>', now())
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * Give the invitation a new link, which replaces the previous one.
     *
     * Only a hash is stored, so the returned token cannot be read again.
     */
    public function renewToken(): string
    {
        $token = Str::random(64);

        $this->token_hash = self::hash($token);
        $this->expires_at = now()->addDays(self::DAYS_VALID);

        return $token;
    }

    public function isForSuperadmin(): bool
    {
        return $this->tenant_id === null;
    }

    public function hasExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
