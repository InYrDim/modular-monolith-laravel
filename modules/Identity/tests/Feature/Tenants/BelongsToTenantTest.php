<?php

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Contracts\BelongsToTenant;
use Modules\Identity\Contracts\CurrentTenant;
use Modules\Identity\Models\Tenant;
use Modules\Identity\Models\User;

/**
 * Stands in for the model of a business module, which this template does not have.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $body
 * @property int $likes
 * @property int $shares
 */
class TenantNote extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['likes' => 5, 'shares' => 5];
}

class WriteTenantNote implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        TenantNote::create(['body' => 'from a job']);
    }
}

class TenantNoteWritten extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        TenantNote::create(['body' => 'from a notification']);

        return new MailMessage;
    }
}

beforeEach(function () {
    $this->useTenantsShape();

    // Temporary, because creating a normal table would end the transaction of the test on MySQL.
    Schema::create('tenant_notes', function (Blueprint $table) {
        $table->temporary();
        $table->id();
        $table->unsignedBigInteger('tenant_id');
        $table->string('body');
        $table->integer('likes');
        $table->integer('shares');
    });

    [$this->acme, $this->globex] = Tenant::factory()->count(2)->create();

    $this->workIn($this->globex);
    $this->foreignNote = TenantNote::create(['body' => 'globex']);

    $this->workIn($this->acme);
    $this->note = TenantNote::create(['body' => 'acme']);
});

/**
 * @return array<int, array<int, string>>
 */
function notesPerTenant(): array
{
    return TenantNote::query()
        ->withoutGlobalScopes()
        ->orderBy('id')
        ->get()
        ->groupBy('tenant_id')
        ->map(fn ($notes) => $notes->pluck('body')->all())
        ->all();
}

/**
 * The record as it is in the database, whatever the current tenant is.
 *
 * @return array<string, mixed>
 */
function storedNote(TenantNote $note): array
{
    return TenantNote::query()->withoutGlobalScopes()->findOrFail($note->id)->getAttributes();
}

test('new records are stored under the current tenant', function () {
    expect($this->note->tenant_id)->toBe($this->acme->id)
        ->and($this->foreignNote->tenant_id)->toBe($this->globex->id);
});

test('records of another tenant are not found', function () {
    expect(TenantNote::query()->pluck('body')->all())->toBe(['acme'])
        ->and(TenantNote::query()->where('body', 'acme')->orWhere('body', 'globex')->count())->toBe(1)
        ->and(TenantNote::query()->find($this->foreignNote->id))->toBeNull();
});

test('records of another tenant are not updated or deleted by a query', function () {
    TenantNote::query()->update(['body' => 'changed']);
    TenantNote::query()->whereKey($this->foreignNote->id)->delete();

    expect(notesPerTenant())->toBe([$this->globex->id => ['globex'], $this->acme->id => ['changed']]);
});

test('a record that was loaded in another tenant cannot be changed', function (Closure $change) {
    $stored = storedNote($this->foreignNote);

    expect(fn () => $change($this->foreignNote))->toThrow(LogicException::class, 'belongs to another tenant');

    expect(storedNote($this->foreignNote))->toBe($stored);
})->with([
    'update' => fn (TenantNote $note) => $note->update(['body' => 'changed']),
    'delete' => fn (TenantNote $note) => $note->delete(),
    'increment' => fn (TenantNote $note) => $note->increment('likes'),
    'decrement' => fn (TenantNote $note) => $note->decrement('likes'),
    'increment each' => fn (TenantNote $note) => $note->incrementEach(['likes' => 1, 'shares' => 2]),
    'decrement each' => fn (TenantNote $note) => $note->decrementEach(['likes' => 1, 'shares' => 2]),
    'increment and take over' => fn (TenantNote $note) => $note->increment('likes', 1, ['tenant_id' => app(CurrentTenant::class)->id()]),
]);

test('a record cannot be moved to another tenant while a number is changed', function (Closure $move) {
    $stored = storedNote($this->note);

    expect(fn () => $move($this->note, ['tenant_id' => $this->globex->id]))
        ->toThrow(LogicException::class, 'belongs to another tenant');

    expect(storedNote($this->note))->toBe($stored);
})->with([
    'increment' => fn (TenantNote $note, array $extra) => $note->increment('likes', 1, $extra),
    'decrement' => fn (TenantNote $note, array $extra) => $note->decrement('likes', 1, $extra),
    'increment each' => fn (TenantNote $note, array $extra) => $note->incrementEach(['likes' => 1, 'shares' => 2], $extra),
    'decrement each' => fn (TenantNote $note, array $extra) => $note->decrementEach(['likes' => 1, 'shares' => 2], $extra),
]);

