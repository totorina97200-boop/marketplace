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
        Schema::create('site_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('site_name', 150)->default('Le Grand Marché');
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('maintenance_enabled')->default(false);
            $table->string('maintenance_message', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('site_configuration_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_configuration_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changed_fields');
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['site_configuration_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('site_configuration_events')->exists()) {
            throw new \RuntimeException(
                'Refusing to delete site configuration audit history.'
            );
        }

        if (
            DB::table('site_configurations')
                ->where('site_name', '!=', 'Le Grand Marché')
                ->orWhereNotNull('description')
                ->orWhereNotNull('logo_path')
                ->orWhere('maintenance_enabled', true)
                ->orWhereNotNull('maintenance_message')
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to delete customized site configuration.'
            );
        }

        Schema::dropIfExists('site_configuration_events');
        Schema::dropIfExists('site_configurations');
    }
};
