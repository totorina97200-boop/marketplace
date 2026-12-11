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
        Schema::create('commande_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_id')->constrained()->restrictOnDelete();
            $table->foreignId('facture_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('boutique_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_type', 40);
            $table->string('source', 24)->default('manual');
            $table->string('provider', 80)->nullable();
            $table->string('storage_path');
            $table->string('original_file_name', 255);
            $table->string('mime_type', 120);
            $table->date('document_date')->nullable();
            $table->timestamps();

            $table->index(['commande_id', 'document_type']);
            $table->index(['boutique_id', 'document_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Les documents de commande sont des archives. '
            .'Utilisez une migration corrective pour préserver les documents stockés.'
        );
    }
};
