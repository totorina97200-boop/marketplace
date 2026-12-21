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
        Schema::table('commandes', function (Blueprint $table) {
            $table->string('checkout_idempotency_key', 64)->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            Schema::hasColumn('commandes', 'checkout_idempotency_key') &&
            DB::table('commandes')->whereNotNull('checkout_idempotency_key')->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove checkout idempotency keys from saved orders.'
            );
        }

        Schema::table('commandes', function (Blueprint $table) {
            $table->dropUnique(['checkout_idempotency_key']);
            $table->dropColumn('checkout_idempotency_key');
        });
    }
};
