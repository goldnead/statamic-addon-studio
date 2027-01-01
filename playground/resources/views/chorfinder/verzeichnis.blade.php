@extends('chorfinder.layout')
@section('titel', 'Directory')
@section('inhalt')
<h1>Choir directory</h1>
<p class="cf-lead">All {{ $bestand }} profiles are made up. Two of them never show up in the search: one is hidden, one is private.</p>

<form method="get" action="/chorfinder/verzeichnis" class="cf-filter">
    <label>Name or city
        <input type="search" name="q" value="{{ $f['q'] }}" placeholder="e.g. Kammerchor">
    </label>
    <label>Within reach of
        <select name="ort">
            <option value="">anywhere</option>
            @foreach($orte as $schluessel => $name)
                <option value="{{ $schluessel }}" @selected($f['ort'] === $schluessel)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <label>up to
        <select name="radius">
            @foreach([25, 50, 100, 200, 400] as $km)
                <option value="{{ $km }}" @selected($f['radius'] === $km)>{{ $km }} km</option>
            @endforeach
        </select>
    </label>
    <label>Type
        <select name="art">
            <option value="">all</option>
            @foreach($arten as $schluessel => $name)
                <option value="{{ $schluessel }}" @selected($f['art'] === $schluessel)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <button class="cf-knopf">Search</button>
</form>

<div class="cf-ergebnis">{!! $ergebnis !!}</div>

<p class="cf-seitenlink">
    <a href="/chorfinder/verzeichnis/ansprueche">View claims</a> · Is one of these choirs yours? You can claim it on its profile page.
</p>

<details class="cf-code">
    <summary>The tag that renders this list</summary>
    <pre><code>{{ $tag }}</code></pre>
</details>
@endsection
