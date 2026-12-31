<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\BelongsToTenant;
use Symfony\Component\Finder\Finder;

/**
 * Tables of business modules that all tenants share, such as a list of countries.
 *
 * Add a table here only when none of its rows belongs to a customer.
 */
const SHARED_TABLES = [];

/**
 * Get the tables that the migrations in a directory create.
 *
 * @return list<string>
 */
function createdTables(string $directory): array
{
    $tables = [];

    foreach (Finder::create()->files()->in($directory)->name('*.php') as $migration) {
        preg_match_all('/Schema::create(?:IfNotExists)?\(\s*[\'"]([^\'"]+)[\'"]/', $migration->getContents(), $matches);

        $tables = [...$tables, ...$matches[1]];
    }

    return $tables;
}

/**
 * Get the tables that all tenants would share by mistake.
 *
 * @param  list<string>  $tables
 * @return list<string>
 */
function tablesWithoutTenant(array $tables): array
{
    return array_values(array_filter(
        array_diff($tables, SHARED_TABLES),
        fn (string $table): bool => ! Schema::hasColumn($table, 'tenant_id'),
    ));
}

/**
 * Get the models that would find the records of every tenant.
 *
 * @param  list<class-string<Model>>  $models
 * @return list<class-string<Model>>
 */
function modelsWithoutTenant(array $models): array
{
    return array_values(array_filter($models, fn (string $model): bool => ! in_array(BelongsToTenant::class, class_uses_recursive($model), true)
        && ! in_array((new $model)->getTable(), SHARED_TABLES, true)));
}

/**
 * Get the directories of every module except Identity, which decides about tenants itself.
 *
 * @return list<string>
 */
function businessModules(): array
{
    return array_values(array_filter(
        File::directories(base_path('modules')),
        fn (string $directory): bool => basename($directory) !== 'Identity',
    ));
}

test('every table of a business module belongs to a tenant', function () {
    $tables = [];

    foreach (businessModules() as $module) {
        if (is_dir("{$module}/database/migrations")) {
            $tables = [...$tables, ...createdTables("{$module}/database/migrations")];
        }
    }

    expect(tablesWithoutTenant($tables))->toBe([], 'Add "tenant_id" to these tables, or list them in SHARED_TABLES.');
})->skip(fn () => ! config('access.tenants'), 'Only for a product with tenants.');

test('every model of a business module belongs to a tenant', function () {
    $models = [];

    foreach (businessModules() as $module) {
        if (! is_dir("{$module}/src/Models")) {
            continue;
        }

        foreach (Finder::create()->files()->in("{$module}/src/Models")->name('*.php') as $file) {
            $class = 'Modules\\'.basename($module).'\\Models\\'.Str::of($file->getRelativePathname())->before('.php')->replace(['/', '\\'], '\\');

            if (is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $models[] = $class;
            }
        }
    }

    expect(modelsWithoutTenant($models))->toBe([], 'Use BelongsToTenant in these models, or list their table in SHARED_TABLES.');
})->skip(fn () => ! config('access.tenants'), 'Only for a product with tenants.');

test('the check finds a table and a model that all tenants would share', function () {
    $directory = sys_get_temp_dir().'/tenant-columns-'.Str::random(16);
    File::makeDirectory($directory);
    File::put($directory.'/create_tables.php', "Schema::create('separate_things', ...); Schema::create('mixed_things', ...);");

    foreach (['separate_things' => true, 'mixed_things' => false] as $name => $hasTenant) {
        Schema::create($name, function (Blueprint $table) use ($hasTenant) {
            $table->id();
            $hasTenant && $table->unsignedBigInteger('tenant_id');
        });
    }

    $separate = new class extends Model
    {
        use BelongsToTenant;
    };
    $mixed = new class extends Model {};

    try {
        expect($tables = createdTables($directory))->toBe(['separate_things', 'mixed_things'])
            ->and(tablesWithoutTenant($tables))->toBe(['mixed_things'])
            ->and(modelsWithoutTenant([$separate::class, $mixed::class]))->toBe([$mixed::class]);
    } finally {
        Schema::drop('separate_things');
        Schema::drop('mixed_things');
        File::deleteDirectory($directory);
    }
});
