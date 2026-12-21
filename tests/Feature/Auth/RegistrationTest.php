<?php

namespace Tests\Feature\Auth;

use App\Models\LegalAcceptance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Support\CreatesPublishedLegalDocuments;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $termsVersion = $this->publishLegalDocument('terms_of_sale');
        $privacyVersion = $this->publishLegalDocument('privacy_policy');

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => '1',
            'privacy_accepted' => '1',
            'terms_version_id' => $termsVersion->id,
            'privacy_version_id' => $privacyVersion->id,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseCount('legal_acceptances', 2);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => auth()->id(),
            'legal_document_version_id' => $termsVersion->id,
            'purpose' => 'registration_terms',
        ]);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => auth()->id(),
            'legal_document_version_id' => $privacyVersion->id,
            'purpose' => 'registration_privacy',
        ]);
        $this->assertNotNull(LegalAcceptance::query()
            ->where('user_id', auth()->id())
            ->where('legal_document_version_id', $termsVersion->id)
            ->where('purpose', 'registration_terms')
            ->value('accepted_at'));
        $this->assertDatabaseHas('marketing_consents', [
            'user_id' => auth()->id(),
            'granted' => false,
            'source' => 'registration',
        ]);
    }

    public function test_registration_is_blocked_when_required_documents_are_not_published(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('legal_documents');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_a_version_that_is_no_longer_current(): void
    {
        $termsVersion = $this->publishLegalDocument('terms_of_sale');
        $privacyVersion = $this->publishLegalDocument('privacy_policy');
        $replacement = $termsVersion->document->versions()->create([
            'version_number' => 2,
            'content' => 'Second test fixture version.',
            'status' => 'published',
            'effective_at' => now(),
            'published_at' => now(),
        ]);

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'stale-terms@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms_accepted' => '1',
            'privacy_accepted' => '1',
            'terms_version_id' => $termsVersion->id,
            'privacy_version_id' => $privacyVersion->id,
        ])->assertSessionHasErrors('terms_version_id');

        $this->assertGuest();
        $this->assertSame(2, $replacement->version_number);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('legal_acceptances', 0);
    }
}
