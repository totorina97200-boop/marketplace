<?php

namespace App\Providers;

use App\Models\LegalDocument;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.app', 'layouts.guest', 'welcome'], static function (ViewInstance $view): void {
            $view->with('publishedLegalDocuments', LegalDocument::query()
                ->whereHas('publicVersions')
                ->with('publicVersions')
                ->orderBy('title')
                ->get());
        });
    }
}
