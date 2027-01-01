@extends('chorfinder.layout')
@section('titel', 'Notifications')
@php($statusText = ['pending' => 'waiting', 'retry' => 'retrying', 'accepted' => 'delivered', 'skipped' => 'skipped', 'cancelled' => 'cancelled', 'failed' => 'failed'])
@section('inhalt')
<h1>Notifications</h1>
<p class="cf-lead">
    Messages, comments and decisions trigger notifications (<code>statamic-notifications</code> 1.11.0).
    They are <strong>written, not sent</strong>: a command delivers them later, with retries.
    The demo emails end up in the system log, never at a real address.
</p>

<section class="cf-block">
    <h2>Queue</h2>
    <p>
        <strong>{{ $offen }}</strong> {{ $offen === 1 ? 'row is waiting' : 'rows are waiting' }} to be delivered.
        On a site the command <code>notifications:dispatch-pending</code> runs every minute; here you trigger it yourself.
    </p>
    <form method="post" action="/chorfinder/meldungen/zustellen" class="cf-formular cf-formular--zeile">
        @csrf
        <button class="cf-knopf">Deliver now</button>
    </form>

    <table class="cf-tabelle">
        <thead><tr><th>Notification</th><th>Channel</th><th>Status</th><th>Reason</th><th>Attempts</th></tr></thead>
        <tbody>
        @forelse($zeilen as $z)
            <tr>
                <td>{{ $z['nachricht'] }}</td>
                <td>{{ $z['kanal'] === 'in_app' ? 'In app' : 'Email' }}</td>
                <td><span class="cf-status cf-status--{{ $z['status'] }}">{{ $statusText[$z['status']] ?? $z['status'] }}</span></td>
                <td><code>{{ $z['code'] ?? '–' }}</code></td>
                <td>{{ $z['versuche'] }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="cf-leer">No delivery rows.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="cf-klein">"Skipped" means here: Bea turned off comment emails <em>after</em> the row was written. The setting is checked again at delivery time.</p>
</section>

<section class="cf-block">
    <h2>Your notifications</h2>
    @if(! $nutzer)
        <p class="cf-leer">Sign in at the top to see your own notifications. <strong>Bea</strong> has the most.</p>
    @else
        <ul class="cf-meldungen">
            @forelse($eigene as $m)
                <li class="{{ $m['gelesen'] ? '' : 'cf-ungelesen' }}">
                    @if($m['link'])<a href="{{ $m['link'] }}">{{ $m['text'] }}</a>@else{{ $m['text'] }}@endif
                    <span class="cf-klein">{{ $m['zeit']?->format('j M Y, H:i') }}</span>
                </li>
            @empty
                <li class="cf-leer">No notifications.</li>
            @endforelse
        </ul>

        <form method="post" action="/chorfinder/meldungen/mail" class="cf-formular cf-formular--zeile">
            @csrf
            <label class="cf-haken"><input type="checkbox" name="an" value="1" @checked($mailAn)> Email me about comments on my posts</label>
            <button class="cf-knopf cf-knopf--leise">Save</button>
        </form>
    @endif
</section>
@endsection
