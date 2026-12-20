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
        Schema::create('produit_variantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
            $table->string('nom');
            $table->string('sku')->nullable()->unique();
            $table->decimal('prix', 10, 2)->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->index(['produit_id', 'actif']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('produit_variantes') && DB::table('produit_variantes')->exists()) {
            throw new \RuntimeException(
                'Refusing to drop product variants that may contain inventory records.'
            );
        }

        Schema::dropIfExists('produit_variantes');
    }
};
