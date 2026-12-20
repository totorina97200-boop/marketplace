<?php

namespace Tests\Feature;

use App\Models\CookieConsent;
use App\Models\DataSubjectRequest;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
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

        $this->actingAs($admin)
            ->patch(route('admin.legal.versions.publish', $version), [
                'effective_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect();

        $version->refresh();
        $this->assertSame('published', $version->status);
        $this->assertNotNull($version->effective_at);
        $this->assertNotNull($version->published_by);
        $this->assertDatabaseHas('legal_document_events', [
            'legal_document_version_id' => $version->id,
            'action' => 'published',
            'actor_id' => $admin->id,
        ]);

        $this->get(route('legal.show', $document->slug))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("untrusted")</script>', false);
        $this->get(route('legal.index'))
            ->assertOk()
            ->assertSee($document->title);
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
}
