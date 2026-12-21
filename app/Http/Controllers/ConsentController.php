<?php

namespace App\Http\Controllers;

use App\Models\CookieConsent;
use App\Models\LegalAcceptance;
use App\Models\MarketingConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ConsentController extends Controller
{
    public function storeCookieConsent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'choice' => ['required', 'in:accept_all,reject_optional,customize'],
            'analytics' => ['required_if:choice,customize', 'boolean'],
            'marketing' => ['required_if:choice,customize', 'boolean'],
        ]);

        $preferences = [
            'essential' => true,
            'analytics' => $data['choice'] === 'accept_all'
                || ($data['choice'] === 'customize' && (bool) ($data['analytics'] ?? false)),
            'marketing' => $data['choice'] === 'accept_all'
                || ($data['choice'] === 'customize' && (bool) ($data['marketing'] ?? false)),
        ];
        $consentId = (string) Str::uuid();
        CookieConsent::create([
            'consent_id' => $consentId,
            'user_id' => $request->user()?->id,
            'decision' => $data['choice'],
            'preferences' => $preferences,
            'created_at' => now(),
        ]);

        return back()->withCookie(cookie(
            'cookie_consent_id',
            $consentId,
            525600,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        ));
    }

    public function show(Request $request): View
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $acceptances = LegalAcceptance::query()
            ->with('version.document')
            ->where('user_id', $user->id)
            ->latest('accepted_at')
            ->limit(100)
            ->get();
        $marketingConsents = MarketingConsent::query()
            ->where('user_id', $user->id)
            ->latest('occurred_at')
            ->limit(100)
            ->get();
        $cookieConsents = CookieConsent::query()
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->limit(100)
            ->get();
        $marketingGranted = $marketingConsents->first()?->granted ?? false;

        return view('preferences.consents', compact(
            'acceptances',
            'marketingConsents',
            'cookieConsents',
            'marketingGranted'
        ));
    }

    public function showCookiePreferences(Request $request): View
    {
        $consentId = $request->cookie('cookie_consent_id');
        $cookieConsent = is_string($consentId)
            ? CookieConsent::query()->where('consent_id', $consentId)->first()
            : null;

        return view('preferences.cookies', compact('cookieConsent'));
    }

    public function updateMarketingConsent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'granted' => ['required', 'boolean'],
        ]);

        MarketingConsent::create([
            'user_id' => $request->user()->id,
            'granted' => (bool) $data['granted'],
            'source' => 'account_preferences',
            'occurred_at' => now(),
        ]);

        return back()->with('success', 'Ton choix marketing est enregistré séparément de l’acceptation des documents.');
    }
}
