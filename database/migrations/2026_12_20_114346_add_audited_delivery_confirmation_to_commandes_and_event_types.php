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
        Schema::table('commandes', function (Blueprint $table) {
            $table->foreignId('livraison_confirmee_par_user_id')
                ->nullable()
                ->after('livraison_confirmee_par')
                ->constrained('users')
                ->nullOnDelete();
        });

        DB::table('delivery_event_types')->insertOrIgnore([
            'code' => 'delivery_confirmed',
            'label' => 'Livraison confirmée par l’exploitation',
            'active' => true,
            'package_event' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('delivery_events')->where('stage', 'delivery_confirmed')->exists()) {
            throw new \RuntimeException(
                'La migration ne peut pas être annulée tant que l’historique de confirmation existe.'
            );
        }

        if (DB::table('commandes')->whereNotNull('livraison_confirmee_par_user_id')->exists()) {
            throw new \RuntimeException(
                'La migration ne peut pas être annulée tant que des confirmations admin sont enregistrées.'
            );
        }

        Schema::table('commandes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('livraison_confirmee_par_user_id');
        });
    }
};
