<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Centre juridique et consentements</h2>
    </x-slot>

    <main class="px-4 py-8">
        <div class="mx-auto grid max-w-7xl gap-8">
            @if(session('success'))
                <p class="rounded-lg bg-green-900 p-4 text-green-100">{{ session('success') }}</p>
            @endif
            @if($errors->any())
                <div class="rounded-lg bg-red-950 p-4 text-red-100">
                    @foreach($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h1 class="text-2xl font-bold text-white">Identité juridique et validation humaine</h1>
                <p class="mt-2 text-sm text-gray-300">
                    Les valeurs sont chiffrées en base. Renseigne uniquement des informations vérifiées par une personne autorisée; ne complète pas les champs par supposition.
                </p>
                @if($legalProfileMissing !== [])
                    <div class="mt-4 rounded border border-amber-700 p-4 text-amber-100" role="alert">
                        Profil incomplet — ces éléments doivent être renseignés et vérifiés avant publication :
                        <ul class="mt-2 list-inside list-disc">
                            @foreach($legalProfileMissing as $field)
                                <li>{{ str($field)->replace('legal_', '')->replace('_', ' ')->title() }}</li>
                            @endforeach
                        </ul>
                    </div>
                @elseif($siteConfiguration->legal_profile_verified_at)
                    <p class="mt-4 rounded border border-green-800 p-4 text-green-200">
                        Profil vérifié par {{ $siteConfiguration->legalProfileVerifier?->name ?? 'un compte indisponible' }}
                        le {{ $siteConfiguration->legal_profile_verified_at->format('d/m/Y H:i') }}.
                    </p>
                @else
                    <p class="mt-4 rounded border border-amber-700 p-4 text-amber-100" role="alert">
                        Le profil est complet mais non vérifié; aucune publication n’est autorisée.
                    </p>
                @endif
                <form method="POST" action="{{ route('admin.legal.profile.update') }}" class="mt-6 grid gap-4 md:grid-cols-2">
                    @csrf
                    @method('PATCH')
                    @foreach([
                        'legal_entity_name' => 'Nom légal de la personne ou entité responsable',
                        'legal_entity_address' => 'Adresse légale',
                        'legal_registration_number' => 'Immatriculation ou registre applicable',
                        'legal_tax_identifier' => 'Identifiant fiscal applicable',
                        'legal_mediator_name' => 'Médiateur ou dispositif de médiation applicable',
                        'legal_mediator_contact' => 'Coordonnées du médiateur ou dispositif',
                        'legal_hosting_provider' => 'Hébergeur',
                        'legal_hosting_contact' => 'Coordonnées de l’hébergeur',
                    ] as $field => $label)
                        <label class="grid gap-1">
                            <span>{{ $label }}</span>
                            <textarea name="{{ $field }}" rows="{{ $field === 'legal_entity_address' ? 3 : 2 }}" maxlength="2000">{{ old($field, $siteConfiguration->{$field}) }}</textarea>
                        </label>
                    @endforeach
                    <label class="flex items-start gap-3 md:col-span-2">
                        <input type="checkbox" name="legal_profile_confirmed" value="1" @checked(old('legal_profile_confirmed', $siteConfiguration->legal_profile_verified_at !== null))>
                        <span>J’ai vérifié chaque donnée ci-dessus à partir de sources autorisées et confirmé que les informations nécessaires sont renseignées. Je comprends que cette validation interne ne remplace pas un avis juridique.</span>
                    </label>
                    <button class="w-fit rounded bg-amber-500 px-4 py-2 font-semibold text-black md:col-span-2">Enregistrer le profil et son état de vérification</button>
                </form>
                <p class="mt-4 text-xs text-gray-400">
                    Les champs sans objet ne doivent être indiqués comme tels qu’après vérification humaine. Les brouillons et leur historique sont conservés.
                </p>
            </section>

            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h1 class="text-2xl font-bold text-white">Documents et versions</h1>
                <p class="mt-2 text-sm text-gray-300">
                    Le contenu et les informations d’identité doivent provenir de sources humaines autorisées. Cette interface ne génère ni ne valide de texte juridique.
                </p>

                @if(count($availableTypes) > 0)
                    <form method="POST" action="{{ route('admin.legal.documents.store') }}" class="mt-6 grid gap-4">
                        @csrf
                        <label class="grid gap-1">
                            <span>Type</span>
                            <select name="document_type" required>
                                @foreach($availableTypes as $type => $label)
                                    <option value="{{ $type }}" @selected(old('document_type') === $type)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1">
                            <span>Titre fourni par l’administrateur</span>
                            <input name="title" value="{{ old('title') }}" maxlength="255" required>
                        </label>
                        <label class="grid gap-1">
                            <span>Identifiant URL</span>
                            <input name="slug" value="{{ old('slug') }}" maxlength="100" pattern="[A-Za-z0-9-]+" required>
                        </label>
                        <label class="grid gap-1">
                            <span>Brouillon source (facultatif, non publié)</span>
                            <textarea name="content" rows="8" maxlength="200000">{{ old('content') }}</textarea>
                        </label>
                        <button class="w-fit rounded bg-amber-500 px-4 py-2 font-semibold text-black">Créer un brouillon</button>
                    </form>
                @endif

                <div class="mt-8 grid gap-6">
                    @forelse($documents as $document)
                        <article class="rounded-lg border border-gray-700 p-5">
                            <h2 class="text-lg font-bold">{{ $document->title }}</h2>
                            <p class="text-sm text-gray-400">
                                {{ $typeLabels[$document->document_type] ?? $document->document_type }}
                                · {{ $document->slug }}
                            </p>

                            <form method="POST" action="{{ route('admin.legal.versions.store', $document) }}" class="mt-4 grid gap-3">
                                @csrf
                                <label class="grid gap-1">
                                    <span>Créer une version brouillon — contenu fourni par l’équipe</span>
                                    <textarea name="content" rows="8" maxlength="200000"></textarea>
                                </label>
                                <button class="w-fit rounded border border-amber-500 px-4 py-2 text-amber-200">Enregistrer un nouveau brouillon</button>
                            </form>

                            <div class="mt-5 grid gap-4">
                                @foreach($document->versions as $version)
                                    <details class="rounded border border-gray-700 p-4">
                                        <summary class="cursor-pointer">
                                            Version {{ $version->version_number }} · {{ $version->status }}
                                            @if($version->effective_at)
                                                · effet {{ $version->effective_at->format('d/m/Y H:i') }}
                                            @endif
                                        </summary>
                                        <p class="mt-2 text-sm text-gray-400">
                                            Brouillon créé par {{ $version->creator?->name ?? 'compte indisponible' }}
                                            @if($version->published_at)
                                                · publié par {{ $version->publisher?->name ?? 'compte indisponible' }}
                                                le {{ $version->published_at->format('d/m/Y H:i') }}
                                            @endif
                                        </p>
                                        <div class="mt-3 flex flex-wrap gap-3">
                                            <a class="underline" href="{{ route('admin.legal.versions.preview', $version) }}">Prévisualiser</a>
                                            @if($version->published_at)
                                                <a class="underline" href="{{ route('legal.versions.show', [
                                                    'slug' => $document->slug,
                                                    'version' => $version->version_number,
                                                ]) }}">Voir la version publiée</a>
                                            @endif
                                        </div>
                                        @if($version->status === 'draft')
                                            <form method="POST" action="{{ route('admin.legal.versions.update', $version) }}" class="mt-4 grid gap-3">
                                                @csrf
                                                @method('PATCH')
                                                <label class="grid gap-1">
                                                    <span>Modifier le contenu du brouillon</span>
                                                    <textarea name="content" rows="8" maxlength="200000">{{ $version->content }}</textarea>
                                                </label>
                                                <button class="w-fit rounded border border-amber-500 px-4 py-2 text-amber-200">Enregistrer les modifications du brouillon</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.legal.versions.publish', $version) }}" class="mt-4 flex flex-wrap items-end gap-3">
                                                @csrf
                                                @method('PATCH')
                                                <label class="grid gap-1">
                                                    <span>Date d’effet</span>
                                                    <input type="datetime-local" name="effective_at" required>
                                                </label>
                                                <label class="flex max-w-xl items-start gap-2">
                                                    <input type="checkbox" name="human_review_confirmed" value="1" required>
                                                    <span>J’ai relu cette version et vérifié les informations juridiques et dates à partir de sources humaines autorisées.</span>
                                                </label>
                                                <button class="rounded bg-amber-500 px-4 py-2 font-semibold text-black">Publier cette version</button>
                                            </form>
                                        @elseif($version->status === 'published')
                                            <form method="POST" action="{{ route('admin.legal.versions.archive', $version) }}" class="mt-4">
                                                @csrf
                                                @method('PATCH')
                                                <button class="rounded border border-red-500 px-4 py-2 text-red-200">Retirer la publication (archive sans effacement; une version applicable de remplacement est requise)</button>
                                            </form>
                                        @endif
                                        @if($version->events->isNotEmpty())
                                            <ol class="mt-4 grid gap-2 text-sm text-gray-300">
                                                @foreach($version->events as $event)
                                                    <li>
                                                        {{ $event->created_at?->format('d/m/Y H:i:s') }}
                                                        · {{ $event->action }}
                                                        · {{ $event->actor?->name ?? 'acteur indisponible' }}
                                                        @if($event->metadata)
                                                            · {{ json_encode($event->metadata, JSON_UNESCAPED_UNICODE) }}
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ol>
                                        @endif
                                    </details>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <p class="rounded-lg border border-amber-700 p-4 text-amber-100">
                            Aucun document n’est configuré ou publié. Les parcours exigeant ces documents restent bloqués; cette page ne constitue pas une validation juridique.
                        </p>
                    @endforelse
                </div>
            </section>

            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h2 class="text-xl font-bold">Demandes relatives aux données</h2>
                <p class="mt-2 text-sm text-gray-300">
                    Le registre suit les demandes et les décisions humaines. Il ne réalise pas automatiquement une exportation, une rectification ou un effacement.
                </p>
                <div class="mt-5 grid gap-4">
                    @forelse($dataSubjectRequests as $subjectRequest)
                        <article class="rounded border border-gray-700 p-4">
                            <p class="font-semibold">
                                Référence {{ $subjectRequest->id }} · {{ $subjectRequest->request_type }} · {{ $subjectRequest->status }}
                            </p>
                            <p class="text-sm text-gray-300">{{ $subjectRequest->email }}</p>
                            <p class="mt-2 whitespace-pre-wrap text-sm">{{ $subjectRequest->details }}</p>
                            <p class="mt-2 text-xs text-gray-400">
                                Reçue {{ $subjectRequest->submitted_at->format('d/m/Y H:i') }}
                                @if($subjectRequest->requester)
                                    · compte #{{ $subjectRequest->requester->id }}
                                @endif
                            </p>
                            <form method="POST" action="{{ route('admin.legal.data-requests.update', $subjectRequest) }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                                @csrf
                                @method('PATCH')
                                <label class="grid gap-1">
                                    <span>Statut</span>
                                    <select name="status" required>
                                        @foreach(\App\Models\DataSubjectRequest::STATUSES as $status)
                                            <option value="{{ $status }}" @selected($subjectRequest->status === $status)>{{ $status }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="grid gap-1 sm:col-span-2">
                                    <span>Note interne (requise pour clôturer)</span>
                                    <textarea name="resolution_note" rows="2" maxlength="2000"></textarea>
                                </label>
                                <button class="w-fit rounded border border-amber-500 px-4 py-2 text-amber-200">Enregistrer la décision humaine</button>
                            </form>
                            @if($subjectRequest->resolution_note)
                                <p class="mt-3 text-sm text-gray-300">Note interne : {{ $subjectRequest->resolution_note }}</p>
                            @endif
                            @if($subjectRequest->events->isNotEmpty())
                                <ol class="mt-3 grid gap-1 text-xs text-gray-400">
                                    @foreach($subjectRequest->events as $event)
                                        <li>
                                            {{ $event->created_at?->format('d/m/Y H:i:s') }}
                                            · {{ $event->from_status ?? 'nouvelle' }} → {{ $event->to_status }}
                                            · {{ $event->actor?->name ?? 'demandeur' }}
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </article>
                    @empty
                        <p>Aucune demande enregistrée.</p>
                    @endforelse
                </div>
                {{ $dataSubjectRequests->links() }}
            </section>

            <section class="grid gap-6 rounded-xl border border-gray-700 bg-gray-900 p-6 lg:grid-cols-3">
                <div>
                    <h2 class="font-bold">Acceptations de documents</h2>
                    @forelse($acceptances as $acceptance)
                        <p class="mt-2 text-sm text-gray-300">
                            {{ $acceptance->accepted_at->format('d/m/Y H:i:s') }}
                            · {{ $acceptance->version->document->title }} v{{ $acceptance->version->version_number }}
                            · {{ $acceptance->purpose }}
                            · {{ $acceptance->user ? 'compte #'.$acceptance->user->id : 'invité' }}
                            @if($acceptance->commande_id) · commande #{{ $acceptance->commande_id }} @endif
                        </p>
                    @empty
                        <p class="mt-2 text-sm text-gray-400">Aucune acceptation enregistrée.</p>
                    @endforelse
                </div>
                <div>
                    <h2 class="font-bold">Consentement marketing (distinct)</h2>
                    @forelse($marketingConsents as $consent)
                        <p class="mt-2 text-sm text-gray-300">
                            {{ $consent->occurred_at->format('d/m/Y H:i:s') }}
                            · compte {{ $consent->user ? '#'.$consent->user->id : 'supprimé' }}
                            · {{ $consent->granted ? 'accordé' : 'refusé/retiré' }}
                            · {{ $consent->source }}
                        </p>
                    @empty
                        <p class="mt-2 text-sm text-gray-400">Aucun choix marketing enregistré.</p>
                    @endforelse
                </div>
                <div>
                    <h2 class="font-bold">Historique des préférences cookies</h2>
                    @forelse($cookieConsents as $consent)
                        <p class="mt-2 text-sm text-gray-300">
                            {{ $consent->created_at->format('d/m/Y H:i:s') }}
                            · {{ $consent->decision }}
                            · essentiels: oui
                            · analytiques: {{ $consent->preferences['analytics'] ? 'oui' : 'non' }}
                            · marketing: {{ $consent->preferences['marketing'] ? 'oui' : 'non' }}
                        </p>
                    @empty
                        <p class="mt-2 text-sm text-gray-400">Aucun choix cookies enregistré.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </main>
</x-app-layout>
