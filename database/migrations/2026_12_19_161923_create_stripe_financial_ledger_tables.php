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
        Schema::table('paiements_boutiques', function (Blueprint $table) {
            $table->unsignedBigInteger('stripe_transfer_amount_cents')->nullable();
            $table->unsignedBigInteger('stripe_transfer_reversed_cents')->nullable();
        });

        Schema::create('stripe_financial_records', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_object_id')->unique();
            $table->string('stripe_event_id')->index();
            $table->unsignedBigInteger('stripe_event_created');
            $table->string('object_type', 16);
            $table->foreignId('commande_id')->constrained('commandes')->restrictOnDelete();
            $table->string('stripe_payment_intent_id')->index();
            $table->string('stripe_charge_id')->nullable()->index();
            $table->unsignedBigInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('status', 32);
            $table->boolean('manual_reconciliation_required')->default(false);
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['commande_id', 'object_type', 'status']);
        });

        Schema::create('stripe_financial_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stripe_financial_record_id')
                ->constrained('stripe_financial_records')
                ->cascadeOnDelete();
            $table->foreignId('paiement_boutique_id')
                ->constrained('paiements_boutiques')
                ->restrictOnDelete();
            $table->unsignedBigInteger('gross_cents')->default(0);
            $table->unsignedBigInteger('commission_cents')->default(0);
            $table->unsignedBigInteger('net_cents')->default(0);
            $table->unsignedBigInteger('reversal_requested_cents')->nullable();
            $table->unsignedBigInteger('reversed_cents')->default(0);
            $table->string('reversal_status', 24)->default('not_required');
            $table->string('stripe_transfer_reversal_id')->nullable()->unique();
            $table->text('reversal_error')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['stripe_financial_record_id', 'paiement_boutique_id']);
            $table->index(['paiement_boutique_id', 'reversal_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Le ledger financier Stripe contient un historique comptable persistant; '
            .'utilisez une migration corrective pour préserver les données.'
        );
    }
};
