<?php

namespace Tests\Feature;

use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminFacturationExpeditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    public function test_admin_uploads_and_downloads_a_private_shipping_document(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $commande = $this->createOrder();

        $this->actingAs($merchant)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'shipping_label',
                'document' => UploadedFile::fake()->createWithContent(
                    'etiquette.pdf',
                    "%PDF-1.4\n%%EOF"
                ),
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'shipping_label',
                'document' => UploadedFile::fake()->createWithContent(
                    'etiquette.pdf',
                    "%PDF-1.4\n%%EOF"
                ),
                'provider' => 'Transporteur saisi par admin',
                'document_date' => '2025-01-02',
            ])
            ->assertRedirect();

        $document = CommandeDocument::query()->firstOrFail();
        $this->assertSame('manual', $document->source);
        $this->assertSame('shipping_label', $document->document_type);
        $this->assertSame('Transporteur saisi par admin', $document->provider);
        $this->assertTrue(Storage::disk('private')->exists($document->storage_path));
        $this->assertFalse(Storage::disk('public')->exists($document->storage_path));

        $this->actingAs($admin)
            ->get(route('admin.facturation-expeditions.index', [
                'provider' => 'Transporteur saisi par admin',
            ]))
            ->assertOk()
            ->assertSee($commande->numero);

        $this->actingAs($merchant)
            ->get(route('admin.facturation-expeditions.documents.download', $document))
            ->assertForbidden();
        $this->actingAs($admin)
            ->get(route('admin.facturation-expeditions.documents.download', $document))
            ->assertOk();
    }

    public function test_admin_can_configure_the_platform_commission_without_tax_defaults(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.facturation-expeditions.configuration.update'), [
                'platform_fee_percent' => 12.5,
                'legal_name' => 'Raison sociale configurée',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('facturation_settings', [
            'id' => 1,
            'platform_fee_percent' => 12.5,
            'legal_name' => 'Raison sociale configurée',
            'vat_number' => null,
        ]);
        $this->assertSame(
            12.5,
            app(CommissionService::class)->calculer(100)['commission_plateforme']
        );
    }

    private function createOrder(): Commande
    {
        return Commande::create([
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'customer_email' => 'client@example.test',
            'total' => 27.00,
            'items_subtotal' => 27.00,
            'delivery_fee' => 0,
            'currency' => 'eur',
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
            'stock_restitue' => false,
        ]);
    }
}
