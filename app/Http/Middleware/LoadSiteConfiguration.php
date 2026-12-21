<?php

namespace App\Http\Middleware;

use App\Models\SiteConfiguration;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class LoadSiteConfiguration
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuration = SiteConfiguration::query()->find(1);
        $siteName = $configuration?->site_name ?: 'Le Grand Marché';

        config(['app.name' => $siteName]);
        View::share('siteConfiguration', $configuration);
        View::share(
            'siteLogoUrl',
            $configuration?->logo_path
                ? Storage::disk('public')->url($configuration->logo_path)
                : null
        );

        if ($configuration?->maintenance_enabled
            && ! $request->routeIs(
                'stripe.webhook',
                'login',
                'logout',
                'password.request',
                'password.email',
                'password.reset',
                'password.store'
            )
            && ! $request->is('admin', 'admin/*')) {
            return response()->view('errors.maintenance', [
                'siteConfiguration' => $configuration,
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $next($request);
    }
}
