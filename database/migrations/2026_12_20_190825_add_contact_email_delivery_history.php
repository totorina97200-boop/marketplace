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
        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->unsignedInteger('mail_attempt_count')->default(0);
            $table->text('mail_last_error')->nullable();
        });

        Schema::create('contact_submission_mail_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30);
            $table->string('recipient_email')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['contact_submission_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('contact_submission_mail_events')->exists()) {
            throw new \RuntimeException(
                'Refusing to delete contact email delivery history.'
            );
        }

        if (
            DB::table('contact_submissions')
                ->where('mail_attempt_count', '>', 0)
                ->orWhereNotNull('mail_last_error')
                ->exists()
        ) {
            throw new \RuntimeException(
                'Refusing to remove contact email delivery status.'
            );
        }

        Schema::dropIfExists('contact_submission_mail_events');

        Schema::table('contact_submissions', function (Blueprint $table): void {
            $table->dropColumn(['mail_attempt_count', 'mail_last_error']);
        });
    }
};
