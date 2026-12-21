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
        Schema::create('legal_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_version_id')
                ->constrained('legal_document_versions')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('commande_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 40);
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->index(['user_id', 'purpose', 'accepted_at']);
            $table->index(['commande_id', 'purpose']);
        });

        Schema::create('marketing_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('granted');
            $table->string('source', 40);
            $table->timestamp('occurred_at');
            $table->index(['user_id', 'occurred_at']);
        });

        Schema::create('cookie_consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('consent_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('decision', 24);
            $table->json('preferences');
            $table->timestamp('created_at');
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('data_subject_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('email');
            $table->string('request_type', 30);
            $table->text('details');
            $table->string('status', 24)->default('pending');
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('data_subject_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_subject_request_id')
                ->constrained('data_subject_requests')
                ->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->timestamp('created_at');
            $table->index(['data_subject_request_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            DB::table('legal_acceptances')->exists()
            || DB::table('marketing_consents')->exists()
            || DB::table('cookie_consents')->exists()
            || DB::table('data_subject_request_events')->exists()
            || DB::table('data_subject_requests')->exists()
        ) {
            throw new \RuntimeException(
                'Le Centre juridique contient des consentements ou demandes; cette migration ne peut pas être annulée sans perte de données.'
            );
        }

        Schema::dropIfExists('data_subject_request_events');
        Schema::dropIfExists('data_subject_requests');
        Schema::dropIfExists('cookie_consents');
        Schema::dropIfExists('marketing_consents');
        Schema::dropIfExists('legal_acceptances');
    }
};
