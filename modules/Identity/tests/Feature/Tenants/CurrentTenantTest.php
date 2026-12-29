<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\Membership;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\TenantEntry;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TenantContext;
use Modules\Identity\Support\TenantSelection;

beforeEach(function () {
    $this->useTenantsShape();
    $this->acme = Tenant::factory()->create(['name' => 'Acme']);
    $this->globex = Tenant::factory()->create(['name' => 'Globex']);
});

test('someone who belongs to one tenant is in it after login', function () {
    $user = User::factory()->memberOf($this->acme)->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenancy.current', ['id' => $this->acme->id, 'name' => 'Acme'])
            ->where('tenancy.others', []));
});

test('someone who belongs to several tenants chooses one and can switch', function () {
    $suspended = Tenant::factory()->create(['name' => 'Initech', 'suspended_at' => now()]);
    $user = User::factory()->memberOf($this->acme, $this->globex, $suspended)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('tenants.choose'));
    $this->get(route('access.none'))->assertRedirect(route('dashboard'));
    $this->get(route('tenants.choose'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/choose-tenant')
            ->where('tenants', [
                ['id' => $this->acme->id, 'name' => 'Acme', 'isSuspended' => false],
                ['id' => $this->globex->id, 'name' => 'Globex', 'isSuspended' => false],
                ['id' => $suspended->id, 'name' => 'Initech', 'isSuspended' => true],
            ]));

    $this->post(route('tenants.enter', $this->acme))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenancy.current.name', 'Acme')
            ->where('tenancy.others', [['id' => $this->globex->id, 'name' => 'Globex']]));

    $this->post(route('tenants.enter', $this->globex))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('tenancy.current.name', 'Globex'));

    $this->post(route('tenants.enter', $suspended))->assertForbidden();
    expect(TenantEntry::query()->exists())->toBeFalse();
});

test('someone without a choice is sent on from the page to choose', function (Closure $user) {
    $this->actingAs($user())->get(route('tenants.choose'))->assertRedirect(route('dashboard'));
})->with([
    'no tenant' => fn () => User::factory()->withoutRole()->create(),
    'one tenant' => fn () => User::factory()->create(),
    'superadmin' => fn () => User::factory()->superadmin()->memberOf(...Tenant::query()->get())->create(),
]);

test('someone who belongs to no tenant is told so', function () {
    $this->actingAs(User::factory()->withoutRole()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('access.none'));

    $this->get(route('access.none'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/no-access')->where('suspendedTenant', null));
    $this->get(route('profile.edit'))->assertOk();
});

test('nobody can enter a tenant they do not belong to', function () {
    $user = User::factory()->memberOf($this->acme)->create();

    $this->actingAs($user)->post(route('tenants.enter', $this->globex))->assertNotFound();
    $this->post(route('tenants.enter', 999))->assertNotFound();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('tenancy.current.name', 'Acme'));
});

test('a chosen tenant counts only as long as the user belongs to it', function () {
    $user = User::factory()->memberOf($this->acme, $this->globex)->create();
    $this->actingAs($user)->post(route('tenants.enter', $this->acme));

    Membership::query()->where('user_id', $user->id)->where('tenant_id', $this->acme->id)->sole()->delete();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('tenancy.current.name', 'Globex'));
});

test('a role counts only in its own tenant', function () {
    $user = User::factory()->memberOf($this->acme, $this->globex)->create();
    Membership::query()->where('user_id', $user->id)->where('tenant_id', $this->acme->id)->sole()->update(['role' => 'admin']);

    $this->actingAs($user)->post(route('tenants.enter', $this->acme));
    $this->get(route('users.index'))->assertOk();

    $this->post(route('tenants.enter', $this->globex));
    $this->get(route('users.index'))->assertForbidden();
});

