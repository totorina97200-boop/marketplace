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
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_id')->constrained()->restrictOnDelete();
            $table->foreignId('boutique_id')->constrained()->restrictOnDelete();
            $table->string('numero')->nullable()->unique();
            $table->unsignedSmallInteger('sequence_year')->nullable();
            $table->string('status', 40)->default('pending_legal_information');
            $table->json('seller_snapshot')->nullable();
            $table->json('customer_snapshot')->nullable();
            $table->json('line_items')->nullable();
            $table->decimal('items_subtotal', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('currency', 3)->default('eur');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->string('storage_path')->nullable();
            $table->timestamps();

            $table->unique(['commande_id', 'boutique_id']);
            $table->index(['boutique_id', 'status', 'issued_at']);
        });

        Schema::create('facture_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['boutique_id', 'year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Les factures émises sont des archives financières. '
            .'Utilisez une migration corrective pour préserver leur historique.'
        );
    }
};
