<?php

namespace App\Services;

use App\Models\Produit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProduitVarianteService
{
    /**
     * @param  array<int, array{id?: int|null, nom: string, sku?: string|null, prix?: numeric-string|float|null, prix_promotionnel?: numeric-string|float|null, options?: array|string|null, supplier_variant_id?: string|null, supplier_cost?: numeric-string|float|null, supplier_cost_currency?: string|null, stock: int, actif?: bool|int|string}>  $variantes
     */
    public function synchroniser(Produit $produit, array $variantes): void
    {
        DB::transaction(function () use ($produit, $variantes): void {
            $produitVerrouille = Produit::query()
                ->lockForUpdate()
                ->findOrFail($produit->id);

            if ($produitVerrouille->isCjProduct()) {
                throw ValidationException::withMessages([
                    'variantes' => 'Chaque variante CJ correspond déjà à une fiche fournisseur distincte; aucune option locale non mappée ne peut être ajoutée.',
                ]);
            }

            $existantes = $produitVerrouille->variantes()
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($existantes->isNotEmpty() && $variantes === []) {
                throw ValidationException::withMessages([
                    'variantes' => 'Un produit déjà configuré avec des variantes doit conserver au moins une variante.',
                ]);
            }

            $idsConserves = [];
            $nomsConserves = [];
            $skusConserves = [];
            $stockActif = 0;
            $nombreActif = 0;

            foreach ($variantes as $index => $donnees) {
                $id = isset($donnees['id']) ? (int) $donnees['id'] : null;
                $variante = $id === null ? null : $existantes->get($id);

                if ($id !== null && ! $variante) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.id" => 'Cette variante ne fait pas partie du produit.',
                    ]);
                }

                $nom = trim($donnees['nom']);
                $cleNom = mb_strtolower($nom);

                if (isset($nomsConserves[$cleNom])) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.nom" => 'Chaque variante doit avoir un nom distinct pour ce produit.',
                    ]);
                }

                $nomsConserves[$cleNom] = true;
                $sku = isset($donnees['sku']) ? trim($donnees['sku']) : '';
                $sku = $sku === ''
                    ? 'VAR-'.$produitVerrouille->id.'-'.strtoupper(hash('sha256', $cleNom))
                    : $sku;

                $cleSku = mb_strtolower($sku);

                if (isset($skusConserves[$cleSku])) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.sku" => 'Chaque SKU doit être unique.',
                    ]);
                }

                $skusConserves[$cleSku] = true;

                $skuUtilise = DB::table('produit_variantes')
                    ->where('sku', $sku)
                    ->when($id !== null, fn ($query) => $query->where('id', '!=', $id))
                    ->exists();

                if ($skuUtilise) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.sku" => 'Ce SKU est déjà utilisé.',
                    ]);
                }

                $actif = filter_var($donnees['actif'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $prixNormal = $donnees['prix'] ?? null;
                $prixPromotionnel = $donnees['prix_promotionnel'] ?? null;

                if (
                    $prixPromotionnel !== null
                    && $prixNormal !== null
                    && (int) round((float) $prixPromotionnel * 100) >= (int) round((float) $prixNormal * 100)
                ) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.prix_promotionnel" => 'Le prix promotionnel doit être inférieur au prix normal.',
                    ]);
                }

                $options = $donnees['options'] ?? null;
                if (is_string($options)) {
                    $trimmedOptions = trim($options);
                    $options = $trimmedOptions === '' ? null : json_decode($trimmedOptions, true);

                    if (! is_array($options)) {
                        throw ValidationException::withMessages([
                            "variantes.{$index}.options" => 'Les options doivent être un objet JSON valide.',
                        ]);
                    }
                } elseif (! is_array($options) && $options !== null) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.options" => 'Les options doivent être un objet JSON valide.',
                    ]);
                }

                $supplierVariantId = isset($donnees['supplier_variant_id'])
                    ? trim((string) $donnees['supplier_variant_id'])
                    : '';
                $supplierCost = ($donnees['supplier_cost'] ?? null) === ''
                    ? null
                    : ($donnees['supplier_cost'] ?? null);
                $supplierCostCurrency = strtoupper(trim((string) ($donnees['supplier_cost_currency'] ?? '')));

                if ($supplierCost !== null && (float) $supplierCost < 0) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.supplier_cost" => 'Le coût fournisseur ne peut pas être négatif.',
                    ]);
                }

                if ($supplierCost !== null && ! preg_match('/^[A-Z]{3}$/', $supplierCostCurrency)) {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.supplier_cost_currency" => 'Indique un code devise à trois lettres pour ce coût fournisseur.',
                    ]);
                }

                if ($supplierCost === null && $supplierCostCurrency !== '') {
                    throw ValidationException::withMessages([
                        "variantes.{$index}.supplier_cost_currency" => 'Un code devise ne peut être enregistré sans coût fournisseur.',
                    ]);
                }

                $variante ??= $produitVerrouille->variantes()->make();
                $variante->fill([
                    'nom' => $nom,
                    'sku' => $sku,
                    'prix' => $prixNormal,
                    'prix_promotionnel' => $prixPromotionnel,
                    'options' => $options,
                    'supplier_variant_id' => $supplierVariantId === '' ? null : $supplierVariantId,
                    'supplier_cost' => $supplierCost,
                    'supplier_cost_currency' => $supplierCost === null ? null : $supplierCostCurrency,
                    'stock' => (int) $donnees['stock'],
                    'actif' => $actif,
                ])->save();
                $idsConserves[] = $variante->id;

                if ($actif) {
                    $nombreActif++;
                    $stockActif += (int) $variante->stock;
                }
            }

            if ($variantes !== [] && $nombreActif === 0) {
                throw ValidationException::withMessages([
                    'variantes' => 'Au moins une variante doit être active.',
                ]);
            }

            $produitVerrouille->variantes()
                ->whereNotIn('id', $idsConserves ?: [0])
                ->update(['actif' => false]);

            if ($nombreActif > 0) {
                $produitVerrouille->update(['stock' => $stockActif]);
            }
        });
    }
}