test('members and invitations of another tenant do not exist for an admin', function () {
    $admin = User::factory()->withRole('admin')->memberOf($this->acme)->create(['name' => 'Ada']);
    $stranger = User::factory()->memberOf($this->globex)->create()->memberships()->sole();
    $invitation = Invitation::factory()->for($this->globex)->create();
    $this->actingAs($admin);

    $this->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ada')
            ->where('invitations', [])
            ->where('superadmins', null));

    $this->patch(route('users.update', $stranger), ['role' => 'admin'])->assertNotFound();
    $this->delete(route('users.destroy', $stranger))->assertNotFound();
    $this->post(route('invitations.resend', $invitation))->assertNotFound();
    $this->delete(route('invitations.destroy', $invitation))->assertNotFound();

    expect($stranger->refresh()->role)->toBe('member')
        ->and($invitation->exists())->toBeTrue();
});

test('each tenant keeps its own last admin', function () {
    $admin = User::factory()->withRole('admin')->memberOf($this->acme)->create();
    User::factory()->withRole('admin')->memberOf($this->globex)->create();

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->delete(route('users.destroy', $admin->memberships()->sole()))
        ->assertSessionHasErrors('member');

    expect($admin->memberships()->exists())->toBeTrue();
});

test('a superadmin outside the tenants is sent to the list', function () {
    $superadmin = User::factory()->superadmin()->memberOf($this->acme)->create();

    $this->actingAs($superadmin)->get(route('dashboard'))->assertRedirect(route('tenants.index'));
    $this->get(route('users.index'))->assertRedirect(route('tenants.index'));
    $this->get(route('access.none'))->assertRedirect(route('dashboard'));
    $this->get(route('tenants.index'))->assertOk();
    $this->get(route('profile.edit'))->assertOk();
});

test('every time a superadmin enters a tenant is recorded', function () {
    $this->freezeSecond();
    $superadmin = User::factory()->superadmin()->withoutRole()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    $this->actingAs($superadmin)->post(route('tenants.enter', $this->acme))->assertRedirect(route('dashboard'));
    $this->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenancy.current.name', 'Acme')
            ->where('auth.can', ['users.view', 'users.manage', 'superadmin'])
            ->where('superadmins', null));

    $this->post(route('tenants.leave'))->assertRedirect(route('tenants.index'));
    $this->get(route('dashboard'))->assertRedirect(route('tenants.index'));

    $this->post(route('tenants.enter', $this->acme));

    $this->get(route('tenants.show', $this->acme))
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 2)
            ->where('entries.data.0.name', 'Ada')
            ->where('entries.data.0.email', 'ada@example.com')
            ->where('entries.data.0.enteredAt', now()->toIso8601String()));
    $this->get(route('tenants.show', $this->globex))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
});

test('the record stays when the account of the superadmin is deleted', function () {
    User::factory()->superadmin()->withoutRole()->create();
    $superadmin = User::factory()->superadmin()->withoutRole()->create(['email' => 'ada@example.com']);
    $this->actingAs($superadmin)->post(route('tenants.enter', $this->acme));

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    $entry = TenantEntry::query()->sole();

    expect($entry->user_id)->toBeNull()
        ->and($entry->user_email)->toBe('ada@example.com');
});

test('a former superadmin loses the tenant they entered', function () {
    $superadmin = User::factory()->superadmin()->withoutRole()->create();
    $this->actingAs($superadmin)->post(route('tenants.enter', $this->acme));

    $superadmin->forceFill(['is_superadmin' => false])->save();

    $this->get(route('dashboard'))->assertRedirect(route('access.none'));
});

test('someone who becomes a superadmin again has to enter the tenant again', function () {
    $superadmin = User::factory()->superadmin()->withoutRole()->create();
    $this->actingAs($superadmin)->post(route('tenants.enter', $this->acme));

    $superadmin->forceFill(['is_superadmin' => false])->save();
    $this->get(route('dashboard'));
    $superadmin->forceFill(['is_superadmin' => true])->save();

    $this->get(route('dashboard'))->assertRedirect(route('tenants.index'));
});

