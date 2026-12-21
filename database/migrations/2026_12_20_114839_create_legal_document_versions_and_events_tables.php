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
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 60)->unique();
            $table->string('slug', 100)->unique();
            $table->string('title', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('legal_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_id')->constrained('legal_documents')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('content')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('effective_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['legal_document_id', 'version_number']);
            $table->index(['status', 'effective_at']);
        });

        Schema::create('legal_document_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_document_version_id')
                ->constrained('legal_document_versions')
                ->restrictOnDelete();
            $table->string('action', 40);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
            $table->index(['legal_document_version_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            DB::table('legal_document_events')->exists()
            || DB::table('legal_document_versions')->exists()
            || DB::table('legal_documents')->exists()
        ) {
            throw new \RuntimeException(
                'Le Centre juridique contient des versions ou un historique; cette migration ne peut pas être annulée sans perte de données.'
            );
        }

        Schema::dropIfExists('legal_document_events');
        Schema::dropIfExists('legal_document_versions');
        Schema::dropIfExists('legal_documents');
    }
};
