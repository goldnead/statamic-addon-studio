@extends('chorfinder.layout')
@section('titel', 'Messages')
@section('inhalt')
<h1>Messages</h1>
<p class="cf-lead">
    Conversations between people and teams. The text is stored encrypted in the database
    (<code>APP_KEY</code> of the demo). An anonymous enquiry shows the team only an anonymous sender.
</p>

@if(! $nutzer)
    <p class="cf-leer">Sign in at the top. <strong>Bea</strong> has three conversations (one anonymous), <strong>Tom</strong> and <strong>Lena</strong> lead teams and receive them.</p>
@else
    <ul class="cf-gespraeche">
        @forelse($zeilen as $z)
            <li>
                <a href="/chorfinder/nachrichten/{{ $z['id'] }}">
                    <span class="cf-gespraech-kopf">
                        <strong>{{ $z['gegenueber'] }}</strong>
                        @if($z['maskiert'])<span class="cf-etikett">anonymous</span>@endif
                        @if($z['markiert'])<span class="cf-etikett cf-etikett--warn">reported</span>@endif
                        @if($z['ungelesen'] > 0)<span class="cf-zahl">{{ $z['ungelesen'] }}</span>@endif
                    </span>
                    @if($z['thema'])<span class="cf-gespraech-thema">Enquiry about {{ $z['thema'] }}</span>@endif
                    <span class="cf-klein">{{ $z['zeit']?->format('j M Y, H:i') }}</span>
                </a>
            </li>
        @empty
            <li class="cf-leer">No conversations. Write to a team from the <a href="/chorfinder/verzeichnis">profile page</a> of a choir that already belongs to a team.</li>
        @endforelse
    </ul>
@endif
@endsection
