<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produits', function (Blueprint $table): void {
            $table->json('option_groups')->nullable();
            $table->boolean('personnalisation_active')->default(false);
        });

        Schema::table('produit_variantes', function (Blueprint $table): void {
            $table->json('options')->nullable();
            $table->decimal('prix_promotionnel', 10, 2)->nullable();
            $table->string('supplier_variant_id', 191)->nullable();
            $table->decimal('supplier_cost', 10, 2)->nullable();
        });

        Schema::table('ligne_commandes', function (Blueprint $table): void {
            $table->json('options_snapshot')->nullable();
            $table->text('personnalisation_snapshot')->nullable();
        });

        Schema::table('commandes', function (Blueprint $table): void {
            $table->timestamp('stock_restored_at')->nullable();
            $table->string('stock_restored_reason', 40)->nullable();
        });
    }

    public function down(): void
    {
        if (
            Schema::hasTable('ligne_commandes')
            && DB::table('ligne_commandes')
                ->where(function ($query): void {
                    $query->whereNotNull('options_snapshot')
                        ->orWhereNotNull('personnalisation_snapshot');
                })
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove variant option and personalization snapshots with order history.'
            );
        }

        if (
            Schema::hasTable('commandes')
            && DB::table('commandes')
                ->where(function ($query): void {
                    $query->whereNotNull('stock_restored_at')
                        ->orWhereNotNull('stock_restored_reason');
                })
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove stock restoration audit history.'
            );
        }

        if (
            Schema::hasTable('produits')
            && DB::table('produits')
                ->whereNotNull('option_groups')
                ->orWhere('personnalisation_active', true)
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove product option or personalization configuration.'
            );
        }

        if (
            Schema::hasTable('produit_variantes')
            && DB::table('produit_variantes')
                ->where(function ($query): void {
                    $query->whereNotNull('options')
                        ->orWhereNotNull('prix_promotionnel')
                        ->orWhereNotNull('supplier_variant_id')
                        ->orWhereNotNull('supplier_cost');
                })
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove variant options, promotions, or supplier cost data.'
            );
        }

        Schema::table('produits', function (Blueprint $table): void {
            $table->dropColumn(['option_groups', 'personnalisation_active']);
        });

        Schema::table('produit_variantes', function (Blueprint $table): void {
            $table->dropColumn([
                'options',
                'prix_promotionnel',
                'supplier_variant_id',
                'supplier_cost',
            ]);
        });

        Schema::table('ligne_commandes', function (Blueprint $table): void {
            $table->dropColumn(['options_snapshot', 'personnalisation_snapshot']);
        });

        Schema::table('commandes', function (Blueprint $table): void {
            $table->dropColumn(['stock_restored_at', 'stock_restored_reason']);
        });
    }
};
