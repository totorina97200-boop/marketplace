<?php

namespace App\Services;

use App\Models\LegalAcceptance;
use App\Models\LegalDocumentVersion;
use Illuminate\Validation\ValidationException;

class LegalConsentService
{
    /**
     * @param  array<int, string>  $documentTypes
     * @return array<string, LegalDocumentVersion>
     */
    public function requireCurrentVersions(array $documentTypes): array
    {
        $versions = [];

        foreach ($documentTypes as $documentType) {
            $version = $this->currentVersion($documentType);

            if ($version === null) {
                throw ValidationException::withMessages([
                    'legal_documents' => 'Le Centre juridique doit publier les documents applicables avant de poursuivre.',
                ]);
            }

            $versions[$documentType] = $version;
        }

        return $versions;
    }

    public function currentVersion(string $documentType): ?LegalDocumentVersion
    {
        return LegalDocumentVersion::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->whereHas('document', fn ($query) => $query->where('document_type', $documentType))
            ->with('document')
            ->orderByDesc('effective_at')
            ->orderByDesc('version_number')
            ->first();
    }

    public function assertSubmittedVersion(
        mixed $submittedVersionId,
        LegalDocumentVersion $currentVersion,
        string $field
    ): void {
        if ((string) $submittedVersionId !== (string) $currentVersion->id) {
            throw ValidationException::withMessages([
                $field => 'Le document applicable a changé. Relis la version en vigueur avant de continuer.',
            ]);
        }
    }

    public function recordAcceptance(
        LegalDocumentVersion $version,
        ?int $userId,
        ?int $orderId,
        string $purpose
    ): LegalAcceptance {
        $query = LegalAcceptance::query()
            ->where('legal_document_version_id', $version->id)
            ->where('purpose', $purpose);

        $userId === null
            ? $query->whereNull('user_id')
            : $query->where('user_id', $userId);

        $orderId === null
            ? $query->whereNull('commande_id')
            : $query->where('commande_id', $orderId);

        return $query->first() ?? LegalAcceptance::create([
            'legal_document_version_id' => $version->id,
            'user_id' => $userId,
            'commande_id' => $orderId,
            'purpose' => $purpose,
            'accepted_at' => now(),
        ]);
    }
}
