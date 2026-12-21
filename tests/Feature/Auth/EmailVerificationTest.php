<?php

namespace Tests\Feature\Auth;

use App\Models\Boutique;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unverified_admin_can_access_legal_center_and_request_email_verification(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();
        Mail::fake();
        $admin = User::factory()->unverified()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.legal.index'))
            ->assertOk();

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('L’envoi réel des courriels n’est pas configuré');

        $this->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('status', 'verification-mail-not-configured');

        Notification::assertSentTo($admin, VerifyEmail::class);
        Mail::assertNothingSent();
        $this->assertFalse($admin->fresh()->hasVerifiedEmail());
    }

    public function test_verified_non_admin_is_refused_admin_routes_and_inactive_admin_stays_blocked(): void
    {
        $customer = User::factory()->create([
            'role' => 'client',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($customer)
            ->get(route('admin.legal.index'))
            ->assertForbidden();

        $inactiveAdmin = User::factory()->unverified()->create([
            'role' => 'admin',
            'is_active' => false,
        ]);

        $this->actingAs($inactiveAdmin)
            ->get(route('admin.legal.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_unverified_merchant_still_needs_email_verification_for_commercial_routes(): void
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

    public function test_unverified_user_can_sign_in_and_access_guest_checkout(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk();

        auth()->logout();

        $this->get(route('commandes.create'))
            ->assertRedirect(route('panier.index'));
    }
}
