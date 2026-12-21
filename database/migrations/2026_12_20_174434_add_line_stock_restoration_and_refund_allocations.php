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
        Schema::table('ligne_commandes', function (Blueprint $table): void {
            $table->unsignedInteger('stock_restored_quantity')->default(0);
        });

        Schema::create('stripe_refund_stock_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stripe_financial_record_id')
                ->constrained('stripe_financial_records')
                ->restrictOnDelete();
            $table->foreignId('ligne_commande_id')
                ->constrained('ligne_commandes')
                ->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('gross_cents');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('evidence');
            $table->timestamp('stock_restored_at');
            $table->timestamps();

            $table->unique(['stripe_financial_record_id', 'ligne_commande_id']);
            $table->index(['ligne_commande_id', 'stock_restored_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            Schema::hasTable('stripe_refund_stock_allocations')
            && \Illuminate\Support\Facades\DB::table('stripe_refund_stock_allocations')->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to delete the audited Stripe refund stock allocation history.'
            );
        }

        if (
            Schema::hasColumn('ligne_commandes', 'stock_restored_quantity')
            && \Illuminate\Support\Facades\DB::table('ligne_commandes')
                ->where('stock_restored_quantity', '>', 0)
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to delete stock restoration quantities from order line history.'
            );
        }

        Schema::dropIfExists('stripe_refund_stock_allocations');
        Schema::table('ligne_commandes', function (Blueprint $table): void {
            $table->dropColumn('stock_restored_quantity');
        });
    }
};
