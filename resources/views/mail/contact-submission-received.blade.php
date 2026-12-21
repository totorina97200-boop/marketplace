<x-mail::message>
# Nouveau message de contact

**De :** {{ $submission->name }} ({{ $submission->email }})

**Sujet :** {{ $submission->subject }}

{{ $submission->message }}

Répondez directement à ce courriel pour contacter le visiteur.

— {{ config('app.name') }}
</x-mail::message>
