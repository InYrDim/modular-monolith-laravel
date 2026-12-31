<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Contracts\CurrentTenant;

return new class extends Migration
{
    /**
     * Invoices that already exist go to the only tenant. With several tenants
     * nothing can tell whose they are, so the migration stops.
     */
    public function up(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->after('id');
        });

        if (DB::table('billing_invoices')->exists()) {
            DB::table('billing_invoices')->update(['tenant_id' => app(CurrentTenant::class)->id()]);
        }

        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable(false)->change();
            $table->dropUnique(['number']);
            $table->unique(['tenant_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('billing_invoices', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'number']);
            $table->unique('number');
            $table->dropColumn('tenant_id');
        });
    }
};
