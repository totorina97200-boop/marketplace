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
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 80)->unique();
            $table->string('label', 150);
            $table->string('subject', 255);
            $table->text('body');
            $table->timestamps();
        });

        DB::table('email_templates')->insert([
            [
                'template_key' => 'contact_submission_received',
                'label' => 'Message reçu via le formulaire Contact',
                'subject' => 'Contact {{app_name}} : {{subject}}',
                'body' => "Nouveau message de contact\n\nDe : {{sender_name}} ({{sender_email}})\n\nSujet : {{subject}}\n\n{{message}}\n\nRépondez directement à ce courriel pour contacter le visiteur.\n\n— {{app_name}}",
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'template_key' => 'guest_order_confirmation',
                'label' => 'Confirmation de commande client invité',
                'subject' => 'Confirmation de votre commande {{order_number}}',
                'body' => "Bonjour {{first_name}},\n\nVotre paiement de la commande {{order_number}} a été confirmé.\n\nMontant : {{total}} {{currency}}\n\nSuivre la commande : {{tracking_url}}\n\nConservez ce lien personnel pour retrouver les informations de livraison.",
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Schema::create('email_template_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('email_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changed_fields');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['email_template_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('email_template_events')->exists()) {
            throw new \RuntimeException(
                'Refusing to delete email template audit history.'
            );
        }

        $defaults = [
            'contact_submission_received' => [
                'label' => 'Message reçu via le formulaire Contact',
                'subject' => 'Contact {{app_name}} : {{subject}}',
                'body' => "Nouveau message de contact\n\nDe : {{sender_name}} ({{sender_email}})\n\nSujet : {{subject}}\n\n{{message}}\n\nRépondez directement à ce courriel pour contacter le visiteur.\n\n— {{app_name}}",
            ],
            'guest_order_confirmation' => [
                'label' => 'Confirmation de commande client invité',
                'subject' => 'Confirmation de votre commande {{order_number}}',
                'body' => "Bonjour {{first_name}},\n\nVotre paiement de la commande {{order_number}} a été confirmé.\n\nMontant : {{total}} {{currency}}\n\nSuivre la commande : {{tracking_url}}\n\nConservez ce lien personnel pour retrouver les informations de livraison.",
            ],
        ];

        if (DB::table('email_templates')->count() !== count($defaults)) {
            throw new \RuntimeException(
                'Refusing to delete customized email templates.'
            );
        }

        foreach ($defaults as $key => $default) {
            $template = DB::table('email_templates')
                ->where('template_key', $key)
                ->first();

            if (
                $template === null
                || $template->label !== $default['label']
                || $template->subject !== $default['subject']
                || $template->body !== $default['body']
            ) {
                throw new \RuntimeException(
                    'Refusing to delete customized email templates.'
                );
            }
        }

        Schema::dropIfExists('email_template_events');
        Schema::dropIfExists('email_templates');
    }
};
