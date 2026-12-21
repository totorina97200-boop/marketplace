<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight" style="color:#bd984e;">Modèles de courriels</h2>
    </x-slot>

    <div class="min-h-screen bg-[#111111] px-4 py-10 text-white sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl space-y-6">
            @if(session('success'))
                <p class="rounded-xl bg-green-950 p-4 text-green-200" role="status">{{ session('success') }}</p>
            @endif
            @if($errors->any())
                <div class="rounded-xl bg-red-950 p-4 text-red-200" role="alert">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6">
                <h1 class="text-2xl font-bold" style="color:#bd984e;">Textes des notifications transactionnelles</h1>
                <p class="mt-2 text-sm text-gray-300">Les valeurs de substitution sont limitées par type. Le contenu est rendu comme texte échappé; aucun code HTML ni code exécutable n’est accepté. Les destinataires restent déterminés par le parcours métier.</p>
                <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach($templates as $template)
                        <p class="rounded-xl border border-gray-700 p-4 text-sm">
                            <strong class="block" style="color:#e8d5ae;">{{ $template->label }}</strong>
                            Variables autorisées : {{ implode(', ', array_map(fn ($name) => '{{'.$name.'}}', \App\Models\EmailTemplate::PLACEHOLDERS[$template->template_key])) }}
                        </p>
                    @endforeach
                </div>
            </section>

            @foreach($templates as $template)
                <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6 sm:p-8">
                    <h2 class="text-xl font-bold" style="color:#bd984e;">{{ $template->label }}</h2>
                    <form method="POST" action="{{ route('admin.notifications.email-templates.update', $template) }}" class="mt-5 space-y-5">
                        @csrf
                        @method('PATCH')
                        <label class="block text-sm text-gray-300">
                            Objet
                            <input name="subject" value="{{ old('subject', $template->subject) }}" maxlength="255" required
                                   class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                        </label>
                        <label class="block text-sm text-gray-300">
                            Corps du courriel
                            <textarea name="body" rows="10" maxlength="10000" required
                                      class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 font-mono text-sm text-white">{{ old('body', $template->body) }}</textarea>
                        </label>
                        <button class="rounded-lg px-5 py-3 font-bold text-black" style="background:#bd984e;">Enregistrer le modèle</button>
                    </form>
                </section>
            @endforeach

            <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6">
                <h2 class="text-xl font-bold" style="color:#bd984e;">Historique des modifications</h2>
                <div class="mt-4 space-y-3">
                    @forelse($events as $event)
                        <article class="rounded-xl border border-gray-700 p-4">
                            <div class="flex flex-wrap justify-between gap-2 text-sm">
                                <strong>{{ $event->actor?->name ?? 'Compte supprimé' }} · {{ $event->template?->label ?? 'Modèle supprimé' }}</strong>
                                <time class="text-gray-400">{{ $event->created_at->format('d/m/Y H:i:s') }}</time>
                            </div>
                            <p class="mt-2 text-sm text-gray-300">Champs modifiés : {{ implode(', ', $event->changed_fields) }}</p>
                        </article>
                    @empty
                        <p class="text-sm text-gray-400">Aucune modification enregistrée.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
