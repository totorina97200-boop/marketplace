<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight" style="color:#bd984e;">
            Gestion de la page Contact
        </h2>
    </x-slot>

    <div class="px-4 py-10 sm:px-6 lg:px-8" style="background:#111111;min-height:80vh;color:#ffffff;">
        <div class="mx-auto max-w-5xl space-y-8">
            @if(session('success'))
                <div class="rounded-xl p-4" style="background:#17351f;color:#c4e7cd;" role="status">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-xl p-4" style="background:#421f1f;color:#ffc9c9;" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-xl p-4" style="background:#421f1f;color:#ffc9c9;" role="alert">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h1 class="text-2xl font-bold" style="color:#bd984e;">Informations affichées publiquement</h1>
                <p class="mt-2 text-sm" style="color:#aaaaaa;">
                    Modifiez les coordonnées, le texte de présentation et les informations visibles sur la page Contact.
                </p>

                @php
                    $socialLinks = old('social_links', $settings->social_links ?? []);
                    $socialLinks = is_array($socialLinks)
                        ? array_filter($socialLinks, fn ($socialLink) => is_array($socialLink))
                        : ($settings->social_links ?? []);
                @endphp
                <form method="POST" action="{{ route('admin.contact.update') }}" class="mt-6 space-y-6">
                    @csrf
                    @method('PATCH')

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <label for="company_name" class="mb-2 block font-semibold" style="color:#e8d5ae;">Nom de l'entreprise ou de la plateforme</label>
                            <input id="company_name" name="company_name" value="{{ old('company_name', $settings->company_name) }}"
                                   required maxlength="150" class="w-full rounded-xl">
                        </div>
                        <div>
                            <label for="title" class="mb-2 block font-semibold" style="color:#e8d5ae;">Titre de la page</label>
                            <input id="title" name="title" value="{{ old('title', $settings->title) }}"
                                   required maxlength="150" class="w-full rounded-xl">
                        </div>
                    </div>

                    <div>
                        <label for="instructions" class="mb-2 block font-semibold" style="color:#e8d5ae;">Texte de présentation</label>
                        <textarea id="instructions" name="instructions" required maxlength="2000" rows="4"
                                  class="w-full rounded-xl">{{ old('instructions', $settings->instructions) }}</textarea>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <label for="recipient_email" class="mb-2 block font-semibold" style="color:#e8d5ae;">Adresse e-mail</label>
                            <input id="recipient_email" name="recipient_email" type="email"
                                   value="{{ old('recipient_email', $settings->recipient_email) }}"
                                   maxlength="255" class="w-full rounded-xl">
                        </div>
                        <div>
                            <label for="phone" class="mb-2 block font-semibold" style="color:#e8d5ae;">Téléphone</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone', $settings->phone) }}"
                                   maxlength="50" class="w-full rounded-xl">
                        </div>
                    </div>

                    <div>
                        <label for="postal_address" class="mb-2 block font-semibold" style="color:#e8d5ae;">Adresse postale</label>
                        <textarea id="postal_address" name="postal_address" maxlength="1000" rows="3"
                                  class="w-full rounded-xl">{{ old('postal_address', $settings->postal_address) }}</textarea>
                    </div>

                    <div>
                        <label for="availability_hours" class="mb-2 block font-semibold" style="color:#e8d5ae;">Horaires de disponibilité</label>
                        <textarea id="availability_hours" name="availability_hours" maxlength="255" rows="2"
                                  class="w-full rounded-xl">{{ old('availability_hours', $settings->availability_hours) }}</textarea>
                    </div>

                    <fieldset class="space-y-3">
                        <legend class="mb-3 font-semibold" style="color:#e8d5ae;">Informations visibles sur la page publique</legend>
                        @foreach([
                            'show_email' => 'Afficher l’adresse e-mail',
                            'show_phone' => 'Afficher le téléphone',
                            'show_address' => 'Afficher l’adresse postale',
                            'show_hours' => 'Afficher les horaires',
                            'show_social_links' => 'Afficher les réseaux sociaux',
                        ] as $field => $label)
                            <label class="flex items-center gap-3 text-sm" for="{{ $field }}">
                                <input id="{{ $field }}" name="{{ $field }}" type="checkbox" value="1"
                                       @checked(old($field, $settings->{$field}))
                                       class="rounded border-gray-600 bg-gray-900" style="accent-color:#bd984e;">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </fieldset>

                    <fieldset>
                        <legend class="font-semibold" style="color:#e8d5ae;">Réseaux sociaux</legend>
                        <p class="mt-1 text-sm" style="color:#aaaaaa;">
                            Ajoutez jusqu'à 10 liens HTTPS vers vos profils publics.
                        </p>
                        <div id="social-links" class="mt-4 space-y-4">
                            @foreach($socialLinks as $index => $socialLink)
                                <div class="social-link-row grid grid-cols-1 items-end gap-3 rounded-xl border border-gray-700 p-4 sm:grid-cols-[1fr_2fr_auto]">
                                    <div>
                                        <label for="social-label-{{ $index }}" class="mb-2 block text-sm">Nom du réseau</label>
                                        <input id="social-label-{{ $index }}" name="social_links[{{ $index }}][label]"
                                               value="{{ $socialLink['label'] ?? '' }}" maxlength="80" class="w-full rounded-xl">
                                    </div>
                                    <div>
                                        <label for="social-url-{{ $index }}" class="mb-2 block text-sm">Lien HTTPS</label>
                                        <input id="social-url-{{ $index }}" name="social_links[{{ $index }}][url]"
                                               type="url" value="{{ $socialLink['url'] ?? '' }}" maxlength="2048" class="w-full rounded-xl">
                                    </div>
                                    <button type="button" class="remove-social-link rounded-xl border border-gray-600 px-4 py-3 text-sm">
                                        Supprimer
                                    </button>
                                </div>
                            @endforeach
                        </div>
                        <button id="add-social-link" type="button" class="mt-4 rounded-xl border px-4 py-2 text-sm font-semibold"
                                style="border-color:#bd984e;color:#bd984e;">
                            Ajouter un réseau social
                        </button>
                    </fieldset>

                    <button type="submit" class="rounded-xl px-5 py-3 font-bold"
                            style="background:#bd984e;color:#111111;">
                        Enregistrer les informations
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h2 class="text-xl font-bold" style="color:#bd984e;">Historique des réglages de contact</h2>
                <p class="mt-2 text-sm text-gray-400">Journal des administrateurs et champs modifiés; les anciennes valeurs personnelles ne sont pas dupliquées ici.</p>
                <div class="mt-4 space-y-3">
                    @forelse($events as $event)
                        <article class="rounded-xl border border-gray-700 p-4">
                            <div class="flex flex-wrap justify-between gap-2 text-sm">
                                <strong>{{ $event->actor?->name ?? 'Compte supprimé' }}</strong>
                                <time class="text-gray-400">{{ $event->created_at->format('d/m/Y H:i:s') }}</time>
                            </div>
                            <p class="mt-2 text-sm text-gray-300">Champs modifiés : {{ implode(', ', $event->changed_fields) }}</p>
                        </article>
                    @empty
                        <p class="text-sm text-gray-400">Aucune modification enregistrée.</p>
                    @endforelse
                </div>
            </section>

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h2 class="text-2xl font-bold" style="color:#bd984e;">Messages reçus</h2>
                <p class="mt-2 text-sm" style="color:#aaaaaa;">Les 50 messages les plus récents.</p>
                <div class="mt-5">
                    @forelse($submissions as $submission)
                        <article class="border-t border-gray-700 py-5">
                            <div class="flex flex-wrap justify-between gap-2">
                                <h3 class="font-bold">{{ $submission->subject }}</h3>
                                <time class="text-sm text-gray-400">{{ $submission->created_at->format('d/m/Y H:i') }}</time>
                            </div>
                            <p class="mt-2 text-sm" style="color:#e8d5ae;">
                                {{ $submission->name }} ·
                                <a class="underline" style="color:#bd984e;" href="mailto:{{ $submission->email }}">{{ $submission->email }}</a>
                            </p>
                            <p class="mt-3 whitespace-pre-line text-sm" style="color:#cccccc;">{{ $submission->message }}</p>
                            <p class="mt-3 text-xs text-gray-400">
                                Notification e-mail :
                                @if($submission->mail_status === 'sent')
                                    envoyée à {{ $submission->recipient_email }}
                                @elseif($submission->mail_status === 'failed')
                                    échec d’envoi — le message reste dans cette boîte de réception
                                @elseif($submission->mail_status === 'pending')
                                    en cours d’envoi
                                @else
                                    destinataire non configuré lors de la réception
                                @endif
                            </p>
                            @if($submission->mail_last_error)
                                <p class="mt-2 text-xs text-red-300">{{ $submission->mail_last_error }}</p>
                            @endif
                            @if($submission->mail_status === 'failed' && $submission->recipient_email)
                                <form method="POST" action="{{ route('admin.contact.submissions.retry-email', $submission) }}" class="mt-3">
                                    @csrf
                                    <button class="rounded-lg border border-red-400 px-3 py-2 text-xs font-semibold text-red-200">
                                        Rejouer le courriel en échec
                                    </button>
                                </form>
                            @endif
                            @if($submission->mailEvents->isNotEmpty())
                                <details class="mt-3 text-xs text-gray-400">
                                    <summary class="cursor-pointer">Historique des tentatives ({{ $submission->mail_attempt_count }})</summary>
                                    <ul class="mt-2 space-y-1">
                                        @foreach($submission->mailEvents as $mailEvent)
                                            <li>
                                                {{ $mailEvent->created_at->format('d/m/Y H:i:s') }} · {{ $mailEvent->status }}
                                                @if($mailEvent->actor)
                                                    · {{ $mailEvent->actor->name }}
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </article>
                    @empty
                        <p class="text-gray-400">Aucun message reçu pour le moment.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>

    <script>
        const socialLinksContainer = document.getElementById('social-links');
        const existingSocialLinkIndexes = @json(array_keys($socialLinks));
        let nextSocialLinkIndex = 0;
        while (existingSocialLinkIndexes.includes(nextSocialLinkIndex)) {
            nextSocialLinkIndex++;
        }

        document.getElementById('add-social-link').addEventListener('click', () => {
            const index = nextSocialLinkIndex++;
            const row = document.createElement('div');
            row.className = 'social-link-row grid grid-cols-1 items-end gap-3 rounded-xl border border-gray-700 p-4 sm:grid-cols-[1fr_2fr_auto]';
            row.innerHTML = `
                <div>
                    <label for="social-label-${index}" class="mb-2 block text-sm">Nom du réseau</label>
                    <input id="social-label-${index}" name="social_links[${index}][label]" maxlength="80" class="w-full rounded-xl">
                </div>
                <div>
                    <label for="social-url-${index}" class="mb-2 block text-sm">Lien HTTPS</label>
                    <input id="social-url-${index}" name="social_links[${index}][url]" type="url" maxlength="2048" class="w-full rounded-xl">
                </div>
                <button type="button" class="remove-social-link rounded-xl border border-gray-600 px-4 py-3 text-sm">Supprimer</button>
            `;
            socialLinksContainer.append(row);
        });

        socialLinksContainer.addEventListener('click', (event) => {
            if (event.target instanceof Element && event.target.closest('.remove-social-link')) {
                event.target.closest('.social-link-row').remove();
            }
        });
    </script>
</x-app-layout>
