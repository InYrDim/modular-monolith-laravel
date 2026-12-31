<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Billing\Models\Invoice;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->useTenantsShape();
});

it('lists only the invoices of the current tenant', function () {
    [$acme, $globex] = Tenant::factory()->count(2)->create();
    $viewer = User::factory()->memberOf($acme)->create();

    $this->workIn($acme);
    Invoice::factory()->forUser($viewer->id)->create(['number' => 'INV-ACME']);
    $this->workIn($globex);
    Invoice::factory()->forUser($viewer->id)->create(['number' => 'INV-GLOBEX']);

    $this->actingAs($viewer)
        ->get(route('billing.invoices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)
            ->where('invoices.0.number', 'INV-ACME'));
});

it('lets two tenants use the same invoice number, but not one tenant twice', function () {
    [$acme, $globex] = Tenant::factory()->count(2)->create();

    $this->workIn($acme);
    Invoice::factory()->forUser(1)->create(['number' => 'INV-000001']);
    $this->workIn($globex);
    Invoice::factory()->forUser(1)->create(['number' => 'INV-000001']);

    expect(fn () => Invoice::factory()->forUser(1)->create(['number' => 'INV-000001']))
        ->toThrow(UniqueConstraintViolationException::class);
});
