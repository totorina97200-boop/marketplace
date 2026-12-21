<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('produit_variantes', function (Blueprint $table): void {
            $table->string('supplier_cost_currency', 3)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('produit_variantes')->whereNotNull('supplier_cost_currency')->exists()) {
            throw new \RuntimeException(
                'Refusing to remove supplier cost currency metadata after it has been assigned.'
            );
        }

        Schema::table('produit_variantes', function (Blueprint $table): void {
            $table->dropColumn('supplier_cost_currency');
        });
    }
};
