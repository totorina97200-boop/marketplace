<?php

namespace Tests\Support;

use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use Illuminate\Support\Str;

trait CreatesPublishedLegalDocuments
{
    protected function publishLegalDocument(string $documentType): LegalDocumentVersion
    {
        $effectiveAt = now()->subMinute();
        $document = LegalDocument::create([
            'document_type' => $documentType,
            'slug' => 'test-'.Str::uuid(),
            'title' => 'Test fixture '.$documentType,
        ]);

        return $document->versions()->create([
            'version_number' => 1,
            'content' => 'Test fixture only; not legal text.',
            'status' => 'published',
            'effective_at' => $effectiveAt,
            'published_at' => $effectiveAt,
        ]);
    }
}
