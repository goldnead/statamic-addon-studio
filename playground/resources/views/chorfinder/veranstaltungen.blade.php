@extends('chorfinder.layout')
@section('titel', 'Events')
@php($antworten = ['going' => 'Coming', 'interested' => 'Interested', 'not_going' => 'Not attending'])
@section('inhalt')
<h1>Events</h1>
<p class="cf-lead">
    RSVPs and programme (<code>statamic-events</code> 2.8.0). Everyone sees the counts, the names are only visible to
    someone with <code>manage events</code>: sign in to the <a href="/cp/auth/login">Control Panel</a> as Mira
    and reload this page.
</p>

@foreach($ereignisse as $x)
    <article class="cf-ereignis">
        <header>
            <h2>{{ $x['e']->title }}</h2>
            <p class="cf-unter">
                @if($x['wann']){{ $x['wann']->format('j M Y, H:i') }} @endif
                @if($x['wo']) · {{ $x['wo'] }}@endif
            </p>
        </header>
        @if($x['e']->description)<p>{{ $x['e']->description }}</p>@endif

        @if($x['programm'])
            <h3>Programme</h3>
            <ol class="cf-programm">
                @foreach($x['programm'] as $zeile)
                    <li><span>{{ $zeile['time'] }}</span> {{ $zeile['title'] }}</li>
                @endforeach
            </ol>
        @endif

        <h3>RSVPs</h3>
        <p class="cf-zusage-zahlen">{{ $x['tag'] }}</p>

        @if($nutzer)
            <form method="post" action="/chorfinder/veranstaltungen/{{ $x['e']->id }}/zusage" class="cf-zusage">
                @csrf
                @foreach($antworten as $schluessel => $name)
                    <button name="antwort" value="{{ $schluessel }}" class="cf-knopf cf-knopf--klein {{ $x['meine'] === $schluessel ? '' : 'cf-knopf--leise' }}" @if($x['meine'] === $schluessel) aria-pressed="true" @endif>{{ $name }}</button>
                @endforeach
                @if($x['meine'])<button name="antwort" value="remove" class="cf-link">Withdraw reply</button>@endif
            </form>
        @else
            <p class="cf-leer">Pick a demo person at the top to reply.</p>
        @endif

        @if($x['namen'])
            <details class="cf-code"><summary>Names (only with <code>manage events</code>)</summary>
                <ul>@foreach($x['namen'] as [$wer, $status])<li>{{ $wer }}: {{ $antworten[$status] ?? $status }}</li>@endforeach</ul>
            </details>
        @endif
    </article>
@endforeach
@endsection
