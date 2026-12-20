<?php

namespace App\Http\Controllers;

use App\Models\LegalDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function index(): View
    {
        $documents = LegalDocument::query()
            ->whereHas('versions', fn (Builder $query) => $query
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereNotNull('effective_at')
                ->where('effective_at', '<=', now()))
            ->with(['versions' => fn (HasMany $query) => $query
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereNotNull('effective_at')
                ->where('effective_at', '<=', now())
                ->orderByDesc('effective_at')
                ->orderByDesc('version_number')])
            ->orderBy('title')
            ->get();

        return view('legal.index', compact('documents'));
    }

    public function show(string $slug): View
    {
        $document = LegalDocument::query()
            ->where('slug', $slug)
            ->firstOrFail();
        $version = $document->versions()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('version_number')
            ->firstOrFail();
        $document->load(['versions' => fn (HasMany $query) => $query
            ->whereIn('status', ['published', 'archived'])
            ->whereNotNull('published_at')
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
            ->firstOrFail();
        $document->load(['versions' => fn (HasMany $query) => $query
            ->whereIn('status', ['published', 'archived'])
            ->whereNotNull('published_at')
            ->orderByDesc('version_number')]);

        return view('legal.show', [
            'document' => $document,
            'version' => $legalVersion,
        ]);
    }
}
