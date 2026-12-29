<?php

namespace Modules\Identity\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Keeps the records of a model inside the current tenant. Its table needs a "tenant_id".
 *
 * Queries only find records of the current tenant, and new records are stored under
 * it. Without a current tenant it throws, and never returns the records of everyone.
 *
 * It covers Eloquent queries on this model. DB::table(), joined tables, insert(),
 * upsert(), and the "unique" and "exists" rules need CurrentTenant::id(). Laravel
 * runs updateOrInsert() and truncate() without scopes, so use updateOrCreate() and
 * delete() instead.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            $query->where($query->qualifyColumn('tenant_id'), app(CurrentTenant::class)->id());
        });

        static::creating(function (Model $record): void {
            $record->setAttribute('tenant_id', app(CurrentTenant::class)->id());
        });

        static::saving(function (Model $record): void {
            self::ensureCurrentTenant($record);
        });

        static::deleting(function (Model $record): void {
            self::ensureCurrentTenant($record);
        });
    }

    /**
     * Refuse a record that was loaded in another tenant, or that is being moved to one.
     */
    private static function ensureCurrentTenant(Model $record): void
    {
        foreach ([$record->getRawOriginal('tenant_id'), $record->getAttributes()['tenant_id'] ?? null] as $tenantId) {
            if ($tenantId !== null && (string) $tenantId !== (string) app(CurrentTenant::class)->id()) {
                throw new LogicException(sprintf('This %s belongs to another tenant.', class_basename($record)));
            }
        }
    }
}
