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
        Schema::create('facturation_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('commercial_name', 150)->nullable();
            $table->string('legal_name', 180)->nullable();
            $table->text('professional_address')->nullable();
            $table->string('legal_identifier', 120)->nullable();
            $table->string('vat_number', 80)->nullable();
            $table->string('tax_regime', 120)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->text('legal_notices')->nullable();
            $table->decimal('platform_fee_percent', 5, 2)->default(10);
            $table->timestamps();
        });

        DB::table('facturation_settings')->insert([
            'id' => 1,
            'commercial_name' => 'Le Grand Marché',
            'platform_fee_percent' => config('services.stripe.platform_fee_percent', 10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException(
            'La configuration légale et les taux de commission sont persistants. '
            .'Utilisez une migration corrective pour préserver les réglages.'
        );
    }
};
