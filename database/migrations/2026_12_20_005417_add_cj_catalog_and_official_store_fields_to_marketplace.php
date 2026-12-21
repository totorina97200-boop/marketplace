<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('boutiques', function (Blueprint $table): void {
            $table->string('official_cj_key', 32)->nullable()->unique();
        });

        Schema::table('produits', function (Blueprint $table): void {
            $table->string('origine', 20)->nullable()->index();
            $table->string('description_courte', 500)->nullable();
            $table->string('sku_public', 100)->nullable();
            $table->string('variante_publique', 255)->nullable();
            $table->string('couleur_publique', 100)->nullable();
            $table->string('taille_publique', 100)->nullable();
            $table->json('images_publiques')->nullable();
            $table->json('specifications')->nullable();
            $table->decimal('prix_promotionnel', 10, 2)->nullable();
            $table->boolean('mis_en_avant')->default(false);
            $table->string('seo_title', 255)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('cj_product_id', 200)->nullable()->index();
            $table->string('cj_variant_id', 200)->nullable()->unique();
            $table->string('cj_variant_sku', 200)->nullable();
            $table->string('cj_variant_key', 255)->nullable();
            $table->decimal('cj_supplier_price_usd', 10, 2)->nullable();
            $table->decimal('cj_supplier_price_usd_previous', 10, 2)->nullable();
            $table->timestamp('cj_supplier_price_synced_at')->nullable();
            $table->boolean('cj_supplier_price_increased')->default(false);
            $table->text('cj_variant_image_url')->nullable();
            $table->json('cj_images')->nullable();
            $table->json('cj_inventories')->nullable();
            $table->string('cj_delivery_cycle', 50)->nullable();
            $table->boolean('cj_free_shipping')->nullable();
            $table->unsignedInteger('cj_stock')->nullable();
            $table->json('cj_supplier_snapshot')->nullable();
        });

        Schema::create('cj_api_credentials', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('access_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('refresh_token_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cj_product_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('produit_id')->constrained('produits')->restrictOnDelete();
            $table->string('operation', 20);
            $table->string('status', 20);
            $table->string('reason', 60)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('api_code')->nullable();
            $table->decimal('supplier_price_usd', 10, 2)->nullable();
            $table->decimal('previous_supplier_price_usd', 10, 2)->nullable();
            $table->unsignedInteger('stock_before')->nullable();
            $table->unsignedInteger('stock_after')->nullable();
            $table->timestamps();
            $table->index(['produit_id', 'created_at']);
        });

        Schema::create('cj_official_store_classification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->string('action', 24);
            $table->text('evidence');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['boutique_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'CJ credentials, imported catalog records, and official-store classification history are retained audit data. '
            .'Use a forward migration to change this schema.'
        );
    }
};
