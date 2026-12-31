<?php

use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

it('only returns members of the current tenant', function () {
    $this->useTenantsShape();
    [$acme, $globex] = Tenant::factory()->count(2)->create();
    $member = User::factory()->memberOf($acme)->create();
    $outsider = User::factory()->memberOf($globex)->create();

    $this->workIn($acme);

    expect(app(UserDirectory::class)->summaries([$member->id, $outsider->id]))
        ->toHaveKeys([$member->id])
        ->toHaveCount(1);
});

it('leaves out an account without access in a product for one organization', function () {
    $this->useSingleShape();
    $member = User::factory()->create();
    $removed = User::factory()->withoutRole()->create();

    expect(app(UserDirectory::class)->summaries([$member->id, $removed->id]))
        ->toHaveKeys([$member->id])
        ->toHaveCount(1);
});
