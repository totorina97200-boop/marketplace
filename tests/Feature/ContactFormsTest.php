<?php

namespace Tests\Feature;

use App\Mail\ContactSubmissionReceived;
use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\ContactSubmission;
use App\Models\ContactSubmissionMailEvent;
use App\Models\SiteConfiguration;
use App\Models\SiteContactSetting;
use App\Models\User;
use App\Notifications\MessageReceived;
use App\Notifications\SiteContactSubmitted;
use Database\Seeders\CategorieSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Support\CreatesPublishedLegalDocuments;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContactFormsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(CategorieSeeder::class);
    }

    public function test_only_admin_can_manage_the_public_contact_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'client']);
        $merchant = User::factory()->create(['role' => 'commercant']);

        $this->actingAs($admin)
            ->get(route('admin.contact.index'))
            ->assertOk()
            ->assertSee('Informations affichées publiquement')
            ->assertSee('Messages reçus');

        $this->actingAs($customer)
            ->get(route('admin.contact.index'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->patch(route('admin.contact.update'), [
                'title' => 'Contact non autorisé',
                'instructions' => 'Texte non autorisé',
                'recipient_email' => 'intrus@example.test',
                'company_name' => 'Intrus',
            ])
            ->assertForbidden();

        $this->actingAs($merchant)
            ->get(route('admin.contact.index'))
            ->assertForbidden();

        $this->actingAs($merchant)
            ->patch(route('admin.contact.update'), [
                'title' => 'Contact commerçant',
                'instructions' => 'Texte commerçant',
                'recipient_email' => 'commercant@example.test',
                'company_name' => 'Commerçant',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('site_contact_settings', [
            'title' => 'Contact non autorisé',
        ]);
        $this->assertDatabaseMissing('site_contact_settings', [
            'title' => 'Contact commerçant',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.contact.update'), [
                'company_name' => 'LeGrandMarché Martinique',
                'title' => 'Écrivez à notre équipe',
                'instructions' => 'Nous vous répondrons rapidement.',
                'recipient_email' => 'admin@example.test',
                'phone' => '+596 596 00 00 00',
                'postal_address' => '1 rue du Marché, 97200 Fort-de-France',
                'availability_hours' => 'Du lundi au vendredi, 9 h–17 h',
                'social_links' => [
                    ['label' => 'Instagram', 'url' => 'https://instagram.com/legrandmarche'],
                ],
                'show_email' => '1',
                'show_address' => '1',
                'show_hours' => '1',
                'show_social_links' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('site_contact_settings', [
            'id' => 1,
            'company_name' => 'LeGrandMarché Martinique',
            'title' => 'Écrivez à notre équipe',
            'recipient_email' => 'admin@example.test',
            'show_phone' => false,
        ]);

        $settings = SiteContactSetting::current();
        $this->assertSame([
            ['label' => 'Instagram', 'url' => 'https://instagram.com/legrandmarche'],
        ], $settings->social_links);

        $this->get(route('contact.show'))
            ->assertOk()
            ->assertSee('LeGrandMarché Martinique')
            ->assertSee('Écrivez à notre équipe')
            ->assertSee('Nous vous répondrons rapidement.')
            ->assertSee('admin@example.test')
            ->assertSee('1 rue du Marché, 97200 Fort-de-France')
            ->assertSee('Du lundi au vendredi, 9 h–17 h')
            ->assertSee('href="https://instagram.com/legrandmarche"', false)
            ->assertDontSee('+596 596 00 00 00')
            ->assertSee('href="'.route('contact.show').'"', false);
    }

    public function test_guest_contact_submission_is_persisted_notifies_admin_and_emails_configured_recipient(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        SiteConfiguration::current()->update(['site_name' => 'Marché de démonstration']);
        SiteContactSetting::current()->update([
            'recipient_email' => 'contact@example.test',
        ]);
        Mail::fake();
        Notification::fake();

        $this->get(route('contact.show'))
            ->assertOk()
            ->assertSee('Nom et prénom')
            ->assertSee('Contact');

        $this->post(route('contact.store'), [
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'subject' => 'Question sur une commande',
            'message' => '<script>alert("xss")</script>Bonjour',
            'website' => '',
        ])
            ->assertRedirect(route('contact.show'))
            ->assertSessionHas('success', 'Votre message a bien été transmis à l’administration.');

        $submission = ContactSubmission::query()->firstOrFail();
        $this->assertDatabaseHas('contact_submissions', [
            'id' => $submission->id,
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'recipient_email' => 'contact@example.test',
            'mail_status' => 'sent',
        ]);
        $this->assertNotNull($submission->email_sent_at);
        Notification::assertSentTo($admin, SiteContactSubmitted::class);
        Mail::assertSent(ContactSubmissionReceived::class, function (ContactSubmissionReceived $mail): bool {
            $rendered = $mail->render();

            return $mail->submission->email === 'visiteur@example.test'
                && $mail->envelope()->subject === 'Contact Marché de démonstration : Question sur une commande'
                && str_contains($rendered, '&lt;script&gt;')
                && ! str_contains($rendered, '<script>alert("xss")</script>');
        });

        $this->actingAs($admin)
            ->get(route('admin.contact.index'))
            ->assertOk()
            ->assertSee('Visiteur Exemple')
            ->assertSee('Question sur une commande')
            ->assertSee('Bonjour')
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_public_site_contact_rejects_invalid_email_without_storing_a_submission(): void
    {
        $this->from(route('contact.show'))
            ->post(route('contact.store'), [
                'name' => 'Visiteur Exemple',
                'email' => 'adresse invalide',
                'subject' => 'Une question',
                'message' => 'Bonjour',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('contact_submissions', 0);
    }

    public function test_admin_can_retry_failed_contact_email_once_and_review_attempt_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $submission = ContactSubmission::query()->create([
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'subject' => 'Question',
            'message' => 'Bonjour',
            'recipient_email' => 'support@example.test',
            'mail_status' => 'failed',
            'mail_attempt_count' => 1,
            'mail_last_error' => 'Le fournisseur de courriel n’a pas confirmé la remise.',
        ]);
        $submission->mailEvents()->createMany([
            [
                'status' => 'attempting',
                'recipient_email' => 'support@example.test',
            ],
            [
                'status' => 'failed',
                'recipient_email' => 'support@example.test',
                'error_message' => 'Le fournisseur de courriel n’a pas confirmé la remise.',
            ],
        ]);
        Mail::fake();

        $this->actingAs($admin)
            ->from(route('admin.contact.index'))
            ->post(route('admin.contact.submissions.retry-email', $submission))
            ->assertRedirect(route('admin.contact.index'))
            ->assertSessionHas('success', 'Le courriel a été envoyé.');

        $this->assertSame('sent', $submission->fresh()->mail_status);
        $this->assertSame(2, $submission->fresh()->mail_attempt_count);
        $this->assertSame(4, ContactSubmissionMailEvent::query()->count());
        Mail::assertSent(ContactSubmissionReceived::class);

        $this->actingAs($admin)
            ->from(route('admin.contact.index'))
            ->post(route('admin.contact.submissions.retry-email', $submission))
            ->assertRedirect(route('admin.contact.index'))
            ->assertSessionHas('error');

        $this->assertSame(4, ContactSubmissionMailEvent::query()->count());
        $this->assertSame(2, $submission->fresh()->mail_attempt_count);
    }

    public function test_contact_email_failure_is_recorded_without_exposing_provider_details(): void
    {
        SiteContactSetting::current()->update([
            'recipient_email' => 'support@example.test',
        ]);
        Notification::fake();
        Mail::shouldReceive('to')
            ->once()
            ->with('support@example.test')
            ->andThrow(new RuntimeException('private-provider-detail'));

        $this->post(route('contact.store'), [
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'subject' => 'Question',
            'message' => 'Bonjour',
        ])
            ->assertRedirect(route('contact.show'))
            ->assertSessionHas('success', 'Votre message est enregistré dans l’espace d’administration, mais le courriel de notification n’a pas pu être envoyé.');

        $submission = ContactSubmission::query()->sole();
        $this->assertSame('failed', $submission->mail_status);
        $this->assertSame(1, $submission->mail_attempt_count);
        $this->assertStringNotContainsString('private-provider-detail', $submission->mail_last_error);
        $this->assertSame(['failed', 'attempting'], $submission->mailEvents()->pluck('status')->all());
    }

    public function test_non_admin_cannot_replay_failed_contact_email(): void
    {
        $customer = User::factory()->create(['role' => 'client']);
        $submission = ContactSubmission::query()->create([
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'subject' => 'Question',
            'message' => 'Bonjour',
            'recipient_email' => 'support@example.test',
            'mail_status' => 'failed',
            'mail_attempt_count' => 1,
        ]);

        $this->actingAs($customer)
            ->post(route('admin.contact.submissions.retry-email', $submission))
            ->assertForbidden();

        $this->assertSame('failed', $submission->fresh()->mail_status);
        $this->assertDatabaseCount('contact_submission_mail_events', 0);
    }

    public function test_public_site_contact_rejects_honeypot_submissions_without_storing_them(): void
    {
        $this->from(route('contact.show'))
            ->post(route('contact.store'), [
                'name' => 'Robot',
                'email' => 'robot@example.test',
                'subject' => 'Spam',
                'message' => 'Message automatique',
                'website' => 'https://spam.example.test',
            ])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('contact_submissions', 0);
    }

    public function test_admin_contact_page_rejects_non_http_social_links(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.contact.index'))
            ->patch(route('admin.contact.update'), [
                'company_name' => 'LeGrandMarché',
                'title' => 'Contactez-nous',
                'instructions' => 'Nous sommes à votre écoute.',
                'social_links' => [
                    ['label' => 'Lien dangereux', 'url' => 'javascript:alert(1)'],
                ],
            ])
            ->assertSessionHasErrors('social_links.0.url');

        $this->assertDatabaseCount('site_contact_settings', 0);
    }

    public function test_public_site_contact_limits_submission_rate(): void
    {
        User::factory()->create(['role' => 'admin']);
        Notification::fake();

        for ($submissionNumber = 1; $submissionNumber <= 5; $submissionNumber++) {
            $this->post(route('contact.store'), [
                'name' => 'Visiteur Exemple',
                'email' => 'visiteur@example.test',
                'subject' => 'Question '.$submissionNumber,
                'message' => 'Bonjour',
            ])->assertRedirect(route('contact.show'));
        }

        $this->post(route('contact.store'), [
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@example.test',
            'subject' => 'Sixième question',
            'message' => 'Bonjour',
        ])->assertTooManyRequests();

        $this->assertDatabaseCount('contact_submissions', 5);
    }

    public function test_merchant_application_requires_a_structured_shop_address(): void
    {
        $merchantTerms = $this->publishLegalDocument('merchant_terms');
        $merchantApplicant = User::factory()->create();
        $specialty = Categorie::where('nom', 'Bijoux faits main')->firstOrFail();

        $this->actingAs($merchantApplicant)
            ->from(route('commercant.demande'))
            ->post(route('commercant.demande.store'), [
                'nom_boutique' => 'Atelier sans adresse',
                'type_boutique' => 'artisan',
                'categorie_boutique' => 'Artisanat et créations',
                'specialites' => [$specialty->id],
                'merchant_terms_accepted' => '1',
                'merchant_terms_version_id' => $merchantTerms->id,
            ])
            ->assertSessionHasErrors([
                'address_line_1',
                'address_postal_code',
                'address_city',
                'address_country',
            ]);

        $this->assertDatabaseMissing('demande_commercants', [
            'user_id' => $merchantApplicant->id,
        ]);
    }

    public function test_merchant_can_manage_only_own_store_contact_and_address_and_must_opt_in_to_public_address(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $otherMerchant = User::factory()->create(['role' => 'commercant']);
        $boutique = $this->createBoutique($merchant);
        $otherBoutique = $this->createBoutique($otherMerchant);
        $specialty = Categorie::where('nom', 'Bijoux faits main')->firstOrFail();

        $this->actingAs($merchant)
            ->get(route('commercant.boutique.edit'))
            ->assertOk()
            ->assertSee('Adresse de la boutique')
            ->assertSee('Formulaire de contact de la boutique');

        $this->actingAs($merchant)
            ->patch(route('commercant.boutique.update'), $this->storeUpdateData($specialty->id, [
                'address_line_1' => '14 rue des Artisans',
                'address_postal_code' => '97200',
                'address_city' => 'Fort-de-France',
                'address_country' => 'Martinique',
                'contact_title' => 'Une question pour notre atelier ?',
                'contact_instructions' => 'Écris-nous via la messagerie privée.',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('boutiques', [
            'id' => $boutique->id,
            'address_line_1' => '14 rue des Artisans',
            'address_city' => 'Fort-de-France',
            'address_public' => false,
            'contact_title' => 'Une question pour notre atelier ?',
        ]);
        $this->assertDatabaseHas('boutiques', [
            'id' => $otherBoutique->id,
            'address_line_1' => null,
        ]);

        $this->get(route('boutiques.show', $boutique->slug))
            ->assertOk()
            ->assertSee('Une question pour notre atelier ?')
            ->assertSee('Écris-nous via la messagerie privée.')
            ->assertDontSee('14 rue des Artisans');

        $this->actingAs($merchant)
            ->from(route('commercant.boutique.edit'))
            ->patch(route('commercant.boutique.update'), $this->storeUpdateData($specialty->id, [
                'address_line_1' => '',
                'address_postal_code' => '',
                'address_city' => '',
                'address_country' => '',
            ]))
            ->assertSessionHasErrors([
                'address_line_1',
                'address_postal_code',
                'address_city',
                'address_country',
            ]);

        $this->actingAs($merchant)
            ->patch(route('commercant.boutique.update'), $this->storeUpdateData($specialty->id, [
                'address_public' => '1',
                'address_line_1' => '14 rue des Artisans',
                'address_postal_code' => '97200',
                'address_city' => 'Fort-de-France',
                'address_country' => 'Martinique',
                'contact_title' => 'Une question pour notre atelier ?',
                'contact_instructions' => 'Écris-nous via la messagerie privée.',
            ]))
            ->assertRedirect();

        $this->get(route('boutiques.show', $boutique->slug))
            ->assertOk()
            ->assertSee('14 rue des Artisans')
            ->assertSee('97200')
            ->assertSee('Fort-de-France')
            ->assertSee('Martinique');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.boutiques.index'))
            ->assertOk()
            ->assertSee('14 rue des Artisans');
    }

    public function test_store_contact_message_requires_login_and_remains_in_private_messaging(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $customer = User::factory()->create(['role' => 'client']);
        $boutique = $this->createBoutique($merchant);

        $this->get(route('boutiques.show', $boutique->slug))
            ->assertOk()
            ->assertSee('Connecte-toi pour écrire à la boutique.')
            ->assertDontSee('message-boutique', false);

        $this->post(route('boutiques.messages.store', $boutique), ['body' => 'Message invité'])
            ->assertRedirect(route('login'));

        $this->actingAs($customer)
            ->post(route('boutiques.messages.store', $boutique), ['body' => 'Question privée'])
            ->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'sender_id' => $customer->id,
            'body' => 'Question privée',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $merchant->id,
            'type' => MessageReceived::class,
        ]);
    }

    private function createBoutique(User $owner): Boutique
    {
        return Boutique::query()->create([
            'user_id' => $owner->id,
            'nom' => 'Boutique '.Str::random(8),
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
    }

    private function storeUpdateData(int $specialtyId, array $overrides = []): array
    {
        return array_merge([
            'type_boutique' => 'artisan',
            'categorie_boutique' => 'Artisanat et créations',
            'specialites' => [$specialtyId],
            'address_line_1' => '1 rue du Commerce',
            'address_postal_code' => '97200',
            'address_city' => 'Fort-de-France',
            'address_country' => 'Martinique',
        ], $overrides);
    }
}
