<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight" style="color:#bd984e;">Gestion des utilisateurs</h2>
    </x-slot>

    <div class="min-h-screen bg-[#111111] px-4 py-10 text-white sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">
            @if(session('success'))
                <p class="rounded-xl bg-green-950 p-4 text-green-200" role="status">{{ session('success') }}</p>
            @endif

            <section class="rounded-2xl border border-gray-800 bg-[#1c1c1c] p-6">
                <h1 class="text-2xl font-bold" style="color:#bd984e;">Comptes et accès</h1>
                <p class="mt-2 text-sm text-gray-300">Les changements de profil, de rôle et de statut sont journalisés.</p>

                <form method="GET" action="{{ route('admin.users.index') }}" class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-4">
                    <label class="text-sm text-gray-300">
                        Recherche
                        <input name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"
                               class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                    </label>
                    <label class="text-sm text-gray-300">
                        Rôle
                        <select name="role" class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                            <option value="">Tous</option>
                            @foreach(['client' => 'Client', 'commercant' => 'Commerçant', 'admin' => 'Administrateur'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm text-gray-300">
                        État
                        <select name="status" class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 text-white">
                            <option value="">Tous</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Actifs</option>
                            <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspendus</option>
                        </select>
                    </label>
                    <div class="flex items-end gap-3">
                        <button class="rounded-lg px-4 py-2 font-semibold text-black" style="background:#bd984e;">Filtrer</button>
                        <a href="{{ route('admin.users.index') }}" class="rounded-lg border border-gray-600 px-4 py-2">Réinitialiser</a>
                    </div>
                </form>
            </section>

            <section class="overflow-hidden rounded-2xl border border-gray-800 bg-[#1c1c1c]">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="border-b border-gray-700 text-gray-300">
                            <tr>
                                <th class="p-4">Utilisateur</th>
                                <th class="p-4">Rôle</th>
                                <th class="p-4">Boutique</th>
                                <th class="p-4">Statut</th>
                                <th class="p-4"><span class="sr-only">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($users as $user)
                                <tr class="border-b border-gray-800">
                                    <td class="p-4">
                                        <span class="block font-semibold">{{ $user->name }}</span>
                                        <span class="text-gray-400">{{ $user->email }}</span>
                                    </td>
                                    <td class="p-4">{{ ['admin' => 'Administrateur', 'commercant' => 'Commerçant', 'client' => 'Client'][$user->role] ?? 'Inconnu' }}</td>
                                    <td class="p-4">{{ $user->boutique?->nom ?? '—' }}</td>
                                    <td class="p-4">
                                        <span class="{{ $user->is_active ? 'text-green-300' : 'text-red-300' }}">
                                            {{ $user->is_active ? 'Actif' : 'Suspendu' }}
                                        </span>
                                    </td>
                                    <td class="p-4 text-right">
                                        <a class="font-semibold underline" style="color:#bd984e;" href="{{ route('admin.users.show', $user) }}">Consulter</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="p-6 text-gray-400" colspan="5">Aucun utilisateur pour ces filtres.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4">{{ $users->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
