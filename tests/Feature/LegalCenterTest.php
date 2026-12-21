<?php

namespace Tests\Feature;

use App\Models\CookieConsent;
use App\Models\DataSubjectRequest;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\SiteConfiguration;
use App\Models\SiteConfigurationEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
    }

    public function test_admin_can_create_preview_and_publish_a_version_without_exposing_html(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $content = '<script>alert("untrusted")</script>'.PHP_EOL.'Text source fourni par l’équipe.';

        $this->actingAs($admin)
            ->post(route('admin.legal.documents.store'), [
                'document_type' => 'privacy_policy',
                'slug' => 'politique-test',
                'title' => 'Titre fourni en test',
                'content' => $content,
            ])
            ->assertRedirect();

        $document = LegalDocument::query()->where('slug', 'politique-test')->firstOrFail();
        $version = $document->versions()->firstOrFail();
        $this->assertSame('draft', $version->status);

        $this->actingAs($admin)
            ->get(route('admin.legal.versions.preview', $version))
            ->assertOk()
            ->assertSee('<script>alert("untrusted")</script>');

        $this->get(route('legal.show', $document->slug))
            ->assertNotFound();

        $profileResponse = $this->actingAs($admin)
            ->patch(route('admin.legal.profile.update'), $this->legalProfilePayload());
        $profileResponse->assertRedirect()->assertSessionHasNoErrors();

        $effectiveAt = now()->addMinutes(3);
        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => $effectiveAt->format('Y-m-d\TH:i'),
                'human_review_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $version->refresh();
        $this->assertSame('published', $version->status);
        $this->assertNotNull($version->effective_at);
        $this->assertNotNull($version->published_by);
        $publishEvent = $version->events()->where('action', 'published')->firstOrFail();
        $this->assertTrue($publishEvent->metadata['human_review_confirmed']);
        $this->assertDatabaseHas('legal_document_events', [
            'legal_document_version_id' => $version->id,
            'action' => 'published',
            'actor_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.update', $version), [
                'content' => 'Tentative de modification interdite après publication.',
            ])
            ->assertSessionHasErrors('version');
        $this->assertSame($content, $version->fresh()->content);

        $this->travelTo($effectiveAt->copy()->addMinute());
        $this->get(route('legal.show', $document->slug))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("untrusted")</script>', false);
        $this->get(route('legal.index'))
            ->assertOk()
            ->assertSee($document->title);
    }

    public function test_admin_navigation_exposes_legal_management_and_non_admin_cannot_update_legal_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Gestion juridique')
            ->assertSee(route('admin.legal.index'), false);

        $customer = User::factory()->create(['role' => 'client']);
        $this->actingAs($customer)
            ->patch(route('admin.legal.profile.update'), $this->legalProfilePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('site_configuration_events', 0);
    }

    public function test_admin_can_edit_a_draft_and_the_revision_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $document = LegalDocument::create([
            'document_type' => 'payment_commissions',
            'slug' => 'payment-commission-draft',
            'title' => 'Paiements et commissions',
            'created_by' => $admin->id,
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'content' => 'Premier brouillon.',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.update', $version), [
                'content' => 'Brouillon corrigé par l’administrateur.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $version->refresh();
        $event = $version->events()->where('action', 'draft_updated')->firstOrFail();
        $this->assertSame('Brouillon corrigé par l’administrateur.', $version->content);
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame(
            hash('sha256', $version->content),
            $event->metadata['content_sha256']
        );
        $this->get(route('legal.show', $document->slug))->assertNotFound();
    }

    public function test_partial_legal_profile_is_saved_unverified_and_blocks_publication_until_confirmed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $document = LegalDocument::create([
            'document_type' => 'legal_notice',
            'slug' => 'notice-profile-gate',
            'title' => 'Notice de test',
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'content' => 'Contenu de test uniquement.',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.legal.profile.update'), [
                'legal_entity_name' => 'Valeur de test à chiffrer',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = SiteConfiguration::query()->findOrFail(1);
        $this->assertSame('Valeur de test à chiffrer', $settings->legal_entity_name);
        $this->assertNull($settings->legal_profile_verified_at);
        $this->assertNotSame(
            'Valeur de test à chiffrer',
            $settings->getRawOriginal('legal_entity_name')
        );

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => now()->addMinutes(3)->format('Y-m-d\TH:i'),
                'human_review_confirmed' => '1',
            ])
            ->assertSessionHasErrors('legal_profile');
        $this->assertSame('draft', $version->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.legal.profile.update'), $this->legalProfilePayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings->refresh();
        $this->assertNotNull($settings->legal_profile_verified_at);
        $this->assertSame($admin->id, $settings->legal_profile_verified_by);
        $event = SiteConfigurationEvent::query()->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertContains('legal_profile_verification', $event->changed_fields);
        $this->assertStringNotContainsString('Valeur de test à chiffrer', json_encode($event->snapshot));

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => now()->subMinute()->format('Y-m-d\TH:i'),
                'human_review_confirmed' => '1',
            ])
            ->assertSessionHasErrors('effective_at');

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => now()->addMinutes(3)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('human_review_confirmed');

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => now()->addMinutes(3)->format('Y-m-d\TH:i'),
                'human_review_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('published', $version->fresh()->status);
    }

    public function test_public_footers_link_only_to_published_and_effective_documents(): void
    {
        $published = LegalDocument::create([
            'document_type' => 'delivery_policy',
            'slug' => 'published-delivery',
            'title' => 'Livraison publiée de test',
        ]);
        $published->versions()->create([
            'version_number' => 1,
            'content' => 'Fixture seulement.',
            'status' => 'published',
            'effective_at' => now()->subMinute(),
            'published_at' => now()->subMinute(),
        ]);

        $draft = LegalDocument::create([
            'document_type' => 'payment_commissions',
            'slug' => 'draft-payments',
            'title' => 'Paiements brouillon privé',
        ]);
        $draft->versions()->create([
            'version_number' => 1,
            'content' => 'Brouillon privé.',
            'status' => 'draft',
        ]);

        $future = LegalDocument::create([
            'document_type' => 'returns_policy',
            'slug' => 'future-returns',
            'title' => 'Retours futurs privés',
        ]);
        $future->versions()->create([
            'version_number' => 1,
            'content' => 'Pas encore applicable.',
            'status' => 'published',
            'effective_at' => now()->addDay(),
            'published_at' => now(),
        ]);

        $this->get(route('accueil'))
            ->assertOk()
            ->assertSee('class="footer-legal-links"', false)
            ->assertSee('href="'.route('legal.index').'"', false)
            ->assertSee('href="'.route('legal.data-requests.create').'"', false)
            ->assertSee('href="'.route('preferences.cookies').'"', false)
            ->assertSee(route('legal.show', $published->slug), false)
            ->assertSee($published->title)
            ->assertDontSee($draft->title)
            ->assertDontSee($future->title);
        $this->get('/register')
            ->assertOk()
            ->assertSee('class="ma-footer-links', false)
            ->assertSee(route('legal.show', $published->slug), false)
            ->assertDontSee($draft->title);
        $this->get(route('legal.index'))
            ->assertOk()
            ->assertSee('class="ma-footer-links"', false)
            ->assertSee('href="'.route('legal.data-requests.create').'"', false)
            ->assertSee('href="'.route('preferences.cookies').'"', false)
            ->assertSee($published->title)
            ->assertDontSee($draft->title)
            ->assertDontSee($future->title);
        $this->get(route('legal.show', $future->slug))->assertNotFound();
        $this->get(route('legal.versions.show', [
            'slug' => $draft->slug,
            'version' => 1,
        ]))->assertNotFound();
    }

    public function test_future_published_version_is_not_public_or_current_for_acceptance(): void
    {
        $document = LegalDocument::create([
            'document_type' => 'terms_of_sale',
            'slug' => 'future-terms',
            'title' => 'Test future',
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'content' => 'Test fixture only.',
            'status' => 'published',
            'effective_at' => now()->addDay(),
            'published_at' => now(),
        ]);

        $this->get(route('legal.show', $document->slug))->assertNotFound();
        $this->get(route('legal.index'))->assertOk()->assertDontSee($document->title);
        $this->assertDatabaseHas('legal_document_versions', [
            'id' => $version->id,
            'status' => 'published',
        ]);
    }

    public function test_current_published_version_cannot_be_archived_before_a_replacement_applies(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $document = LegalDocument::create([
            'document_type' => 'legal_notice',
            'slug' => 'notice-test',
            'title' => 'Titre de test',
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'content' => 'Test fixture only.',
            'status' => 'published',
            'effective_at' => now()->subDay(),
            'published_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.archive', $version))
            ->assertSessionHasErrors('version');

        $this->assertSame('published', $version->fresh()->status);
        $this->assertDatabaseMissing('legal_document_events', [
            'legal_document_version_id' => $version->id,
            'action' => 'archived',
        ]);
    }

    public function test_admin_can_archive_a_superseded_version_without_deleting_its_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $document = LegalDocument::create([
            'document_type' => 'cookies_policy',
            'slug' => 'cookie-history',
            'title' => 'Politique cookies de test',
        ]);
        $oldVersion = $document->versions()->create([
            'version_number' => 1,
            'content' => 'Ancienne version de test.',
            'status' => 'published',
            'effective_at' => now()->subDay(),
            'published_at' => now()->subDay(),
            'published_by' => $admin->id,
        ]);
        $document->versions()->create([
            'version_number' => 2,
            'content' => 'Version de remplacement de test.',
            'status' => 'published',
            'effective_at' => now(),
            'published_at' => now(),
            'published_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.archive', $oldVersion))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('archived', $oldVersion->fresh()->status);
        $this->assertDatabaseHas('legal_document_events', [
            'legal_document_version_id' => $oldVersion->id,
            'action' => 'archived',
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('legal_document_versions', [
            'id' => $oldVersion->id,
            'content' => 'Ancienne version de test.',
        ]);
    }

    public function test_non_admin_cannot_access_legal_management(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);

        $this->actingAs($merchant)
            ->get(route('admin.legal.index'))
            ->assertForbidden();
    }

    public function test_cookie_refusal_is_saved_as_anonymous_choice_and_sets_a_protected_cookie(): void
    {
        $this->from(route('legal.index'))
            ->post(route('cookie-consent.store'), [
                'choice' => 'reject_optional',
            ])
            ->assertRedirect(route('legal.index'))
            ->assertCookie('cookie_consent_id');

        $consent = CookieConsent::query()->firstOrFail();
        $this->assertNull($consent->user_id);
        $this->assertSame('reject_optional', $consent->decision);
        $this->assertSame([
            'essential' => true,
            'analytics' => false,
            'marketing' => false,
        ], $consent->preferences);
    }

    public function test_cookie_accept_all_records_each_optional_category_as_granted(): void
    {
        $this->post(route('cookie-consent.store'), [
            'choice' => 'accept_all',
        ])->assertRedirect();

        $consent = CookieConsent::query()->firstOrFail();
        $this->assertSame([
            'essential' => true,
            'analytics' => true,
            'marketing' => true,
        ], $consent->preferences);
    }

    public function test_cookie_customization_records_each_optional_category_independently(): void
    {
        $this->post(route('cookie-consent.store'), [
            'choice' => 'customize',
            'analytics' => '1',
            'marketing' => '0',
        ])->assertRedirect();

        $consent = CookieConsent::query()->firstOrFail();
        $this->assertSame(true, $consent->preferences['analytics']);
        $this->assertSame(false, $consent->preferences['marketing']);
    }

    public function test_marketing_preference_is_a_separate_auditable_choice(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('preferences.marketing-consent.update'), [
                'granted' => '0',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('marketing_consents', [
            'user_id' => $user->id,
            'granted' => false,
            'source' => 'account_preferences',
        ]);
    }

    public function test_data_subject_request_is_encrypted_and_admin_status_change_is_audited(): void
    {
        $this->post(route('legal.data-requests.store'), [
            'email' => 'private@example.test',
            'request_type' => 'access',
            'details' => 'Please provide the data associated with my account.',
        ])->assertRedirect(route('legal.data-requests.create'));

        $subjectRequest = DataSubjectRequest::query()->firstOrFail();
        $this->assertSame('private@example.test', $subjectRequest->email);
        $this->assertDatabaseHas('data_subject_request_events', [
            'data_subject_request_id' => $subjectRequest->id,
            'to_status' => 'pending',
        ]);
        $this->assertStringNotContainsString('private@example.test', $subjectRequest->getRawOriginal('email'));

        $merchant = User::factory()->create(['role' => 'commercant']);
        $this->actingAs($merchant)
            ->patch(route('admin.legal.data-requests.update', $subjectRequest), [
                'status' => 'completed',
                'resolution_note' => 'Unauthorized update.',
            ])
            ->assertForbidden();
        $this->assertSame('pending', $subjectRequest->fresh()->status);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->patch(route('admin.legal.data-requests.update', $subjectRequest), [
                'status' => 'completed',
                'resolution_note' => 'Examined and completed by an authorized operator.',
            ])
            ->assertRedirect();

        $subjectRequest->refresh();
        $this->assertSame('completed', $subjectRequest->status);
        $this->assertSame(
            'Examined and completed by an authorized operator.',
            $subjectRequest->resolution_note
        );
        $this->assertDatabaseHas('data_subject_request_events', [
            'data_subject_request_id' => $subjectRequest->id,
            'from_status' => 'pending',
            'to_status' => 'completed',
            'actor_id' => $admin->id,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function legalProfilePayload(): array
    {
        return [
            'legal_entity_name' => 'Entité fictive réservée au test',
            'legal_entity_address' => 'Adresse fictive réservée au test',
            'legal_registration_number' => 'REG-TEST-000',
            'legal_tax_identifier' => 'TAX-TEST-000',
            'legal_mediator_name' => 'Médiateur fictif réservé au test',
            'legal_mediator_contact' => 'Contact fictif réservé au test',
            'legal_hosting_provider' => 'Hébergeur fictif réservé au test',
            'legal_hosting_contact' => 'Contact fictif réservé au test',
            'legal_profile_confirmed' => '1',
        ];
    }
}
