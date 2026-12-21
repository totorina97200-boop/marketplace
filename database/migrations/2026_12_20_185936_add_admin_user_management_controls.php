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
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
            $table->string('suspension_reason', 500)->nullable();
        });

        Schema::create('admin_access_locks', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamps();
        });

        DB::table('admin_access_locks')->insert([
            'id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('admin_user_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 50);
            $table->json('changes');
            $table->timestamps();
            $table->index(['subject_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('admin_user_events')->exists()) {
            throw new \RuntimeException(
                'Refusing to delete administrative user history.'
            );
        }

        if (
            DB::table('users')
                ->where('is_active', false)
                ->orWhereNotNull('suspension_reason')
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove user suspension state.'
            );
        }

        Schema::dropIfExists('admin_user_events');
        Schema::dropIfExists('admin_access_locks');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'suspension_reason']);
        });
    }
};