test('a superadmin does not follow another one into a tenant on a shared browser', function () {
    [$first, $second] = User::factory()->count(2)->superadmin()->withoutRole()->create();
    $this->actingAs($first)->post(route('tenants.enter', $this->acme));

    // The session stays, as when the first one deletes their account on another device.
    Auth::forgetGuards();
    session()->forget(Auth::guard('web')->getName());

    $this->post(route('login.store'), ['email' => $second->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($second);

    $this->get(route('dashboard'))->assertRedirect(route('tenants.index'));
});

test('a form that was opened in another tenant is refused', function () {
    $user = User::factory()->withRole('admin')->memberOf($this->acme, $this->globex)->create();
    $member = User::factory()->memberOf($this->globex)->create()->memberships()->sole();
    $this->actingAs($user)->post(route('tenants.enter', $this->globex));

    $openedIn = fn (Tenant $tenant) => $this->withHeader(TenantSelection::HEADER, (string) $tenant->id);

    $openedIn($this->acme)
        ->patch(route('users.update', $member), ['role' => 'viewer'])
        ->assertStatus(303)
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.message', 'Nothing was changed, because you now work in Globex.');
    $openedIn($this->acme)
        ->patchJson(route('users.update', $member), ['role' => 'viewer'])
        ->assertStatus(409);
    expect($member->refresh()->role)->toBe('member');

    $invitation = Invitation::factory()->create(['tenant_id' => $this->acme->id]);
    $openedIn($this->acme)
        ->delete(route('invitations.destroy', $invitation))
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.message', 'Nothing was changed, because you now work in Globex.');

    $openedIn($this->globex)->patch(route('users.update', $member), ['role' => 'viewer']);
    expect($member->refresh()->role)->toBe('viewer');
});

test('a form of a tenant that a superadmin has left is refused with a message', function () {
    $this->actingAs(User::factory()->superadmin()->withoutRole()->create())
        ->withHeader(TenantSelection::HEADER, (string) $this->acme->id)
        ->followingRedirects()
        ->post(route('invitations.store'), ['email' => 'new@example.com', 'role' => 'admin'])
        ->assertInertia(fn (Assert $page) => $page
            ->component('identity/tenants/index')
            ->hasFlash('toast.message', 'Nothing was changed, because you are no longer in that tenant.'));

    expect(Invitation::query()->exists())->toBeFalse();
});

test('another tab moves to the new tenant as a whole page', function () {
    $user = User::factory()->withRole('admin')->memberOf($this->acme, $this->globex)->create();
    $this->actingAs($user)->post(route('tenants.enter', $this->globex));
    $this->get(route('dashboard'));

    $this->withHeaders([TenantSelection::HEADER => (string) $this->acme->id, Header::INERTIA => 'true']);

    // Reloading a part would mix the data of two tenants on one page.
    $this->withHeaders([Header::PARTIAL_COMPONENT => 'identity/users', Header::PARTIAL_ONLY => 'members'])
        ->get(route('users.index'))
        ->assertStatus(409)
        ->assertHeader(Header::LOCATION, route('users.index'));
});

test('a switch clears the pages of the previous tenant from the browser', function () {
    $user = User::factory()->memberOf($this->acme, $this->globex)->create();
    $page = fn (array $headers = []) => $this->get(route('dashboard'), $headers)->inertiaPage();
    $this->actingAs($user)->post(route('tenants.enter', $this->acme));

    expect($page())->toMatchArray(['clearHistory' => true, 'encryptHistory' => true])
        ->and($page())->not->toHaveKey('clearHistory');

    $this->post(route('tenants.enter', $this->globex));
    expect($page())->toHaveKey('clearHistory', true);

    // Another tab, which still shows the previous tenant.
    expect($page([TenantSelection::HEADER => (string) $this->acme->id]))->toHaveKey('clearHistory', true)
        ->and($page([TenantSelection::HEADER => (string) $this->globex->id]))->not->toHaveKey('clearHistory');
});

test('nothing is remembered from the tenant of an earlier request', function () {
    Route::middleware('web')->get('/_test/tenant', fn () => response()->json(app(TenantContext::class)->current()));

    $this->actingAs(User::factory()->memberOf($this->acme)->create())->get('/_test/tenant')->assertContent((string) $this->acme->id);
    $this->actingAs(User::factory()->withoutRole()->create())->get('/_test/tenant')->assertContent('{}');
});
