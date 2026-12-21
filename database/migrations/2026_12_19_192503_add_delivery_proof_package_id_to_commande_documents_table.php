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
        Schema::table('commande_documents', function (Blueprint $table) {
            $table->foreignId('package_id')
                ->nullable()
                ->constrained('delivery_packages')
                ->nullOnDelete();
            $table->index(['package_id', 'document_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Les associations des preuves de livraison font partie des archives financières. '
            .'Utilisez une migration corrective pour préserver cet historique.'
        );
    }
};
