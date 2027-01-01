@extends('chorfinder.layout')
@section('titel', $raum->name)
@section('inhalt')
<p class="cf-krumen"><a href="/chorfinder/community">‹ Community</a></p>
<h1><span aria-hidden="true">{{ $raum->icon }}</span> {{ $raum->name }}</h1>
<p class="cf-lead">{{ $raum->description }}</p>

@include('chorfinder.partials.beitragsliste', ['liste' => $beitraege])
@if($beitraege->hasPages())
    <p class="cf-seiten">
        @if($beitraege->previousPageUrl())<a href="{{ $beitraege->previousPageUrl() }}">‹ newer</a>@endif
        <span>Page {{ $beitraege->currentPage() }} of {{ $beitraege->lastPage() }}</span>
        @if($beitraege->nextPageUrl())<a href="{{ $beitraege->nextPageUrl() }}">older ›</a>@endif
    </p>
@endif

<section class="cf-block">
    <h2>New post</h2>
    @if($nutzer)
        <form method="post" action="/chorfinder/community/{{ $raum->slug }}/beitrag" class="cf-formular">
            @csrf
            <label>Title <input type="text" name="titel" required maxlength="120" value="{{ old('titel') }}"></label>
            <label>Type
                <select name="kategorie">
                    @foreach($kategorien as $schluessel => $name)<option value="{{ $schluessel }}" @selected(old('kategorie', 'community') === $schluessel)>{{ $name }}</option>@endforeach
                </select>
            </label>
            <label>Text <textarea name="text" rows="5" required maxlength="5000">{{ old('text') }}</textarea></label>
            <button class="cf-knopf">Publish</button>
        </form>
    @else
        <p class="cf-leer">Pick a demo person at the top to write.</p>
    @endif
</section>
@endsection
