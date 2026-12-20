<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LegalDocumentVersion;
use App\Models\MarketingConsent;
use App\Models\User;
use App\Services\LegalConsentService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(LegalConsentService $legalConsentService): View
    {
        return view('auth.register', [
            'termsVersion' => $legalConsentService->currentVersion('terms_of_sale'),
            'privacyVersion' => $legalConsentService->currentVersion('privacy_policy'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, LegalConsentService $legalConsentService): RedirectResponse
    {
        $versions = $legalConsentService->requireCurrentVersions([
            'terms_of_sale',
            'privacy_policy',
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'terms_accepted' => ['required', 'accepted'],
            'privacy_accepted' => ['required', 'accepted'],
            'terms_version_id' => ['required', 'integer'],
            'privacy_version_id' => ['required', 'integer'],
            'marketing_consent' => ['nullable', 'boolean'],
        ]);
        $legalConsentService->assertSubmittedVersion(
            $data['terms_version_id'],
            $versions['terms_of_sale'],
            'terms_version_id'
        );
        $legalConsentService->assertSubmittedVersion(
            $data['privacy_version_id'],
            $versions['privacy_policy'],
            'privacy_version_id'
        );

        $user = DB::transaction(function () use ($data, $versions, $legalConsentService): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'client',
            ]);

            $legalConsentService->recordAcceptance(
                $versions['terms_of_sale'],
                $user->id,
                null,
                'registration_terms'
            );
            $legalConsentService->recordAcceptance(
                $versions['privacy_policy'],
                $user->id,
                null,
                'registration_privacy'
            );
            MarketingConsent::create([
                'user_id' => $user->id,
                'granted' => (bool) ($data['marketing_consent'] ?? false),
                'source' => 'registration',
                'occurred_at' => now(),
            ]);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
