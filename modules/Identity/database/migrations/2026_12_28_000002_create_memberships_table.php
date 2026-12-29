<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
        });

        if (! config('access.tenants', false)) {
            $this->addExistingUsers();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }

    /**
     * Keep the access of users who registered before roles existed.
     */
    private function addExistingUsers(): void
    {
        $tenantId = DB::table('tenants')->value('id');

        DB::table('users')->select('id')->chunkById(500, function (Collection $users) use ($tenantId): void {
            DB::table('memberships')->insert($users->map(fn (object $user): array => [
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'role' => config('access.default_role', 'member'),
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });
    }
};
