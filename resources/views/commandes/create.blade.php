
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight" style="color: #bd984e;">
            🚚 Adresse de livraison
        </h2>
    </x-slot>

    <div class="py-12 px-4" style="background: #111111; min-height: 80vh;">
        <div class="max-w-3xl mx-auto">

            <div class="rounded-2xl shadow-xl p-6 sm:p-8"
                 style="background: #1c1c1c; border: 1px solid #333333;">

                <div class="text-center mb-8">
                    <div class="text-5xl mb-3">📦</div>

                    <h1 class="text-2xl font-bold" style="color: #ffffff;">
                        Où souhaites-tu recevoir ta commande ?
                    </h1>

                    <p class="mt-2" style="color: #aaaaaa;">
                        Renseigne tes coordonnées pour organiser la livraison.
                    </p>
                </div>

                @if ($errors->any())
                    <div class="p-4 mb-5 rounded-xl"
                         style="background: #481f1f; color: #ffaaaa;">
                        <strong>Attention, vérifie les informations suivantes :</strong>

                        <ul class="list-disc ml-5 mt-2">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if (session('error'))
                    <div class="p-4 mb-5 rounded-xl"
                         style="background: #481f1f; color: #ffaaaa;">
                        {{ session('error') }}
                    </div>
                @endif
                <form id="checkout-form" action="{{ route('commandes.store') }}" method="POST"
                      data-rates-url="{{ route('commandes.delivery-rates') }}">
                    @csrf
                    <input type="hidden" name="checkout_token" value="{{ $checkoutAttemptKey }}">

                    <section class="mb-8 rounded-xl p-5" style="background:#252525;border:1px solid #444;">
                        <h2 class="text-lg font-bold" style="color:#bd984e;">Récapitulatif</h2>
                        <div class="mt-4 space-y-3">
                            @foreach($articles as $article)
                                <div class="flex justify-between gap-4 text-sm">
                                    <span style="color:#fff;">
                                        {{ $article['produit']->nom }}
                                        @if($article['variante'])
                                            — {{ $article['variante']->nom }}
                                        @endif
                                        × {{ $article['quantite'] }}
                                    </span>
                                    <span class="whitespace-nowrap" style="color:#bd984e;">
                                        {{ number_format($article['sous_total'], 2, ',', ' ') }} €
                                    </span>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-4 flex justify-between border-t border-gray-600 pt-4 font-bold">
                            <span style="color:#fff;">Sous-total produits</span>
                            <span style="color:#bd984e;">{{ number_format($sousTotal, 2, ',', ' ') }} €</span>
                        </div>
                        <div class="mt-4 space-y-2 border-t border-gray-600 pt-4">
                            <p class="flex justify-between gap-4 text-sm" style="color:#ddd;">
                                <span>Frais de livraison</span>
                                <strong id="delivery-fee" style="color:#bd984e;">À calculer selon l’adresse</strong>
                            </p>
                            <p class="flex justify-between gap-4 font-bold" style="color:#fff;">
                                <span>Total à payer</span>
                                <strong id="order-total" style="color:#bd984e;">—</strong>
                            </p>
                        </div>
                        <p class="mt-2 text-sm" style="color:#aaa;">
                            Les frais et le total se mettent à jour automatiquement selon les tarifs disponibles.
                        </p>
                    </section>

                    <h2 class="mb-4 text-lg font-bold" style="color:#bd984e;">Coordonnées du client</h2>
                    <div class="mb-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <label for="first_name" class="mb-2 block font-semibold" style="color:#ffffff;">Prénom</label>
                            <input id="first_name" name="first_name" value="{{ old('first_name', $coordonnees['first_name'] ?? '') }}"
                                   autocomplete="given-name" required class="w-full rounded-xl">
                        </div>
                        <div>
                            <label for="last_name" class="mb-2 block font-semibold" style="color:#ffffff;">Nom</label>
                            <input id="last_name" name="last_name" value="{{ old('last_name', $coordonnees['last_name'] ?? '') }}"
                                   autocomplete="family-name" required class="w-full rounded-xl">
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="email" class="mb-2 block font-semibold" style="color:#ffffff;">Adresse e-mail</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $coordonnees['email'] ?? '') }}"
                               autocomplete="email" required class="w-full rounded-xl">
                    </div>

                    @guest
                        <fieldset class="mb-6 rounded-xl border border-gray-700 p-4">
                            <label for="create_account" class="flex items-center gap-3 font-semibold" style="color:#fff;">
                                <input id="create_account" name="create_account" type="checkbox" value="1"
                                       @checked(old('create_account')) class="rounded">
                                Créer un compte facultatif pendant la commande
                            </label>
                            <div id="account-password-fields" class="mt-4 hidden space-y-4">
                                <div>
                                    <label for="password" class="mb-2 block text-sm">Mot de passe (8 caractères minimum)</label>
                                    <input id="password" name="password" type="password" autocomplete="new-password" class="w-full rounded-xl">
                                </div>
                                <div>
                                    <label for="password_confirmation" class="mb-2 block text-sm">Confirmer le mot de passe</label>
                                    <input id="password_confirmation" name="password_confirmation" type="password"
                                           autocomplete="new-password" class="w-full rounded-xl">
                                </div>
                            </div>
                        </fieldset>
                    @endguest

                    <h2 class="mb-4 text-lg font-bold" style="color:#bd984e;">Adresse de livraison</h2>

                    <div class="mb-5">
                        <label for="telephone" class="block font-semibold mb-2"
                               style="color: #ffffff;">
                            Numéro de téléphone
                        </label>

                        <input
                            type="tel"
                            id="telephone"
                            name="telephone"
                            value="{{ old('telephone', $coordonnees['telephone'] ?? '') }}"
                            placeholder="Exemple : 0696 00 00 00"
                            required
                            autocomplete="tel"
                            class="w-full rounded-xl focus:ring-2"
                            style="background: #111111; color: #ffffff; border: 1px solid #555555; --tw-ring-color: #bd984e;"
                        >
                    </div>

                    <div class="mb-5">
                        <label for="adresse" class="block font-semibold mb-2"
                               style="color: #ffffff;">
                            Adresse complète
                        </label>

                        <input
                            type="text"
                            id="adresse"
                            name="adresse"
                            value="{{ old('adresse', $coordonnees['adresse'] ?? '') }}"
                            placeholder="Numéro et nom de rue"
                            required
                            autocomplete="address-line1"
                            class="w-full rounded-xl focus:ring-2"
                            style="background: #111111; color: #ffffff; border: 1px solid #555555; --tw-ring-color: #bd984e;"
                        >
                    </div>

                    <div class="mb-5">
                        <label for="complement_adresse" class="block font-semibold mb-2" style="color:#ffffff;">
                            Complément d'adresse (facultatif)
                        </label>
                        <input type="text" id="complement_adresse" name="complement_adresse"
                               value="{{ old('complement_adresse', $coordonnees['complement_adresse'] ?? '') }}"
                               autocomplete="address-line2" maxlength="255" class="w-full rounded-xl"
                               style="background:#111111;color:#ffffff;border:1px solid #555555;--tw-ring-color:#bd984e;">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-5">
                        <div>
                            <label for="code_postal" class="block font-semibold mb-2"
                                   style="color: #ffffff;">
                                Code postal
                            </label>

                            <input
                                type="text"
                                id="code_postal"
                                name="code_postal"
                                value="{{ old('code_postal', $coordonnees['code_postal'] ?? '') }}"
                                placeholder="Exemple : 97200"
                                required
                                autocomplete="postal-code"
                                class="w-full rounded-xl focus:ring-2"
                                style="background: #111111; color: #ffffff; border: 1px solid #555555; --tw-ring-color: #bd984e;"
                            >
                        </div>

                        <div>
                            <label for="ville" class="block font-semibold mb-2"
                                   style="color: #ffffff;">
                                Ville
                            </label>

                            <input
                                type="text"
                                id="ville"
                                name="ville"
                                value="{{ old('ville', $coordonnees['ville'] ?? '') }}"
                                placeholder="Exemple : Fort-de-France"
                                required
                                autocomplete="address-level2"
                                class="w-full rounded-xl focus:ring-2"
                                style="background: #111111; color: #ffffff; border: 1px solid #555555; --tw-ring-color: #bd984e;"
                            >
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="destination_code" class="block font-semibold mb-2"
                               style="color: #ffffff;">
                            Pays ou zone de livraison
                        </label>

                        <select id="destination_code" name="destination_code"
                            class="w-full rounded-xl focus:ring-2"
                            style="background: #111111; color: #ffffff; border: 1px solid #555555; --tw-ring-color: #bd984e;">
                            <option value="">Détection automatique par commune ou choisir une destination</option>
                            @foreach($destinations as $destination)
                                <option value="{{ $destination->code }}" @selected(old('destination_code', $coordonnees['destination_code'] ?? '') === $destination->code)>
                                    {{ $destination->name }} — {{ $destination->region }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-2 text-sm" style="color:#aaa;">
                            La zone est détectée si une seule destination possède un tarif configuré pour cette commune.
                            Si plusieurs zones correspondent, choisis la destination.
                        </p>
                        @if($destinations->isEmpty())
                            <p class="mt-2 text-sm" style="color:#f3d58b;">
                                La livraison n’est pas encore disponible. Aucune destination avec des tarifs actifs n’est configurée.
                            </p>
                        @endif
                    </div>

                    <div class="mb-5">
                        <label for="delivery_mode" class="block font-semibold mb-2" style="color:#fff;">
                            Mode de livraison
                        </label>
                        <select id="delivery_mode" name="delivery_mode" required disabled
                                data-old-mode="{{ old('delivery_mode', '') }}"
                                class="w-full rounded-xl focus:ring-2"
                                style="background:#111;color:#fff;border:1px solid #555;--tw-ring-color:#bd984e;">
                            <option value="">Renseigne ton adresse pour voir les modes disponibles</option>
                        </select>
                    </div>

                    <div class="rounded-xl p-4 mb-5" style="background:#252525;border:1px solid #444;">
                        <p id="quote-message" class="mt-3 text-sm" style="color:#ddd;" aria-live="polite">
                            Complète ta ville et ton code postal pour détecter les zones disponibles et afficher les tarifs.
                        </p>
                    </div>

                    <div class="rounded-xl p-4 mb-6"
                         style="background: #252525; border: 1px solid #444444;">
                        <p class="text-sm" style="color: #bd984e;">
                            🔒 Vérifie bien ton adresse et ton numéro de téléphone avant de confirmer ta commande.
                        </p>
                    </div>

                    <button id="submit-order" disabled
                        type="submit"
                        class="w-full px-6 py-4 rounded-xl font-bold text-base transition"
                        style="background: #555; color: #aaa;">
                        Confirmer ma commande →
                    </button>
                </form>

                <script>
                    (() => {
                        const form = document.getElementById('checkout-form');
                        const quoteMessage = document.getElementById('quote-message');
                        const submitButton = document.getElementById('submit-order');
                        const destinationSelect = form.elements.destination_code;
                        const modeSelect = form.elements.delivery_mode;
                        const deliveryFee = document.getElementById('delivery-fee');
                        const orderTotal = document.getElementById('order-total');
                        let quoteKey = null;
                        let requestVersion = 0;
                        let refreshTimeout = null;

                        const accountCheckbox = document.getElementById('create_account');
                        const accountPasswordFields = document.getElementById('account-password-fields');
                        if (accountCheckbox && accountPasswordFields) {
                            const updateAccountFields = () => {
                                accountPasswordFields.classList.toggle('hidden', !accountCheckbox.checked);
                                accountPasswordFields.querySelectorAll('input').forEach((input) => {
                                    input.required = accountCheckbox.checked;
                                });
                            };
                            accountCheckbox.addEventListener('change', updateAccountFields);
                            updateAccountFields();
                        }

                        const currentKey = () => [
                            form.elements.destination_code.value,
                            modeSelect.value,
                            form.elements.ville.value.trim().toLowerCase(),
                            form.elements.code_postal.value.trim().toLowerCase()
                        ].join('|');

                        const invalidateQuote = (message) => {
                            quoteKey = null;
                            submitButton.disabled = true;
                            submitButton.style.background = '#555';
                            submitButton.style.color = '#aaa';
                            deliveryFee.textContent = '—';
                            orderTotal.textContent = '—';
                            if (message) {
                                quoteMessage.textContent = message;
                            }
                        };

                        const hasCompleteAddress = () => Boolean(
                            form.elements.ville.value.trim() &&
                            form.elements.code_postal.value.trim()
                        );

                        const formatAmount = (amount, currency) => new Intl.NumberFormat(undefined, {
                            style: 'currency',
                            currency: currency.toUpperCase()
                        }).format(Number(amount));

                        const showQuote = (result) => {
                            const currency = result.currency;
                            deliveryFee.textContent = formatAmount(result.delivery_fee, currency);
                            orderTotal.textContent = formatAmount(result.total, currency);
                            quoteMessage.textContent =
                                `${result.destination_detected ? `Zone reconnue : ${result.destination_name} · ` : ''}` +
                                `${result.mode === 'express' ? 'Livraison express' : 'Livraison normale'} · ` +
                                `${result.service} · délai estimé ${result.minimum_days}–${result.maximum_days} jours.`;
                            quoteKey = currentKey();
                            submitButton.disabled = false;
                            submitButton.style.background = '#bd984e';
                            submitButton.style.color = '#111';
                        };

                        const requestRates = async (mode = '') => {
                            const version = ++requestVersion;
                            quoteMessage.textContent = 'Mise à jour des tarifs de livraison…';

                            const response = await fetch(form.dataset.ratesUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': form.elements._token.value
                                },
                                body: JSON.stringify({
                                    destination_code: destinationSelect.value || null,
                                    delivery_mode: mode || null,
                                    ville: form.elements.ville.value,
                                    code_postal: form.elements.code_postal.value
                                })
                            });
                            const result = await response.json();
                            if (version !== requestVersion) {
                                return;
                            }
                            if (!response.ok) {
                                throw new Error(Object.values(result.errors || {}).flat().join(' '));
                            }

                            if (!mode) {
                                const previousMode = modeSelect.dataset.oldMode || modeSelect.value;
                                const availableModes = result.available_modes || [];
                                modeSelect.replaceChildren();
                                availableModes.forEach((availableMode) => {
                                    const option = document.createElement('option');
                                    option.value = availableMode.mode;
                                    option.textContent =
                                        `${availableMode.mode === 'express' ? 'Express' : 'Normale'} — ` +
                                        `${availableMode.label} — ${formatAmount(availableMode.delivery_fee, result.currency)}`;
                                    modeSelect.append(option);
                                });
                                modeSelect.disabled = availableModes.length === 0;
                                if (availableModes.length === 0) {
                                    throw new Error('La livraison n’est pas disponible pour cette adresse.');
                                }
                                if (result.destination_detected) {
                                    destinationSelect.value = result.destination_code;
                                    destinationSelect.dataset.autoDetected = 'true';
                                } else {
                                    destinationSelect.dataset.autoDetected = '';
                                }
                                const chosenMode = availableModes.some((option) => option.mode === previousMode)
                                    ? previousMode
                                    : result.mode;
                                modeSelect.value = chosenMode;
                                modeSelect.dataset.oldMode = '';
                                if (chosenMode !== result.mode) {
                                    return requestRates(chosenMode);
                                }
                            }

                            showQuote(result);
                        };

                        const refreshRates = () => {
                            window.clearTimeout(refreshTimeout);
                            requestVersion++;
                            invalidateQuote();
                            if (destinationSelect.dataset.autoDetected === 'true') {
                                destinationSelect.value = '';
                                destinationSelect.dataset.autoDetected = '';
                            }
                            if (!hasCompleteAddress()) {
                                modeSelect.disabled = true;
                                quoteMessage.textContent =
                                    'Complète ta ville et ton code postal pour détecter les zones disponibles et afficher les modes.';
                                return;
                            }
                            modeSelect.disabled = true;
                            quoteMessage.textContent = 'Recherche des modes et tarifs disponibles…';
                            refreshTimeout = window.setTimeout(async () => {
                                try {
                                    await requestRates();
                                } catch (error) {
                                    modeSelect.replaceChildren(new Option('Aucun mode disponible', ''));
                                    modeSelect.disabled = true;
                                    invalidateQuote(error.message || 'La livraison n’est pas disponible pour cette adresse.');
                                }
                            }, 500);
                        };

                        destinationSelect.addEventListener('change', () => {
                            destinationSelect.dataset.autoDetected = '';
                            refreshRates();
                        });
                        ['ville', 'code_postal'].forEach((name) => {
                            form.elements[name].addEventListener('change', refreshRates);
                            form.elements[name].addEventListener('input', refreshRates);
                        });

                        modeSelect.addEventListener('change', async () => {
                            requestVersion++;
                            invalidateQuote();
                            if (!modeSelect.value) {
                                return;
                            }
                            try {
                                await requestRates(modeSelect.value);
                            } catch (error) {
                                invalidateQuote(error.message || 'Ce mode de livraison n’est pas disponible.');
                            }
                        });

                        if (hasCompleteAddress()) {
                            refreshRates();
                        }

                        form.addEventListener('submit', (event) => {
                            if (!quoteKey || quoteKey !== currentKey()) {
                                event.preventDefault();
                                refreshRates();
                            }
                        });
                    })();
                </script>

                <div class="text-center mt-6">
                    <a href="{{ route('panier.index') }}"
                       class="font-semibold"
                       style="color: #bd984e;">
                        ← Retour au panier
                    </a>
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
