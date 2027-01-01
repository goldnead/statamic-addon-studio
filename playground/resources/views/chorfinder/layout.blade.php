<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titel', 'Chorfinder') · Chorfinder demo</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@500&display=swap">
    <link rel="stylesheet" href="/marken/chorfinder.css">
</head>
<body class="cf">
@php($weiter = '/'.ltrim(request()->getRequestUri(), '/'))
<header class="cf-kopf">
    <div class="cf-breit cf-kopf-zeile">
        <a class="cf-marke" href="/chorfinder">Chorfinder <span class="cf-etikett">Demo</span></a>
        <nav class="cf-nav" aria-label="Sections">
            <a href="/chorfinder/verzeichnis" @class(['aktiv' => $aktiv === 'verzeichnis' || $aktiv === 'chor' || $aktiv === 'ansprueche'])>Directory</a>
            <a href="/chorfinder/nachrichten" @class(['aktiv' => $aktiv === 'postfach' || $aktiv === 'verlauf'])>Messages @if($ungelesen > 0)<span class="cf-zahl" title="unread">{{ $ungelesen }}</span>@endif</a>
            <a href="/chorfinder/community" @class(['aktiv' => in_array($aktiv, ['community', 'raum', 'beitrag'])])>Community</a>
            <a href="/chorfinder/veranstaltungen" @class(['aktiv' => $aktiv === 'veranstaltungen'])>Events</a>
            <a href="/chorfinder/meldungen" @class(['aktiv' => $aktiv === 'meldungen'])>Notifications</a>
        </nav>
    </div>
</header>

<div class="cf-person">
    <div class="cf-breit cf-person-zeile">
        @if($nutzer)
            <span>Signed in as <strong>{{ $nutzerName }}</strong>@if($moderation) <span class="cf-etikett">Moderator</span>@endif</span>
            <span class="cf-person-wechsel">
                @foreach($personen as $p)
                    @if(strtolower($nutzer->email()) !== strtolower(\App\Demo\SeedsChorfinder::email($p['schluessel'])))
                        <form method="post" action="/chorfinder/anmelden">@csrf<input type="hidden" name="weiter" value="{{ $weiter }}"><button name="person" value="{{ $p['schluessel'] }}" class="cf-link" title="{{ $p['rolle'] }}">as {{ explode(' ', $p['name'])[0] }}</button></form>
                    @endif
                @endforeach
                <form method="post" action="/chorfinder/abmelden">@csrf<input type="hidden" name="weiter" value="{{ $weiter }}"><button class="cf-link">sign out</button></form>
            </span>
        @else
            <span>You are not signed in. Pick a demo person to write, send requests and RSVP:</span>
            <span class="cf-person-wechsel">
                @foreach($personen as $p)
                    <form method="post" action="/chorfinder/anmelden">@csrf<input type="hidden" name="weiter" value="{{ $weiter }}"><button name="person" value="{{ $p['schluessel'] }}" class="cf-knopf cf-knopf--klein" title="{{ $p['rolle'] }}">{{ $p['name'] }}</button></form>
                @endforeach
            </span>
        @endif
    </div>
</div>

<main class="cf-breit cf-haupt">
    @if(session('ok'))<p class="cf-hinweis cf-hinweis--ok" role="status">{{ session('ok') }}</p>@endif
    @if(session('fehler'))<p class="cf-hinweis cf-hinweis--fehler" role="alert">{{ session('fehler') }}</p>@endif
    @if($errors->any())<p class="cf-hinweis cf-hinweis--fehler" role="alert">{{ $errors->first() }}</p>@endif

    @yield('inhalt')
</main>

<footer class="cf-fuss">
    <div class="cf-breit">
        <p>Everything here is made up: choirs, people, posts, messages. Only the cities are real. The demo resets every night at 03:17 UTC.</p>
        <p>Emails are not sent, they end up in the system log. Real time (Reverb) is not running in this demo; messages appear after a reload.</p>
        <p>
            <a href="/">Back to the demo home page</a> ·
            <a href="https://docs.adriangoldner.dev/directory/">Directory</a> ·
            <a href="https://docs.adriangoldner.dev/messaging/">Messaging</a> ·
            <a href="https://docs.adriangoldner.dev/community/">Community</a> ·
            <a href="https://docs.adriangoldner.dev/teams/claims">Claims</a> ·
            <a href="https://docs.adriangoldner.dev/events/rsvp">RSVPs</a> ·
            <a href="https://docs.adriangoldner.dev/notifications/deferred">Deferred delivery</a>
        </p>
    </div>
</footer>
</body>
</html>
