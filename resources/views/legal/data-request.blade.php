<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Demande relative aux données</h2>
    </x-slot>

    <main class="px-4 py-10">
        <div class="mx-auto max-w-2xl rounded-xl border border-gray-700 bg-gray-900 p-6">
            <p class="mb-5 text-sm text-gray-300">
                Le formulaire enregistre une demande pour examen humain. Il ne confirme pas son admissibilité ni son exécution automatique.
            </p>
            @if(session('success'))
                <p class="mb-4 rounded bg-green-900 p-4 text-green-100">{{ session('success') }}</p>
            @endif
            @if($errors->any())
                <div class="mb-4 rounded bg-red-950 p-4 text-red-100">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('legal.data-requests.store') }}" class="grid gap-4">
                @csrf
                <label class="grid gap-1">
                    <span>Adresse e-mail</span>
                    <input type="email" name="email" maxlength="255" value="{{ old('email', auth()->user()?->email) }}" required>
                </label>
                <label class="grid gap-1">
                    <span>Type de demande</span>
                    <select name="request_type" required>
                        @foreach($requestTypes as $type => $label)
                            <option value="{{ $type }}" @selected(old('request_type') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1">
                    <span>Informations utiles pour retrouver et traiter la demande</span>
                    <textarea name="details" minlength="10" maxlength="2000" rows="6" required>{{ old('details') }}</textarea>
                </label>
                <button class="w-fit rounded bg-amber-500 px-5 py-3 font-semibold text-black">Enregistrer la demande</button>
            </form>
            <a class="mt-6 inline-block underline" href="{{ route('legal.index') }}">Informations juridiques</a>
        </div>
    </main>
</x-app-layout>
