<?php

namespace Modules\Identity\Contracts;

use LogicException;

/**
 * The tenant that the current request or queued job works for.
 *
 * A model that uses BelongsToTenant is separated by itself. Use this for what the
 * trait does not reach: raw queries, validation rules, cache keys, and file paths.
 */
interface CurrentTenant
{
    /**
     * @throws LogicException when there is no current tenant
     */
    public function id(): int;
}
