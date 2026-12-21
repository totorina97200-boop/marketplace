<!doctype html>
<html lang="fr">
<body>
    <p>
        @if(isset($trackingUrl))
            @php
                $escapedUrl = e($trackingUrl);
                $escapedBody = str_replace(
                    $escapedUrl,
                    '<a href="'.$escapedUrl.'">Suivre la commande</a>',
                    e($emailBody)
                );
            @endphp
            {!! nl2br($escapedBody) !!}
        @else
            {!! nl2br(e($emailBody)) !!}
        @endif
    </p>
</body>
</html>
