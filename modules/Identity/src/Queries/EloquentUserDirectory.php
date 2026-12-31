<?php

namespace Modules\Identity\Queries;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Contracts\CurrentTenant;
use Modules\Identity\Contracts\Dto\UserSummary;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Models\User;

class EloquentUserDirectory implements UserDirectory
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * @param  list<int>  $ids
     * @return array<int, UserSummary>
     */
    public function summaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids)
            ->whereHas('memberships', fn (Builder $query) => $query->where('tenant_id', $this->tenant->id()))
            ->get()
            ->mapWithKeys(fn (User $user): array => [
                $user->id => new UserSummary($user->id, $user->name, $user->email),
            ])
            ->all();
    }
}
