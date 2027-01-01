@extends('chorfinder.layout')
@section('titel', 'Conversation')
@section('inhalt')
<p class="cf-krumen"><a href="/chorfinder/nachrichten">‹ Messages</a></p>
<h1>{{ $kopf['gegenueber'] }}</h1>
<p class="cf-unter">
    @if($kopf['thema'])Enquiry about {{ $kopf['thema'] }}@endif
    @if($kopf['maskiert']) · <span class="cf-etikett">Sender anonymous</span>@elseif($kopf['anonym']) · <span class="cf-etikett">Profile revealed</span>@endif
</p>

<ol class="cf-verlauf" aria-live="polite">
    @foreach($verlauf as $m)
        <li class="{{ $m['mine'] ? 'cf-nachricht cf-nachricht--meine' : 'cf-nachricht' }}">
            <p class="cf-nachricht-kopf"><strong>{{ $m['sender'] }}</strong> <span class="cf-klein">{{ $m['sent_at']?->timezone(config('app.timezone'))->format('j M Y, H:i') }}</span></p>
            <p>{{ $m['body'] }}</p>
        </li>
    @endforeach
</ol>

@if($darfFreigeben)
    <form method="post" action="/chorfinder/nachrichten/{{ $k->id }}/freigeben" class="cf-formular cf-formular--zeile">
        @csrf
        <span>The team does not know your name yet.</span>
        <button class="cf-knopf cf-knopf--leise">Reveal profile</button>
    </form>
@endif

@if($gesperrt)
    <p class="cf-leer">You have blocked this conversation and can no longer send messages.</p>
@else
    <form method="post" action="/chorfinder/nachrichten/{{ $k->id }}/antwort" class="cf-formular">
        @csrf
        <label>Reply <textarea name="text" rows="3" required maxlength="10000">{{ old('text') }}</textarea></label>
        <button class="cf-knopf">Send</button>
    </form>
@endif
@endsection
