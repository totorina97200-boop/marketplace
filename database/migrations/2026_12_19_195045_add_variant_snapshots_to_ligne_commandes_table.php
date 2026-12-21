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
        Schema::table('ligne_commandes', function (Blueprint $table) {
            $table->foreignId('produit_variante_id')
                ->nullable()
                ->constrained('produit_variantes')
                ->nullOnDelete();
            $table->string('nom_produit_snapshot')->nullable();
            $table->string('nom_variante_snapshot')->nullable();
            $table->string('sku_variante_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            Schema::hasColumn('ligne_commandes', 'produit_variante_id') &&
            DB::table('ligne_commandes')->whereNotNull('produit_variante_id')->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove variant references from historical order lines.'
            );
        }

        Schema::table('ligne_commandes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('produit_variante_id');
            $table->dropColumn([
                'nom_produit_snapshot',
                'nom_variante_snapshot',
                'sku_variante_snapshot',
            ]);
        });
    }
};
