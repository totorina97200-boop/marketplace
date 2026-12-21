
<x-guest-layout>

    <div class="min-h-screen flex items-center justify-center bg-[#f5f0e8] px-4 py-12">

        <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-8">

            <div class="text-center mb-8">
                <div class="text-4xl mb-3">🏪</div>

                <h1 class="text-2xl font-bold text-[#76533b]">
                    {{ config('app.name') }}
                </h1>

                <h2 class="text-xl font-semibold text-[#44352b] mt-4">
                    Crée ton compte !
                </h2>

                <p class="text-gray-500 text-sm mt-2">
                    Rejoins notre marketplace et découvre toutes nos boutiques.
                </p>
            </div>

            <form method="POST" action="{{ route('register') }}">
                @csrf

                <!-- Nom -->
                <div>
                    <x-input-label for="name" value="Nom complet" class="text-[#44352b]" />

                    <x-text-input
                        id="name"
                        class="block mt-2 w-full rounded-lg border-gray-300 focus:border-[#9b713f] focus:ring-[#9b713f]"
                        type="text"
                        name="name"
                        :value="old('name')"
                        required
                        autofocus
                        autocomplete="name"
                        placeholder="Ton nom complet"
                    />

                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                <!-- Email -->
                <div class="mt-5">
                    <x-input-label for="email" value="Adresse email" class="text-[#44352b]" />

                    <x-text-input
                        id="email"
                        class="block mt-2 w-full rounded-lg border-gray-300 focus:border-[#9b713f] focus:ring-[#9b713f]"
                        type="email"
                        name="email"
                        :value="old('email')"
                        required
                        autocomplete="username"
                        placeholder="exemple@email.com"
                    />

                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <!-- Mot de passe -->
                <div class="mt-5">
                    <x-input-label for="password" value="Mot de passe" class="text-[#44352b]" />

                    <x-text-input
                        id="password"
                        class="block mt-2 w-full rounded-lg border-gray-300 focus:border-[#9b713f] focus:ring-[#9b713f]"
                        type="password"
                        name="password"
                        required
                        autocomplete="new-password"
                        placeholder="Choisis un mot de passe"
                    />

                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <!-- Confirmation -->
                <div class="mt-5">
                    <x-input-label for="password_confirmation" value="Confirmer le mot de passe" class="text-[#44352b]" />

                    <x-text-input
                        id="password_confirmation"
                        class="block mt-2 w-full rounded-lg border-gray-300 focus:border-[#9b713f] focus:ring-[#9b713f]"
                        type="password"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder="Répète ton mot de passe"
                    />

                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                </div>

                @if($termsVersion && $privacyVersion)
                    <input type="hidden" name="terms_version_id" value="{{ $termsVersion->id }}">
                    <input type="hidden" name="privacy_version_id" value="{{ $privacyVersion->id }}">

                    <fieldset class="mt-6 space-y-4 rounded-lg border border-gray-200 p-4">
                        <legend class="px-2 text-sm font-semibold">Documents applicables</legend>
                        <label class="flex items-start gap-3 text-sm text-gray-700">
                            <input type="checkbox" name="terms_accepted" value="1" required @checked(old('terms_accepted'))>
                            <span>
                                J’accepte la version publiée des
                                <a href="{{ route('legal.versions.show', ['slug' => $termsVersion->document->slug, 'version' => $termsVersion->version_number]) }}">
                                    conditions de vente (v{{ $termsVersion->version_number }})
                                </a>.
                            </span>
                        </label>
                        <x-input-error :messages="$errors->get('terms_accepted')" />
                        <label class="flex items-start gap-3 text-sm text-gray-700">
                            <input type="checkbox" name="privacy_accepted" value="1" required @checked(old('privacy_accepted'))>
                            <span>
                                Je confirme avoir pris connaissance de la version publiée de la
                                <a href="{{ route('legal.versions.show', ['slug' => $privacyVersion->document->slug, 'version' => $privacyVersion->version_number]) }}">
                                    politique de confidentialité (v{{ $privacyVersion->version_number }})
                                </a>.
                            </span>
                        </label>
                        <x-input-error :messages="$errors->get('privacy_accepted')" />
                    </fieldset>

                    <label class="mt-4 flex items-start gap-3 text-sm text-gray-700">
                        <input type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent'))>
                        <span>J’accepte séparément de recevoir des communications marketing. Ce choix est facultatif et modifiable.</span>
                    </label>
                @else
                    <p class="mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                        L’inscription est suspendue : les documents applicables ne sont pas publiés. Aucun document manquant n’est présenté comme accepté ou validé.
                    </p>
                @endif

                <!-- Bouton inscription -->
                <div class="mt-7">
                    <button
                        type="submit"
                        @disabled(! $termsVersion || ! $privacyVersion)
                        class="w-full bg-[#76533b] hover:bg-[#5c402d] text-white font-bold py-3 rounded-lg transition duration-200"
                    >
                        Créer mon compte
                    </button>
                </div>

            </form>

            <div class="border-t border-gray-200 mt-7 pt-6 text-center">

                <p class="text-sm text-gray-600">
                    Tu as déjà un compte ?
                </p>

                <a
                    href="{{ route('login') }}"
                    class="inline-block mt-2 text-[#9b713f] font-bold hover:underline"
                >
                    Se connecter
                </a>

            </div>

            <div class="text-center mt-6">
                <a
                    href="{{ route('accueil') }}"
                    class="text-sm text-gray-500 hover:text-[#76533b]"
                >
                    ← Retour à l'accueil
                </a>
            </div>

        </div>

    </div>

</x-guest-layout>
