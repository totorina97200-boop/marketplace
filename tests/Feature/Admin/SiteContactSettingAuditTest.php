<?php

namespace Tests\Feature\Admin;

use App\Models\SiteContactSetting;
use App\Models\SiteContactSettingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteContactSettingAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_contact_changes_are_persisted_and_audited_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'company_name' => 'Le Grand Marché',
            'title' => 'Contact',
            'instructions' => 'Informations validées par la plateforme.',
            'recipient_email' => 'support@example.test',
            'phone' => '',
            'postal_address' => '',
            'availability_hours' => '',
            'social_links' => [],
            'show_email' => '1',
            'show_phone' => '0',
            'show_address' => '0',
            'show_hours' => '0',
            'show_social_links' => '0',
        ];

        $this->actingAs($admin)
            ->patch(route('admin.contact.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->patch(route('admin.contact.update'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('support@example.test', SiteContactSetting::query()->sole()->recipient_email);
        $event = SiteContactSettingEvent::query()->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertContains('recipient_email', $event->changed_fields);
    }

    public function test_non_admin_cannot_change_contact_settings_or_create_audit_events(): void
    {
        $customer = User::factory()->create(['role' => 'client']);

        $this->actingAs($customer)
            ->patch(route('admin.contact.update'), [
                'company_name' => 'Unauthorized',
                'title' => 'Unauthorized',
                'instructions' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('site_contact_settings', 0);
        $this->assertDatabaseCount('site_contact_setting_events', 0);
    }
}