test('the numbers of a record in the current tenant can be changed', function () {
    $this->note->increment('likes', 3, ['body' => 'liked']);
    $this->note->decrement('shares');
    $this->note->incrementEach(['likes' => 1, 'shares' => 2]);
    $this->note->decrementEach(['likes' => 2, 'shares' => 1]);

    expect(storedNote($this->note))->toMatchArray([
        'tenant_id' => $this->acme->id,
        'body' => 'liked',
        'likes' => 7,
        'shares' => 5,
    ]);
});

test('a record cannot be created in or moved to another tenant', function () {
    $foreign = ['tenant_id' => $this->globex->id];

    expect(fn () => TenantNote::create(['body' => 'new', ...$foreign]))->toThrow(LogicException::class)
        ->and(fn () => $this->note->update($foreign))->toThrow(LogicException::class)
        ->and(notesPerTenant())->toBe([$this->globex->id => ['globex'], $this->acme->id => ['acme']]);
});

test('the address of a record in another tenant does not exist', function () {
    Route::middleware(['web', 'auth', 'tenant'])->get('/_test/notes/{note}', fn (TenantNote $note) => $note->body);
    $this->actingAs(User::factory()->memberOf($this->acme)->create());

    $this->get("/_test/notes/{$this->note->id}")->assertContent('acme');
    $this->get("/_test/notes/{$this->foreignNote->id}")->assertNotFound();
});

test('without a current tenant nothing is read or written', function (Closure $use) {
    $this->workIn(null);

    expect($use)->toThrow(LogicException::class, 'There is no current tenant');

    expect(notesPerTenant())->toHaveCount(2);
})->with([
    'read' => fn () => TenantNote::query()->get(),
    'count' => fn () => TenantNote::query()->count(),
    'create' => fn () => TenantNote::create(['body' => 'new']),
    'update' => fn () => TenantNote::query()->update(['body' => 'changed']),
    'ask for the tenant' => fn () => app(CurrentTenant::class)->id(),
]);

test('a request without a tenant fails instead of showing everything', function () {
    Route::middleware(['web'])->get('/_test/notes', fn () => TenantNote::query()->get());

    $this->get('/_test/notes')->assertServerError();
    $this->actingAs(User::factory()->withoutRole()->create())->get('/_test/notes')->assertServerError();
});

test('a command without a tenant fails instead of reading everything', function () {
    $this->workIn(null);
    Artisan::command('test:notes', fn () => TenantNote::query()->count());

    expect(fn () => Artisan::call('test:notes'))->toThrow(LogicException::class);
});

test('a queued job and notification work in the tenant where they were started', function () {
    config(['queue.default' => 'database']);
    Route::middleware(['web', 'auth', 'tenant'])->post('/_test/notes', function () {
        WriteTenantNote::dispatch();
        request()->user()->notify(new TenantNoteWritten);
    });

    $this->actingAs(User::factory()->memberOf($this->acme)->create())->post('/_test/notes')->assertOk();
    $this->actingAs(User::factory()->memberOf($this->globex)->create())->post('/_test/notes')->assertOk();
    expect(notesPerTenant())->toBe([$this->globex->id => ['globex'], $this->acme->id => ['acme']]);

    $this->workIn(null);
    // The worker shares the memory of the whole test run, so its own limit would stop it after one job.
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 0]);

    expect(notesPerTenant())->toBe([
        $this->globex->id => ['globex', 'from a job', 'from a notification'],
        $this->acme->id => ['acme', 'from a job', 'from a notification'],
    ]);
});

test('a queued job that was started outside every tenant fails', function () {
    config(['queue.default' => 'database']);
    $this->workIn(null);
    WriteTenantNote::dispatch();

    // The worker must not reuse the tenant of whatever ran before.
    $this->workIn($this->acme);
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1]);

    $this->assertDatabaseCount('failed_jobs', 1);
    expect(notesPerTenant()[$this->acme->id])->toBe(['acme']);
});

test('the trait also works in a product for one organization', function () {
    $this->useSingleShape();
    Tenant::query()->whereKeyNot($this->acme->id)->delete();
    $this->acme->touch();

    TenantNote::create(['body' => 'new']);

    expect(TenantNote::query()->pluck('body')->all())->toBe(['acme', 'new']);
});
