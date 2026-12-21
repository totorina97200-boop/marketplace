<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUserEvent;
use App\Models\Boutique;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_search_filter_and_open_user_profiles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create([
            'name' => 'Camille Client',
            'email' => 'camille@example.test',
            'role' => 'client',
        ]);
        User::factory()->create([
            'name' => 'Other Account',
            'email' => 'other@example.test',
            'role' => 'client',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['q' => 'camille', 'role' => 'client', 'status' => 'active']))
            ->assertOk()
            ->assertSeeText('Camille Client')
            ->assertDontSeeText('Other Account');

        $this->actingAs($admin)
            ->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSeeText('Camille Client')
            ->assertSeeText('Historique administratif');
    }

    public function test_non_admin_cannot_access_user_administration(): void
    {
        $customer = User::factory()->create(['role' => 'client']);

        $this->actingAs($customer)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    public function test_admin_can_suspend_another_user_and_audit_the_exact_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create(['role' => 'client']);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'role' => 'client',
                'is_active' => '0',
                'suspension_reason' => 'Compte suspendu après revue administrative.',
            ])
            ->assertRedirect(route('admin.users.show', $target))
            ->assertSessionHasNoErrors();

        $target->refresh();
        $event = AdminUserEvent::query()->sole();

        $this->assertFalse($target->is_active);
        $this->assertSame('Compte suspendu après revue administrative.', $target->suspension_reason);
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($target->id, $event->subject_id);
        $this->assertSame('suspended', $event->action);
        $this->assertSame(false, $event->changes['is_active']['after']);
    }

    public function test_admin_email_change_invalidates_verification_and_notifies_the_new_address(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $target = User::factory()->create([
            'email' => 'old-address@example.test',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name' => $target->name,
                'email' => 'new-address@example.test',
                'role' => 'client',
                'is_active' => '1',
                'suspension_reason' => '',
            ])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', 'verification-link-sent');

        $target->refresh();

        $this->assertSame('new-address@example.test', $target->email);
        $this->assertNull($target->email_verified_at);
        Notification::assertSentTo($target, VerifyEmail::class);
        $this->assertSame(
            'old-address@example.test',
            AdminUserEvent::query()->sole()->changes['email']['before']
        );
        $this->assertNull(AdminUserEvent::query()->sole()->changes['email_verified_at']['after']);
    }

    public function test_admin_email_unchanged_keeps_verification_and_sends_no_notification(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $verifiedAt = now()->subDay();
        $target = User::factory()->create([
            'email' => 'same-address@example.test',
            'email_verified_at' => $verifiedAt,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'role' => 'client',
                'is_active' => '1',
                'suspension_reason' => '',
            ])
            ->assertRedirect(route('admin.users.show', $target))
            ->assertSessionHasNoErrors();

        $this->assertEquals($verifiedAt->timestamp, $target->fresh()->email_verified_at->timestamp);
        Notification::assertNothingSent();
        $this->assertDatabaseCount('admin_user_events', 0);
    }

    public function test_unverified_admin_is_gated_from_admin_pages_but_can_manage_profile(): void
    {
        $admin = User::factory()->unverified()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($admin)
            ->get(route('profile.edit'))
            ->assertOk();
    }

    public function test_unverified_merchant_is_gated_from_the_commercial_workspace(): void
    {
        $merchant = User::factory()->unverified()->create(['role' => 'commercant']);
        Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique non vérifiée',
            'slug' => 'boutique-non-verifiee-'.$merchant->id,
            'statut' => 'active',
        ]);

        $this->actingAs($merchant)
            ->get(route('commercant.produits.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_admin_cannot_promote_a_user_without_an_associated_store(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'client']);

        $this->actingAs($admin)
            ->from(route('admin.users.show', $customer))
            ->patch(route('admin.users.update', $customer), [
                'name' => $customer->name,
                'email' => $customer->email,
                'role' => 'commercant',
                'is_active' => '1',
                'suspension_reason' => '',
            ])
            ->assertRedirect(route('admin.users.show', $customer))
            ->assertSessionHasErrors('role');

        $this->assertSame('client', $customer->fresh()->role);
        $this->assertDatabaseCount('admin_user_events', 0);
    }

    public function test_admin_cannot_change_its_own_access_role_or_suspend_its_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.users.show', $admin))
            ->patch(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'client',
                'is_active' => '0',
                'suspension_reason' => 'Self-suspension attempt.',
            ])
            ->assertRedirect(route('admin.users.show', $admin))
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertDatabaseCount('admin_user_events', 0);
    }

    public function test_suspended_user_cannot_sign_in(): void
    {
        $user = User::factory()->create([
            'email' => 'suspended@example.test',
        ]);
        $user->forceFill(['is_active' => false])->save();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_suspended_existing_session_is_logged_out_on_next_web_request(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
