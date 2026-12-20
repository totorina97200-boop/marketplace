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
        Schema::create('cj_supplier_order_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ligne_commande_id')
                ->unique()
                ->constrained('ligne_commandes')
                ->restrictOnDelete();
            $table->foreignId('commande_id')
                ->constrained('commandes')
                ->restrictOnDelete();
            $table->foreignId('produit_id')
                ->nullable()
                ->constrained('produits')
                ->restrictOnDelete();
            $table->foreignId('boutique_id')
                ->nullable()
                ->constrained('boutiques')
                ->restrictOnDelete();
            $table->string('cj_product_id', 200)->nullable();
            $table->string('cj_variant_id', 200)->nullable();
            $table->unsignedInteger('quantity');
            $table->string('status', 32)->default('awaiting_admin_review');
            $table->string('block_reason', 100)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['commande_id', 'status']);
        });

        Schema::create('cj_supplier_order_approval_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_id')
                ->constrained('cj_supplier_order_approvals')
                ->restrictOnDelete();
            $table->string('action', 40);
            $table->text('evidence')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['approval_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            Schema::hasTable('cj_supplier_order_approvals') &&
            DB::table('cj_supplier_order_approvals')->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove persisted CJ supplier-order approvals and their audit history.'
            );
        }

        Schema::dropIfExists('cj_supplier_order_approval_events');
        Schema::dropIfExists('cj_supplier_order_approvals');
    }
};
