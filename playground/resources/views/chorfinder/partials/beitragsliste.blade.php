<ul class="cf-beitraege">
    @forelse($liste as $b)
        <li>
            <a class="cf-beitrag-titel" href="/chorfinder/community/beitrag/{{ $b['p']->id }}">{{ $b['p']->title !== '' ? $b['p']->title : 'Untitled' }}</a>
            @if($b['angeheftet'])<span class="cf-etikett">pinned</span>@endif
            <span class="cf-etikett cf-etikett--leise">{{ $b['kategorie'] }}</span>
            <p class="cf-klein">
                {{ $b['autor'] }}@if($b['team']) for {{ $b['team'] }}@endif
                @if(! empty($mitRaum) && $b['p']->room) · {{ $b['p']->room->name }}@endif
                · {{ $b['p']->published_at?->format('j M Y, H:i') }}
                · {{ $b['kommentare'] }} {{ $b['kommentare'] === 1 ? 'comment' : 'comments' }}
                · {{ $b['reaktionen'] }} {{ $b['reaktionen'] === 1 ? 'reaction' : 'reactions' }}
            </p>
        </li>
    @empty
        <li class="cf-leer">No posts yet.</li>
    @endforelse
</ul>
