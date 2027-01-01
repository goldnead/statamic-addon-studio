@extends('chorfinder.layout')
@section('titel', 'Claims')
@php($statusText = ['pending' => 'open', 'approved' => 'approved', 'rejected' => 'rejected', 'withdrawn' => 'withdrawn'])
@section('inhalt')
<p class="cf-krumen"><a href="/chorfinder/verzeichnis">‹ Directory</a></p>
<h1>Claims on choir profiles</h1>
<p class="cf-lead">
    @if($moderation)
        You are a moderator and see all claims. You may decide any of them except your own.
    @elseif($nutzer)
        You see your own claims. Moderators decide them: sign in as "Moderation Chorfinder" at the top.
    @else
        Sign in at the top to see claims. Moderators see all of them.
    @endif
</p>

@forelse($zeilen as $z)
    <article class="cf-anspruch">
        <header>
            <h2><a href="/chorfinder/verzeichnis/{{ $z['chor_id'] }}">{{ $z['chor'] }}</a></h2>
            <span class="cf-status cf-status--{{ $z['status'] }}">{{ $statusText[$z['status']] ?? $z['status'] }}</span>
        </header>
        <p class="cf-klein">by {{ $z['wer'] }}, {{ $z['zeit']?->format('j M Y, H:i') }}@if($z['team']) · team "{{ $z['team'] }}" created @endif</p>
        <p>{{ $z['begruendung'] }}</p>
        <p class="cf-klein">Contact: {{ $z['kontakt'] }}</p>
        @if($z['notiz'])<p class="cf-klein">Decision: <em>{{ $z['notiz'] }}</em></p>@endif

        @if($moderation && $z['status'] === 'pending')
            <form method="post" action="/chorfinder/ansprueche/{{ $z['id'] }}/entscheiden" class="cf-formular cf-formular--zeile">
                @csrf
                <label>Note <input type="text" name="notiz" maxlength="2000" placeholder="required when rejecting"></label>
                <button class="cf-knopf" name="entscheidung" value="annehmen">Approve</button>
                <button class="cf-knopf cf-knopf--leise" name="entscheidung" value="ablehnen">Reject</button>
            </form>
        @endif
    </article>
@empty
    <p class="cf-leer">{{ $nutzer ? 'You have no claims yet.' : 'No claims yet.' }}</p>
@endforelse
@endsection
