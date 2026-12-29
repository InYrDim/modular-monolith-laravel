<?php

namespace Modules\Identity\Support;

use Laravel\Fortify\Features;

/**
 * Decides whether people can create an account without an invitation.
 */
class Registration
{
    public function __construct(private readonly AccessRules $rules) {}

    /**
     * Closed in a product with tenants, because nobody could say which tenant a new user belongs to.
     */
    public function isOpen(): bool
    {
        return Features::enabled(Features::registration()) && ! $this->rules->hasTenants();
    }
}
