<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight" style="color:#bd984e;">Compte utilisateur</h2>
    </x-slot>

    <div class="min-h-screen bg-[#111111] px-4 py-10 text-white sm:px-6 lg:px-8">
        <div class="mx-auto max-w-5xl space-y-6">
            <a href="{{ route('admin.users.index') }}" class="text-sm underline" style="color:#bd984e;">← Retour aux utilisateurs</a>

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

            <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6 sm:p-8">
                <h1 class="text-2xl font-bold" style="color:#bd984e;">{{ $user->name }}</h1>
                <p class="mt-1 text-sm text-gray-400">Compte #{{ $user->id }} · Créé le {{ $user->created_at->format('d/m/Y') }}</p>
                <p class="mt-3 text-sm text-gray-300">Boutique associée : {{ $user->boutique?->nom ?? 'Aucune' }}</p>
                @if(! $user->is_active && $user->suspension_reason)
                    <p class="mt-2 text-sm text-red-300">Motif de suspension : {{ $user->suspension_reason }}</p>
                @endif

                <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-6 space-y-5">
                    @csrf
                    @method('PATCH')
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <label class="text-sm text-gray-300">
                            Nom
                            <input name="name" value="{{ old('name', $user->name) }}" required maxlength="255"
                                   class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                        </label>
                        <label class="text-sm text-gray-300">
                            Courriel
                            <input name="email" type="email" value="{{ old('email', $user->email) }}" required maxlength="255"
                                   class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                        </label>
                        <label class="text-sm text-gray-300">
                            Rôle
                            <select name="role" required class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                                @foreach(['client' => 'Client', 'commercant' => 'Commerçant', 'admin' => 'Administrateur'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="flex items-center gap-3 pt-6">
                            <input type="hidden" name="is_active" value="0">
                            <input id="is_active" name="is_active" type="checkbox" value="1"
                                   @checked((bool) old('is_active', $user->is_active))
                                   class="rounded border-gray-600 bg-gray-900">
                            <label for="is_active" class="text-sm text-gray-300">Compte actif</label>
                        </div>
                    </div>
                    <label class="block text-sm text-gray-300">
                        Motif si le compte est suspendu
                        <textarea name="suspension_reason" maxlength="500" rows="3"
                                  class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">{{ old('suspension_reason', $user->suspension_reason) }}</textarea>
                    </label>
                    <p class="text-xs text-gray-400">Les boutiques restent rattachées à leur propriétaire. Un compte commerçant ne peut pas être attribué à une autre boutique depuis cet écran.</p>
                    <button class="rounded-lg px-5 py-3 font-bold text-black" style="background:#bd984e;">Enregistrer et journaliser</button>
                </form>
            </section>

            <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6">
                <h2 class="text-xl font-bold" style="color:#bd984e;">Historique administratif</h2>
                <div class="mt-4 space-y-3">
                    @forelse($events as $event)
                        <article class="rounded-xl border border-gray-700 p-4">
                            <div class="flex flex-wrap justify-between gap-2 text-sm">
                                <strong>{{ $event->actor?->name ?? 'Compte supprimé' }} · {{ str_replace('_', ' ', $event->action) }}</strong>
                                <time class="text-gray-400">{{ $event->created_at->format('d/m/Y H:i:s') }}</time>
                            </div>
                            <dl class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
                                @foreach($event->changes as $field => $change)
                                    <div>
                                        <dt class="text-gray-400">{{ $field }}</dt>
                                        <dd class="break-words">{{ is_scalar($change['before'] ?? null) ? ($change['before'] ?? '—') : json_encode($change['before'] ?? null) }} → {{ is_scalar($change['after'] ?? null) ? ($change['after'] ?? '—') : json_encode($change['after'] ?? null) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </article>
                    @empty
                        <p class="text-sm text-gray-400">Aucune action administrative enregistrée.</p>
                    @endforelse
                </div>
                <div class="mt-4">{{ $events->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
