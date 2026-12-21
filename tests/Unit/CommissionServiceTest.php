<?php

namespace Tests\Unit;

use App\Services\CommissionService;
use Tests\TestCase;

class CommissionServiceTest extends TestCase
{
    public function test_calculer_applique_une_commission_de_10_pourcent(): void
    {
        config([
            'services.stripe.platform_fee_percent' => 10,
        ]);

        $service = new CommissionService();

        $resultat = $service->calculer(100);

        $this->assertEquals(100, $resultat['montant_brut']);
        $this->assertEquals(10, $resultat['commission_plateforme']);
        $this->assertEquals(90, $resultat['montant_net']);
    }

    public function test_calculer_par_boutique_repartit_correctement_les_commissions(): void
    {
        config([
            'services.stripe.platform_fee_percent' => 10,
        ]);

        $service = new CommissionService();

        $lignes = [
            (object) [
                'boutique_id' => 1,
                'prix_unitaire' => 100,
                'quantite' => 1,
            ],
            (object) [
                'boutique_id' => 2,
                'prix_unitaire' => 50,
                'quantite' => 1,
            ],
        ];

        $resultat = $service->calculerParBoutique($lignes);

        $this->assertSame(100, $resultat[1]['montant_brut']);
        $this->assertSame(10, $resultat[1]['commission_plateforme']);
        $this->assertSame(90, $resultat[1]['montant_net']);

        $this->assertSame(50, $resultat[2]['montant_brut']);
        $this->assertSame(5, $resultat[2]['commission_plateforme']);
        $this->assertSame(45, $resultat[2]['montant_net']);
    }

    public function test_rounding_residual_is_allocated_deterministically_by_boutique_id(): void
    {
        config([
            'services.stripe.platform_fee_percent' => 10,
        ]);

        $service = new CommissionService();
        $lignes = [
            (object) [
                'boutique_id' => 2,
                'prix_unitaire' => 0.05,
                'quantite' => 1,
            ],
            (object) [
                'boutique_id' => 1,
                'prix_unitaire' => 0.05,
                'quantite' => 1,
            ],
        ];

        $resultat = $service->calculerParBoutique($lignes);

        $this->assertSame(0.01, $resultat[1]['commission_plateforme']);
        $this->assertSame(0, $resultat[2]['commission_plateforme']);
        $this->assertSame(0.01, array_sum(array_column($resultat, 'commission_plateforme')));
    }
}
