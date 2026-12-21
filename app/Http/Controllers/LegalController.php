<?php

namespace App\Http\Controllers;

use App\Models\LegalDocument;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function index(): View
    {
        $documents = LegalDocument::query()
            ->whereHas('publicVersions')
            ->with('publicVersions')
            ->orderBy('title')
            ->get();

        return view('legal.index', compact('documents'));
    }

    public function show(string $slug): View
    {
        $document = LegalDocument::query()
            ->where('slug', $slug)
            ->firstOrFail();
        $version = $document->publicVersions()
            ->firstOrFail();
        $document->load(['versions' => fn (HasMany $query) => $query
            ->whereIn('status', ['published', 'archived'])
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->orderByDesc('version_number')]);

        return view('legal.show', compact('document', 'version'));
    }

    public function showVersion(string $slug, int $version): View
    {
        $document = LegalDocument::query()
            ->where('slug', $slug)
            ->firstOrFail();
        $legalVersion = $document->versions()
            ->where('version_number', $version)
            ->whereIn('status', ['published', 'archived'])
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->firstOrFail();
        $document->load(['versions' => fn (HasMany $query) => $query
            ->whereIn('status', ['published', 'archived'])
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->orderByDesc('version_number')]);

        return view('legal.show', [
            'document' => $document,
            'version' => $legalVersion,
        ]);
    }
}
