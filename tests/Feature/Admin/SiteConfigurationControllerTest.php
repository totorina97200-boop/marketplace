<?php

namespace Tests\Feature\Admin;

use App\Models\SiteConfiguration;
use App\Models\SiteConfigurationEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SiteConfigurationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_update_site_identity_and_audit_the_changed_fields(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $logo = UploadedFile::fake()->image('identity.png');

        $this->actingAs($admin)
            ->patch(route('admin.site-configuration.update'), [
                'site_name' => 'Marché de démonstration',
                'description' => 'Description fournie par l’équipe.',
                'logo' => $logo,
                'maintenance_enabled' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = SiteConfiguration::query()->findOrFail(1);
        $event = SiteConfigurationEvent::query()->sole();

        Storage::disk('public')->assertExists($settings->logo_path);
        $this->assertSame('Marché de démonstration', $settings->site_name);
        $this->assertSame('Description fournie par l’équipe.', $settings->description);
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame(['site_name', 'description', 'logo_path'], $event->changed_fields);
        $this->assertSame($settings->site_name, $event->snapshot['site_name']);
    }

    public function test_non_admin_cannot_read_site_configuration(): void
    {
        $customer = User::factory()->create(['role' => 'client']);

        $this->actingAs($customer)
            ->get(route('admin.site-configuration.index'))
            ->assertForbidden();

        $this->assertDatabaseCount('site_configurations', 0);
    }

    public function test_non_admin_cannot_change_site_configuration(): void
    {
        $customer = User::factory()->create(['role' => 'client']);

        $this->actingAs($customer)
            ->patch(route('admin.site-configuration.update'), [
                'site_name' => 'Nom non autorisé',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('site_configurations', 0);
        $this->assertDatabaseCount('site_configuration_events', 0);
    }

    public function test_public_pages_apply_saved_identity_and_escape_admin_text(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/branding/logo.png', 'image-content');
        SiteConfiguration::current()->update([
            'site_name' => '<script>alert(1)</script>',
            'description' => 'Description configurable visible.',
            'logo_path' => 'site/branding/logo.png',
        ]);

        URL::forceRootUrl('http://127.0.0.1:8000');

        try {
            $this->get(route('accueil', absolute: false))
                ->assertOk()
                ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertSee('Description configurable visible.')
                ->assertSee('class="home-brand-logo"', false)
                ->assertDontSee('class="inline-block max-h-12 max-w-48 object-contain"', false)
                ->assertSee('width: 220px !important;', false)
                ->assertSee('height: 56px !important;', false)
                ->assertSee('width: 160px !important;', false)
                ->assertSee('height: 44px !important;', false)
                ->assertSee('width: 145px !important;', false)
                ->assertSee('height: 40px !important;', false)
                ->assertSee('object-fit: contain !important;', false)
                ->assertSee('flex-wrap: wrap;', false)
                ->assertSee('overflow: visible;', false)
                ->assertSee(
                    'src="http://127.0.0.1:8000/storage/site/branding/logo.png"',
                    false
                );
        } finally {
            URL::forceRootUrl(null);
        }
    }

    public function test_maintenance_blocks_public_pages_with_the_configured_message(): void
    {
        SiteConfiguration::current()->update([
            'maintenance_enabled' => true,
            'maintenance_message' => 'Maintenance planifiée.',
        ]);

        $this->get(route('accueil'))
            ->assertServiceUnavailable()
            ->assertSeeText('Maintenance planifiée.');
    }

    public function test_admin_can_still_access_configuration_during_maintenance(): void
    {
        SiteConfiguration::current()->update(['maintenance_enabled' => true]);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.site-configuration.index'))
            ->assertOk();
    }

    public function test_maintenance_keeps_login_accessible(): void
    {
        SiteConfiguration::current()->update(['maintenance_enabled' => true]);

        $this->get(route('login'))->assertOk();
    }

    public function test_maintenance_keeps_stripe_webhook_signature_validation_accessible(): void
    {
        SiteConfiguration::current()->update(['maintenance_enabled' => true]);
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $this->post(route('stripe.webhook'))->assertBadRequest();
    }

    public function test_admin_rejects_non_image_logo_without_saving_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.site-configuration.index'))
            ->patch(route('admin.site-configuration.update'), [
                'site_name' => 'Nom qui ne doit pas être enregistré',
                'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg></svg>'),
            ])
            ->assertRedirect(route('admin.site-configuration.index'))
            ->assertSessionHasErrors('logo');

        $this->assertDatabaseCount('site_configurations', 0);
        $this->assertDatabaseCount('site_configuration_events', 0);
    }

    public function test_admin_can_remove_the_current_logo_and_audit_the_change(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/branding/current.png', 'image-content');
        SiteConfiguration::current()->update(['logo_path' => 'site/branding/current.png']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.site-configuration.update'), [
                'site_name' => 'Le Grand Marché',
                'maintenance_enabled' => '0',
                'remove_logo' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNull(SiteConfiguration::query()->findOrFail(1)->logo_path);
        Storage::disk('public')->assertMissing('site/branding/current.png');
        $event = SiteConfigurationEvent::query()->sole();
        $this->assertSame(['logo_path'], $event->changed_fields);
        $this->assertSame($admin->id, $event->actor_id);
    }

    public function test_partial_update_preserves_maintenance_settings_when_fields_are_omitted(): void
    {
        SiteConfiguration::current()->update([
            'maintenance_enabled' => true,
            'maintenance_message' => 'Keep this maintenance notice.',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.site-configuration.update'), [
                'site_name' => 'Nom mis à jour',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $settings = SiteConfiguration::query()->findOrFail(1);
        $this->assertTrue($settings->maintenance_enabled);
        $this->assertSame('Keep this maintenance notice.', $settings->maintenance_message);
        $this->assertSame(['site_name'], SiteConfigurationEvent::query()->sole()->changed_fields);
    }
}
