@extends('chorfinder.layout')
@section('titel', 'Start')
@section('inhalt')
<section class="cf-hero">
    <p class="cf-vorspann">A made-up choir platform built on Statamic addons</p>
    <h1>Chorfinder: find choirs, get in touch, talk to each other.</h1>
    <p class="cf-lead">
        These pages only exist in the demo. They are built on six addons, three of which deliberately
        ship no public interface of their own. The pages only call their services; every rule (who may
        do what) lives in the addon.
    </p>
    <p class="cf-zahlen">
        <span><strong>{{ $zahlen['profile'] }}</strong> public choir profiles</span>
        <span><strong>{{ $zahlen['gespraeche'] }}</strong> conversations</span>
        <span><strong>{{ $zahlen['beitraege'] }}</strong> posts</span>
        <span><strong>{{ $zahlen['zusagen'] }}</strong> RSVPs</span>
    </p>
</section>

<section class="cf-block">
    <h2>Who are you?</h2>
    <p>Four people are available at the top. They have verified addresses but different roles. That changes what the pages offer.</p>
    <dl class="cf-personen">
        @foreach($personen as $p)
            <div>
                <dt>{{ $p['name'] }}</dt>
                <dd>{{ $p['rolle'] }}</dd>
                <form method="post" action="/chorfinder/anmelden">@csrf<input type="hidden" name="weiter" value="/chorfinder">
                    <button name="person" value="{{ $p['schluessel'] }}" class="cf-knopf cf-knopf--klein">Sign in as {{ explode(' ', $p['name'])[0] }}</button>
                </form>
            </div>
        @endforeach
    </dl>
</section>

<section class="cf-block">
    <h2>Six areas, six addons</h2>
    <div class="cf-raster">
        <a class="cf-kachel" href="/chorfinder/verzeichnis">
            <h3>Directory</h3>
            <p><code>statamic-directory</code> 0.1.1. Search by name, city and type, with a radius around six cities. The <code>&#123;&#123; directory:search &#125;&#125;</code> tag returns the list.</p>
        </a>
        <a class="cf-kachel" href="/chorfinder/verzeichnis/ansprueche">
            <h3>Claims</h3>
            <p><code>statamic-teams</code> 0.4.0. A choir claims its profile; a moderator decides, and approving creates the team. One claim is open.</p>
        </a>
        <a class="cf-kachel" href="/chorfinder/nachrichten">
            <h3>Messages</h3>
            <p><code>statamic-messaging</code> 0.1.1. Conversations with a team, anonymous or open, with "Reveal profile". Stored encrypted.</p>
        </a>
        <a class="cf-kachel" href="/chorfinder/community">
            <h3>Community</h3>
            <p><code>statamic-community</code> 0.1.1. Six rooms, posts, comments, reactions and a pinned post. One post is hidden.</p>
        </a>
        <a class="cf-kachel" href="/chorfinder/veranstaltungen">
            <h3>Events</h3>
            <p><code>statamic-events</code> 2.8.0. RSVPs ("coming", "interested", "not attending") with counts for everyone and names only for the calendar manager. Plus the programme.</p>
        </a>
        <a class="cf-kachel" href="/chorfinder/meldungen">
            <h3>Notifications</h3>
            <p><code>statamic-notifications</code> 1.11.0. Notifications go out with a delay; the queue shows delivered, skipped and pending.</p>
        </a>
    </div>
</section>

<section class="cf-block">
    <h2>In the Control Panel</h2>
    <p>
        The same data from the other side: <a href="/cp/auth/login">Control Panel</a> with
        <code>mira@nordlicht.beispiel</code> / <code>demo-local-password</code>. There you find
        <a href="/cp/directory">Directory</a>, <a href="/cp/messaging">Messages</a> (metadata only, never the text),
        <a href="/cp/community/posts">Community</a>, events with RSVPs and programme, and the teams.
    </p>
</section>
@endsection
