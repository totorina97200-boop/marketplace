<?php

namespace App\Http\Controllers;

use App\Mail\GuestOrderConfirmation;
use App\Models\Commande;
use App\Models\DeliveryEvent;
use App\Models\StripeWebhookEvent;
use App\Notifications\CommandeEnregistree;
use App\Notifications\NouvelleCommandeCommercant;
use App\Services\CjSupplierOrderApprovalService;
use App\Services\FactureService;
use App\Services\StripeFinancialEventService;
use App\Services\StockCommandeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function handle(
        Request $request,
        FactureService $factureService,
        StripeFinancialEventService $financialEventService,
        CjSupplierOrderApprovalService $cjOrderApprovalService,
        StockCommandeService $stockCommandeService
    ): Response
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret = config('services.stripe.webhook_secret');

        if (! $secret || ! $signature) {
            return response('Configuration webhook invalide.', 400);
        }

        try {
            $event = Webhook::constructEvent(
                $payload,
                $signature,
                $secret
            );
        } catch (UnexpectedValueException|SignatureVerificationException $e) {
            Log::warning('Signature webhook Stripe invalide : '.$e->getMessage());

            return response('Signature invalide.', 400);
        }

        /*
         * Vérifier que le mode de l'événement Stripe correspond
         * au mode de la clé secrète configurée dans Laravel.
         *
         * sk_test_ = mode test
         * sk_live_ = mode réel
         */
        $stripeSecret = (string) config('services.stripe.secret');

        if (str_starts_with($stripeSecret, 'sk_test_')) {
            $modeAttendu = false;
        } elseif (str_starts_with($stripeSecret, 'sk_live_')) {
            $modeAttendu = true;
        } else {
            Log::error('Mode Stripe impossible à déterminer.');

            return response('Configuration Stripe invalide.', 400);
        }

        if ((bool) ($event->livemode ?? false) !== $modeAttendu) {
            Log::warning('Mode de paiement Stripe incorrect.', [
                'event_id' => $event->id ?? null,
                'mode_evenement' => $event->livemode ?? null,
                'mode_attendu' => $modeAttendu ? 'live' : 'test',
            ]);

            return response('Mode Stripe incorrect.', 400);
        }

        $checkoutEvent = in_array($event->type, [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
        ], true);
        $financialEvent = in_array($event->type, [
            'charge.succeeded',
            'charge.updated',
            'refund.created',
            'refund.updated',
            'refund.failed',
            'charge.refunded',
            'dispute.created',
            'dispute.updated',
            'dispute.closed',
            'charge.dispute.created',
            'charge.dispute.updated',
            'charge.dispute.closed',
            'charge.dispute.funds_withdrawn',
            'charge.dispute.funds_reinstated',
        ], true);

        if (! $checkoutEvent && ! $financialEvent) {
            return response('Evenement ignore.', 200);
        }

        if (empty($event->id)) {
            return response('Identifiant evenement manquant.', 400);
        }

        $session = $event->data->object;

        if ($checkoutEvent && ($session->payment_status ?? null) !== 'paid') {
            return response('Paiement non confirme.', 200);
        }

        // Enregistrement unique de chaque événement Stripe.
        $evenementCree = false;

        try {
            $evenement = StripeWebhookEvent::create([
                'stripe_event_id' => $event->id,
                'event_type' => $event->type,
                'status' => 'processing',
            ]);

            $evenementCree = true;

        } catch (QueryException $e) {
            $evenement = StripeWebhookEvent::where(
                'stripe_event_id',
                $event->id
            )->first();

            if (! $evenement) {
                Log::error("Impossible d'enregistrer un evenement Stripe.", [
                    'event_id' => $event->id,
                    'error' => $e->getMessage(),
                ]);

                return response('Erreur enregistrement evenement.', 500);
            }
        }

        // Un événement déjà traité ne doit pas être traité une seconde fois.
        if (! $evenementCree) {
            if ($evenement->status === 'processed') {
                return response('Evenement deja traite.', 200);
            }

            // Une ancienne tentative peut être reprise après 5 minutes.
            $reprise = StripeWebhookEvent::whereKey($evenement->id)
                ->where(function ($query) {
                    $query->where('status', 'failed')
                        ->orWhere(function ($query) {
                            $query->where('status', 'processing')
                                ->where('updated_at', '<=', now()->subMinutes(5));
                        });
                })
                ->update([
                    'status' => 'processing',
                    'error_message' => null,
                    'processed_at' => null,
                    'updated_at' => now(),
                ]);

            if ($reprise === 0) {
                return response('Evenement deja en cours.', 500);
            }
        }

        try {
            if ($checkoutEvent) {
                $reponse = $this->traiterPaiement(
                    $session,
                    $factureService,
                    $cjOrderApprovalService
                );
            } else {
                $financialEventService->process($event);
                $reponse = response('Événement financier traité.', 200);
            }

            if (
                $reponse->getStatusCode() >= 200 &&
                $reponse->getStatusCode() < 300
            ) {
                $evenement->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'error_message' => null,
                ]);
            } else {
                $evenement->update([
                    'status' => 'failed',
                    'error_message' => $reponse->getContent(),
                ]);
            }

            return $reponse;

        } catch (\Throwable $e) {
            try {
                $evenement->update([
                    'status' => 'failed',
                    'error_message' => substr($e->getMessage(), 0, 5000),
                ]);
            } catch (\Throwable $databaseError) {
                Log::error('Impossible de mettre a jour le webhook.', [
                    'event_id' => $event->id,
                    'error' => $databaseError->getMessage(),
                ]);
            }

            Log::error('Erreur webhook Stripe : '.$e->getMessage(), [
                'event_id' => $event->id,
            ]);

            return response('Erreur de traitement.', 500);
        }
    }

    private function traiterPaiement(
        $session,
        FactureService $factureService,
        CjSupplierOrderApprovalService $cjOrderApprovalService
    ): Response
    {
        $commandeId = $session->metadata->commande_id ?? null;

        if (! $commandeId) {
            return response('Identifiant de commande manquant.', 400);
        }

        $paymentIntent = $session->payment_intent ?? null;

        if (is_object($paymentIntent)) {
            $paymentIntent = $paymentIntent->id ?? null;
        }

        if (! $paymentIntent) {
            Log::error('Payment Intent absent.');

            return response('Paiement incomplet.', 500);
        }

        $resultat = DB::transaction(function () use (
            $commandeId,
            $session,
            $paymentIntent,
            $cjOrderApprovalService
        ) {
            $commande = Commande::with([
                'utilisateur',
                'paiementsBoutiques.boutique.utilisateur',
            ])->find($commandeId);

            if (! $commande) {
                throw new \RuntimeException('Commande introuvable.');
            }

            if ($commande->stripe_checkout_session_id !== $session->id) {
                throw new \RuntimeException('Session Stripe incorrecte.');
            }

            if (
                (string) ($session->client_reference_id ?? '')
                !== (string) $commande->id
            ) {
                throw new \RuntimeException('Reference de commande incorrecte.');
            }

            $montantAttendu = (int) round(
                (float) $commande->total * 100
            );

            if ((int) ($session->amount_total ?? -1) !== $montantAttendu) {
                throw new \RuntimeException('Montant Stripe incorrect.');
            }

            if (
                strtolower($session->currency ?? '') !==
                strtolower(config('services.stripe.currency', 'eur'))
            ) {
                throw new \RuntimeException('Devise incorrecte.');
            }

            if ($commande->statut_paiement === 'paye') {
                return 'deja_paye';
            }

            if ($commande->paiementsBoutiques->isEmpty()) {
                throw new \RuntimeException(
                    'Aucun paiement boutique pour cette commande.'
                );
            }

            $modifications = Commande::whereKey($commande->id)
                ->where('statut_paiement', 'en_attente')
                ->where('stock_restitue', false)
                ->update([
                    'statut_paiement' => 'paye',
                    'stripe_payment_intent_id' => $paymentIntent,
                    'paid_at' => now(),
                ]);

            if ($modifications === 0) {
                if (
                    $commande->stock_restitue ||
                    in_array($commande->statut_paiement, [
                        'expire',
                        'remboursement_en_cours',
                        'remboursement_echoue',
                        'rembourse',
                    ], true)
                ) {
                    return 'remboursement_requis';
                }

                throw new \RuntimeException(
                    'La commande ne peut pas etre validee dans son etat actuel.'
                );
            }

            $commande->refresh();
            $cjOrderApprovalService->recordPaidOrder($commande);

            $commande->paiementsBoutiques()->update([
                'statut_paiement' => 'paye',
            ]);

            DeliveryEvent::create([
                'commande_id' => $commande->id,
                'stage' => 'payment_confirmed',
                'actor_label' => 'Stripe',
                'details' => 'Paiement confirmé par le webhook Stripe.',
                'occurred_at' => now(),
            ]);

            // Notification du client après confirmation du paiement.
            if ($commande->utilisateur) {
                $commande->utilisateur->notify(
                    new CommandeEnregistree($commande)
                );
            }

            // Notifications des commerçants après confirmation du paiement.
            foreach ($commande->paiementsBoutiques as $paiement) {
                $boutique = $paiement->boutique;

                if (! $boutique || ! $boutique->utilisateur) {
                    continue;
                }

                $boutique->utilisateur->notify(
                    new NouvelleCommandeCommercant(
                        $commande,
                        $boutique,
                        (float) $paiement->montant_brut
                    )
                );
            }

            return 'paye';
        });

        if (in_array($resultat, ['paye', 'deja_paye'], true)) {
            $commande = Commande::findOrFail($commandeId);
            $factureService->issueForPaidOrder($commande->id);

            if (
                $commande->customer_email &&
                $commande->tracking_token &&
                ! $commande->confirmation_email_sent_at
            ) {
                Mail::to($commande->customer_email)->send(
                    new GuestOrderConfirmation(
                        $commande,
                        route('commandes.tracking', $commande->tracking_token)
                    )
                );

                $commande->update([
                    'confirmation_email_sent_at' => now(),
                ]);
            }
        }

        // Rembourser un paiement arrivé après expiration de la commande.
        if ($resultat === 'remboursement_requis') {
            $stripeSecret = config('services.stripe.secret');

            if (empty($stripeSecret)) {
                throw new \RuntimeException(
                    'Cle secrete Stripe absente : remboursement impossible.'
                );
            }

            $stripe = new StripeClient($stripeSecret);

            $remboursement = $stripe->refunds->create(
                [
                    'payment_intent' => $paymentIntent,
                    'metadata' => [
                        'commande_id' => (string) $commandeId,
                        'motif' => 'Commande expiree ou stock restitue',
                    ],
                ],
                [
                    'idempotency_key' => 'remboursement-commande-'
                        .$commandeId.'-'.$session->id,
                ]
            );

            $statutRemboursement = $remboursement->status ?? null;

            if ($statutRemboursement === 'succeeded') {
                $nouveauStatut = 'rembourse';
            } elseif (
                $statutRemboursement === 'failed' ||
                $statutRemboursement === 'canceled'
            ) {
                $nouveauStatut = 'remboursement_echoue';
            } else {
                $nouveauStatut = 'remboursement_en_cours';
            }

            DB::transaction(function () use (
                $commandeId,
                $paymentIntent,
                $nouveauStatut
            ) {
                $commande = Commande::findOrFail($commandeId);

                if ($commande->statut_paiement !== 'paye') {
                    $commande->update([
                        'statut_paiement' => $nouveauStatut,
                        'stripe_payment_intent_id' => $paymentIntent,
                    ]);

                    $commande->paiementsBoutiques()->update([
                        'statut_paiement' => $nouveauStatut,
                    ]);
                }
            });

            if ($statutRemboursement === 'succeeded') {
                $commande = Commande::findOrFail($commandeId);
                $stockCommandeService->restituerCommande($commande, 'refunded');
            }

            Log::warning('Traitement du remboursement Stripe.', [
                'commande_id' => $commandeId,
                'statut_remboursement' => $statutRemboursement,
            ]);
        }

        return response('Webhook traite.', 200);
    }
}
