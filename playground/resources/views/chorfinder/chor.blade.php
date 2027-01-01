@extends('chorfinder.layout')
@section('titel', $chor['titel'])
@section('inhalt')
<p class="cf-krumen"><a href="/chorfinder/verzeichnis">‹ Directory</a></p>
<h1>{{ $chor['titel'] }}</h1>
<p class="cf-unter">{{ $chor['stadt'] }}@if($chor['art']) · {{ $chor['art'] }}@endif</p>
<p class="cf-lead">{{ $chor['text'] }}</p>
@if($chor['probe'])<p><strong>Rehearsal:</strong> {{ $chor['probe'] }}</p>@endif

<section class="cf-block">
@if($team)
    <h2>This profile belongs to a team</h2>
    <p>{{ $team->name }}, {{ $mitglieder }} {{ $mitglieder === 1 ? 'member' : 'members' }}. You can write to the team here.</p>
    @if($nutzer)
        <form method="post" action="/chorfinder/verzeichnis/{{ $id }}/nachricht" class="cf-formular">
            @csrf
            <label>Your message <textarea name="text" rows="4" required maxlength="10000">{{ old('text') }}</textarea></label>
            <label class="cf-haken"><input type="checkbox" name="anonym" value="1" @checked(old('anonym'))> Ask anonymously. The team sees an anonymous sender until you reveal your profile.</label>
            <button class="cf-knopf">Send</button>
        </form>
    @else
        <p class="cf-leer">Pick a demo person at the top to write.</p>
    @endif
@else
    <h2>This profile has no owner yet</h2>
    @if($anspruch)
        <p>
            Your claim from {{ $anspruch->created_at->format('j M Y, H:i') }}:
            <span class="cf-status cf-status--{{ $anspruch->status }}">{{ ['pending' => 'open', 'approved' => 'approved', 'rejected' => 'rejected', 'withdrawn' => 'withdrawn'][$anspruch->status] ?? $anspruch->status }}</span>
            @if($anspruch->decision_note)<br><em>"{{ $anspruch->decision_note }}"</em>@endif
        </p>
        <p><a href="/chorfinder/verzeichnis/ansprueche">View all claims</a></p>
    @elseif($nutzer)
        <p>Do you direct this choir? Submit a claim. A moderator reviews it; approving it creates a team with you as owner and links the profile to it.</p>
        <form method="post" action="/chorfinder/verzeichnis/{{ $id }}/anspruch" class="cf-formular">
            @csrf
            <label>Reason (at least 20 characters) <textarea name="begruendung" rows="4" required minlength="20" maxlength="2000">{{ old('begruendung') }}</textarea></label>
            <label>Contact for questions <input type="text" name="kontakt" required minlength="3" maxlength="255" value="{{ old('kontakt') }}"></label>
            <button class="cf-knopf">Submit claim</button>
        </form>
        <p class="cf-klein">This demo allows at most two claims per account and day.</p>
    @else
        <p class="cf-leer">Pick a demo person at the top to claim this profile.</p>
    @endif
@endif
</section>
@endsection
