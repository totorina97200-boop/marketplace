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
        Schema::table('boutiques', function (Blueprint $table) {
            $table->string('legal_name', 180)->nullable();
            $table->string('legal_identifier', 120)->nullable();
            $table->string('vat_number', 80)->nullable();
            $table->string('tax_regime', 120)->nullable();
            $table->text('legal_notices')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'Les informations légales renseignées par les vendeurs doivent être conservées. '
            .'Utilisez une migration corrective pour préserver ces données.'
        );
    }
};
