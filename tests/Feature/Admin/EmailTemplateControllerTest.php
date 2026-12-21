<?php

namespace Tests\Feature\Admin;

use App\Mail\ContactSubmissionReceived;
use App\Mail\GuestOrderConfirmation;
use App\Models\Commande;
use App\Models\ContactSubmission;
use App\Models\EmailTemplate;
use App\Models\EmailTemplateEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_edit_supported_email_template_and_history_is_recorded(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = EmailTemplate::query()
            ->where('template_key', EmailTemplate::CONTACT_SUBMISSION)
            ->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.notifications.email-templates.update', $template), [
                'subject' => 'Message reçu {{subject}}',
                'body' => "Bonjour {{sender_name}}.\n{{message}}",
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Message reçu {{subject}}', $template->fresh()->subject);
        $event = EmailTemplateEvent::query()->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($template->id, $event->email_template_id);
        $this->assertSame(['subject', 'body'], $event->changed_fields);
    }

    public function test_non_admin_cannot_read_or_change_email_templates(): void
    {
        $customer = User::factory()->create(['role' => 'client']);
        $template = EmailTemplate::query()
            ->where('template_key', EmailTemplate::CONTACT_SUBMISSION)
            ->firstOrFail();

        $this->actingAs($customer)
            ->get(route('admin.notifications.email-templates.index'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->patch(route('admin.notifications.email-templates.update', $template), [
                'subject' => 'Unauthorized',
                'body' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('email_template_events', 0);
    }

    public function test_template_rejects_unknown_placeholders_and_newlines_in_subject(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = EmailTemplate::query()
            ->where('template_key', EmailTemplate::CONTACT_SUBMISSION)
            ->firstOrFail();
        $originalSubject = $template->subject;

        $this->actingAs($admin)
            ->from(route('admin.notifications.email-templates.index'))
            ->patch(route('admin.notifications.email-templates.update', $template), [
                'subject' => "Subject\nInjection",
                'body' => 'Bonjour {{unexpected_variable}}',
            ])
            ->assertRedirect(route('admin.notifications.email-templates.index'))
            ->assertSessionHasErrors('subject');

        $this->actingAs($admin)
            ->from(route('admin.notifications.email-templates.index'))
            ->patch(route('admin.notifications.email-templates.update', $template), [
                'subject' => 'Subject',
                'body' => 'Bonjour {{unexpected_variable}}',
            ])
            ->assertRedirect(route('admin.notifications.email-templates.index'))
            ->assertSessionHasErrors('body');

        $this->assertSame($originalSubject, $template->fresh()->subject);
        $this->assertDatabaseCount('email_template_events', 0);
    }

    public function test_email_template_renders_user_content_as_escaped_text(): void
    {
        $template = EmailTemplate::query()
            ->where('template_key', EmailTemplate::CONTACT_SUBMISSION)
            ->firstOrFail();
        $template->update([
            'subject' => 'Message {{subject}}',
            'body' => "De {{sender_name}}\n{{message}}",
        ]);
        $submission = ContactSubmission::query()->create([
            'name' => '<script>alert(1)</script>',
            'email' => 'visitor@example.test',
            'subject' => 'Question',
            'message' => '<img src=x onerror=alert(1)>',
            'recipient_email' => 'support@example.test',
            'mail_status' => 'pending',
        ]);

        $rendered = (new ContactSubmissionReceived($submission))->render();

        $this->assertStringContainsString('&lt;script&gt;', $rendered);
        $this->assertStringContainsString('&lt;img', $rendered);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $rendered);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $rendered);
    }

    public function test_guest_order_template_preserves_a_safe_clickable_tracking_link(): void
    {
        $order = Commande::make([
            'numero' => 'CMD-TEST-1',
            'customer_first_name' => 'Camille',
            'total' => '25.00',
            'currency' => 'eur',
        ]);
        $trackingUrl = 'https://example.test/commandes/tracking-token';

        $rendered = (new GuestOrderConfirmation($order, $trackingUrl))->render();

        $this->assertStringContainsString('href="'.$trackingUrl.'"', $rendered);
        $this->assertStringContainsString('Suivre la commande', $rendered);
        $this->assertStringContainsString('CMD-TEST-1', $rendered);
    }
}
