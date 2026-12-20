@unless(request()->cookie('cookie_consent_id'))
    <aside class="fixed inset-x-0 bottom-0 z-50 border-t border-gray-600 bg-gray-950 p-4 text-white shadow-2xl" aria-label="Préférences cookies">
        <div class="mx-auto grid max-w-6xl gap-4 md:grid-cols-[1fr_auto] md:items-center">
            <div>
                <p class="font-semibold">Préférences cookies</p>
                <p class="mt-1 text-sm text-gray-300">
                    Enregistre tes choix pour les catégories facultatives. Les choix ne prouvent pas qu’un outil de suivi est configuré. Consulte les
                    <a class="underline" href="{{ route('legal.index') }}">informations publiées</a>.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('cookie-consent.store') }}">
                    @csrf
                    <input type="hidden" name="choice" value="accept_all">
                    <button class="rounded bg-amber-500 px-3 py-2 text-sm font-semibold text-black">Tout accepter</button>
                </form>
                <form method="POST" action="{{ route('cookie-consent.store') }}">
                    @csrf
                    <input type="hidden" name="choice" value="reject_optional">
                    <button class="rounded border border-gray-500 px-3 py-2 text-sm">Tout refuser</button>
                </form>
                <details class="rounded border border-gray-500 px-3 py-2 text-sm">
                    <summary class="cursor-pointer">Personnaliser</summary>
                    <form method="POST" action="{{ route('cookie-consent.store') }}" class="mt-3 grid gap-3">
                        @csrf
                        <input type="hidden" name="choice" value="customize">
                        <label class="flex gap-2">
                            <input type="hidden" name="analytics" value="0">
                            <input type="checkbox" name="analytics" value="1">
                            <span>Catégorie analytique facultative</span>
                        </label>
                        <label class="flex gap-2">
                            <input type="hidden" name="marketing" value="0">
                            <input type="checkbox" name="marketing" value="1">
                            <span>Catégorie marketing facultative</span>
                        </label>
                        <button class="rounded bg-amber-500 px-3 py-2 font-semibold text-black">Enregistrer</button>
                    </form>
                </details>
            </div>
        </div>
    </aside>
@endunless
