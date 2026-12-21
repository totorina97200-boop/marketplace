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
            $table->string('stripe_payout_classification', 20)
                ->default('unverified')
                ->after('stripe_account_status');
            $table->text('stripe_payout_classification_evidence')->nullable()
                ->after('stripe_payout_classification');
            $table->foreignId('stripe_payout_classified_by')->nullable()
                ->constrained('users')
                ->nullOnDelete()
                ->after('stripe_payout_classification_evidence');
            $table->timestamp('stripe_payout_classified_at')->nullable()
                ->after('stripe_payout_classified_by');
        });

        Schema::create('stripe_payout_classification_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('boutique_id')->constrained('boutiques')->restrictOnDelete();
            $table->string('classification', 20);
            $table->text('evidence');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['boutique_id', 'created_at']);
        });

        Schema::create('stripe_balance_transactions', function (Blueprint $table): void {
            $table->id();
            $table->char('source_reference', 64)->unique();
            $table->string('stripe_source_type', 32);
            $table->string('stripe_source_id');
            $table->unsignedInteger('source_sequence')->default(0);
            $table->foreignId('commande_id')->constrained('commandes')->restrictOnDelete();
            $table->foreignId('paiement_boutique_id')->nullable()
                ->constrained('paiements_boutiques')
                ->restrictOnDelete();
            $table->foreignId('stripe_financial_record_id')->nullable()
                ->constrained('stripe_financial_records')
                ->restrictOnDelete();
            $table->string('stripe_balance_transaction_id')->nullable()->unique();
            $table->string('stripe_event_id')->nullable()->index();
            $table->unsignedBigInteger('stripe_event_created')->nullable();
            $table->bigInteger('amount_cents')->nullable();
            $table->bigInteger('fee_cents')->nullable();
            $table->bigInteger('net_cents')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('balance_status', 20)->nullable();
            $table->string('balance_type', 48)->nullable();
            $table->string('reporting_category', 48)->nullable();
            $table->json('fee_details')->nullable();
            $table->string('sync_status', 24)->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['commande_id', 'sync_status']);
            $table->index(['paiement_boutique_id', 'sync_status']);
            $table->index(['stripe_source_type', 'stripe_source_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Stripe payout classifications and financial reconciliation records are audit history and cannot be removed.'
        );
    }
};
