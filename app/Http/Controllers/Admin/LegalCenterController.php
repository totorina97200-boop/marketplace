<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CookieConsent;
use App\Models\DataSubjectRequest;
use App\Models\DataSubjectRequestEvent;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\LegalDocumentEvent;
use App\Models\LegalDocumentVersion;
use App\Models\MarketingConsent;
use App\Models\SiteConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LegalCenterController extends Controller
{
    public function index(): View
    {
        $siteConfiguration = SiteConfiguration::current()->load('legalProfileVerifier');
        $documents = LegalDocument::query()
            ->with(['versions.creator', 'versions.publisher', 'versions.events.actor'])
            ->orderBy('document_type')
            ->get();
        $acceptances = LegalAcceptance::query()
            ->with(['version.document', 'user', 'commande'])
            ->latest('accepted_at')
            ->limit(100)
            ->get();
        $marketingConsents = MarketingConsent::query()
            ->with('user')
            ->latest('occurred_at')
            ->limit(100)
            ->get();
        $cookieConsents = CookieConsent::query()
            ->with('user')
            ->latest('created_at')
            ->limit(100)
            ->get();
        $dataSubjectRequests = DataSubjectRequest::query()
            ->with(['requester', 'resolver', 'events.actor'])
            ->latest('submitted_at')
            ->paginate(30);
        $typeLabels = [
            'legal_notice' => 'Mentions légales',
            'privacy_policy' => 'Politique de confidentialité',
            'terms_of_sale' => 'Conditions de vente',
            'merchant_terms' => 'Conditions commerçants',
            'cookies_policy' => 'Politique de cookies',
            'returns_policy' => 'Retours et remboursements',
            'delivery_policy' => 'Livraison',
            'payment_commissions' => 'Paiements et commissions',
        ];
        $availableTypes = array_diff_key($typeLabels, $documents->keyBy('document_type')->all());
        $legalProfileMissing = array_values(array_filter(
            SiteConfiguration::LEGAL_PROFILE_FIELDS,
            fn (string $field): bool => blank($siteConfiguration->{$field})
        ));

        return view('admin.legal.index', compact(
            'siteConfiguration',
            'legalProfileMissing',
            'documents',
            'acceptances',
            'marketingConsents',
            'cookieConsents',
            'dataSubjectRequests',
            'typeLabels',
            'availableTypes'
        ));
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'document_type' => ['required', Rule::in(LegalDocument::TYPES), Rule::unique('legal_documents')],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('legal_documents')],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:200000'],
        ]);

        DB::transaction(function () use ($data): void {
            $document = LegalDocument::create([
                'document_type' => $data['document_type'],
                'slug' => $data['slug'],
                'title' => $data['title'],
                'created_by' => auth()->id(),
            ]);
            $version = $document->versions()->create([
                'version_number' => 1,
                'content' => $data['content'] ?? null,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);

            $version->events()->create([
                'action' => 'draft_created',
                'actor_id' => auth()->id(),
                'metadata' => ['version_number' => 1],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Le document et son brouillon sont enregistrés. Rien n’est publié.');
    }

    public function storeVersion(Request $request, LegalDocument $legalDocument): RedirectResponse
    {
        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:200000'],
        ]);

        DB::transaction(function () use ($data, $legalDocument): void {
            $document = LegalDocument::query()
                ->whereKey($legalDocument->id)
                ->lockForUpdate()
                ->firstOrFail();
            $versionNumber = (int) $document->versions()->max('version_number') + 1;
            $version = $document->versions()->create([
                'version_number' => $versionNumber,
                'content' => $data['content'] ?? null,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);

            $version->events()->create([
                'action' => 'draft_created',
                'actor_id' => auth()->id(),
                'metadata' => ['version_number' => $versionNumber],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Le nouveau brouillon est enregistré; les versions antérieures restent intactes.');
    }

    public function updateDraft(Request $request, LegalDocumentVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:200000'],
        ]);

        DB::transaction(function () use ($data, $version): void {
            $lockedVersion = LegalDocumentVersion::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVersion->status !== 'draft') {
                throw ValidationException::withMessages([
                    'version' => 'Seul un brouillon peut être modifié. Les versions publiées restent immuables.',
                ]);
            }

            $content = $data['content'] ?? null;

            if ($lockedVersion->content === $content) {
                return;
            }

            $lockedVersion->update(['content' => $content]);
            $lockedVersion->events()->create([
                'action' => 'draft_updated',
                'actor_id' => auth()->id(),
                'metadata' => [
                    'content_characters' => mb_strlen((string) $content),
                    'content_sha256' => hash('sha256', (string) $content),
                ],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Le brouillon est mis à jour; son historique conserve l’acteur et la révision.');
    }

    public function updateLegalProfile(Request $request): RedirectResponse
    {
        $rules = array_fill_keys(SiteConfiguration::LEGAL_PROFILE_FIELDS, ['nullable', 'string', 'max:2000']);
        $rules['legal_profile_confirmed'] = ['nullable', 'boolean'];
        $data = $request->validate($rules);
        $confirmed = $request->boolean('legal_profile_confirmed');
        SiteConfiguration::current();

        DB::transaction(function () use ($data, $confirmed): void {
            $settings = SiteConfiguration::query()
                ->whereKey(1)
                ->lockForUpdate()
                ->firstOrFail();
            $profileValues = [];

            foreach (SiteConfiguration::LEGAL_PROFILE_FIELDS as $field) {
                if (! array_key_exists($field, $data)) {
                    $profileValues[$field] = $settings->{$field};

                    continue;
                }

                $value = trim((string) $data[$field]);
                $profileValues[$field] = $value === '' ? null : $value;
            }

            if ($confirmed && collect($profileValues)->contains(fn ($value): bool => blank($value))) {
                throw ValidationException::withMessages([
                    'legal_profile_confirmed' => 'Complète chaque donnée juridique ou renseigne son absence uniquement après vérification humaine avant de confirmer le profil.',
                ]);
            }

            $changedFields = array_values(array_filter(
                SiteConfiguration::LEGAL_PROFILE_FIELDS,
                fn (string $field): bool => $settings->{$field} !== $profileValues[$field]
            ));
            $previousVerification = [
                $settings->legal_profile_verified_at?->toIso8601String(),
                $settings->legal_profile_verified_by,
            ];

            $settings->fill($profileValues);
            $settings->legal_profile_verified_at = $confirmed ? now() : null;
            $settings->legal_profile_verified_by = $confirmed ? auth()->id() : null;
            $settings->save();
            $verificationChanged = $previousVerification !== [
                $settings->legal_profile_verified_at?->toIso8601String(),
                $settings->legal_profile_verified_by,
            ];

            if ($changedFields !== [] || $verificationChanged || $confirmed) {
                $settings->events()->create([
                    'actor_id' => auth()->id(),
                    'changed_fields' => array_values(array_unique(array_merge(
                        $changedFields,
                        $verificationChanged || $confirmed ? ['legal_profile_verification'] : []
                    ))),
                    'snapshot' => [
                        'legal_profile_field_names' => SiteConfiguration::LEGAL_PROFILE_FIELDS,
                        'legal_profile_verified_at' => $settings->legal_profile_verified_at?->toIso8601String(),
                        'legal_profile_verified_by' => $settings->legal_profile_verified_by,
                    ],
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with(
            'success',
            $confirmed
                ? 'Le profil juridique est enregistré et marqué comme vérifié par votre compte. Cette confirmation ne remplace pas un avis juridique.'
                : 'Le profil juridique est enregistré comme non vérifié; les publications restent bloquées.'
        );
    }

    public function preview(LegalDocumentVersion $version): View
    {
        $version->load(['document', 'creator', 'events.actor']);

        return view('admin.legal.preview', compact('version'));
    }

    public function publish(Request $request, LegalDocumentVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'effective_at' => ['required', 'date', 'after_or_equal:now'],
            'human_review_confirmed' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($data, $version): void {
            $siteConfiguration = SiteConfiguration::query()
                ->whereKey(1)
                ->lockForUpdate()
                ->first();

            if (
                $siteConfiguration === null
                || $siteConfiguration->legal_profile_verified_at === null
                || $siteConfiguration->legal_profile_verified_by === null
                || collect(SiteConfiguration::LEGAL_PROFILE_FIELDS)
                    ->contains(fn (string $field): bool => blank($siteConfiguration->{$field}))
            ) {
                throw ValidationException::withMessages([
                    'legal_profile' => 'Renseigne et vérifie le profil juridique dans le Centre juridique avant toute publication.',
                ]);
            }

            $lockedVersion = LegalDocumentVersion::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVersion->status !== 'draft' || trim((string) $lockedVersion->content) === '') {
                throw ValidationException::withMessages([
                    'content' => 'Seul un brouillon non vide peut être publié.',
                ]);
            }

            $lockedVersion->update([
                'status' => 'published',
                'effective_at' => $data['effective_at'],
                'published_at' => now(),
                'published_by' => auth()->id(),
            ]);
            $lockedVersion->events()->create([
                'action' => 'published',
                'actor_id' => auth()->id(),
                'metadata' => [
                    'effective_at' => $data['effective_at'],
                    'human_review_confirmed' => true,
                    'legal_profile_verified_at' => $siteConfiguration->legal_profile_verified_at->toIso8601String(),
                    'legal_profile_verified_by' => $siteConfiguration->legal_profile_verified_by,
                ],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'La version est publiée avec sa date d’effet; son contenu reste sous votre responsabilité.');
    }

    public function archive(LegalDocumentVersion $version): RedirectResponse
    {
        DB::transaction(function () use ($version): void {
            $lockedVersion = LegalDocumentVersion::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVersion->status !== 'published') {
                throw ValidationException::withMessages([
                    'version' => 'Seule une version publiée peut être archivée.',
                ]);
            }

            $currentVersion = LegalDocumentVersion::query()
                ->where('legal_document_id', $lockedVersion->legal_document_id)
                ->where('status', 'published')
                ->where('effective_at', '<=', now())
                ->orderByDesc('effective_at')
                ->orderByDesc('version_number')
                ->first();

            if ($currentVersion?->is($lockedVersion)) {
                throw ValidationException::withMessages([
                    'version' => 'Publie d’abord une version de remplacement avant d’archiver la version actuellement applicable.',
                ]);
            }

            $lockedVersion->update([
                'status' => 'archived',
                'archived_at' => now(),
            ]);
            $lockedVersion->events()->create([
                'action' => 'archived',
                'actor_id' => auth()->id(),
                'metadata' => [],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'La version est archivée; son historique et les acceptations restent conservés.');
    }

    public function updateDataSubjectRequest(
        Request $request,
        DataSubjectRequest $dataSubjectRequest
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in(DataSubjectRequest::STATUSES)],
            'resolution_note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (
            in_array($data['status'], ['completed', 'rejected'], true)
            && trim((string) ($data['resolution_note'] ?? '')) === ''
        ) {
            throw ValidationException::withMessages([
                'resolution_note' => 'Ajoute une note interne documentant cette décision humaine.',
            ]);
        }

        DB::transaction(function () use ($data, $dataSubjectRequest): void {
            $lockedRequest = DataSubjectRequest::query()
                ->whereKey($dataSubjectRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $fromStatus = $lockedRequest->status;

            if ($fromStatus === $data['status']) {
                return;
            }

            $isClosed = in_array($data['status'], ['completed', 'rejected'], true);
            $lockedRequest->update([
                'status' => $data['status'],
                'resolution_note' => $data['resolution_note'] ?? null,
                'resolved_by' => $isClosed ? auth()->id() : null,
                'resolved_at' => $isClosed ? now() : null,
            ]);
            $lockedRequest->events()->create([
                'actor_id' => auth()->id(),
                'from_status' => $fromStatus,
                'to_status' => $data['status'],
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Le statut de la demande et son historique sont enregistrés. Aucune exportation ou suppression automatique n’a été effectuée.');
    }
}
