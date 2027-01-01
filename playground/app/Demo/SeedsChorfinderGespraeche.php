<?php

namespace App\Demo;

use Goldnead\Community\Models\Post;
use Goldnead\Community\Models\Room;
use Goldnead\Community\Services\CommentService;
use Goldnead\Community\Services\PostService;
use Goldnead\Community\Services\ReactionService;
use Goldnead\Community\Services\RoomService;
use Goldnead\Events\Models\Event;
use Goldnead\Events\Rsvps;
use Goldnead\IdentityContracts\Facades\IdentityContext;
use Goldnead\Messaging\Models\ConversationParticipant;
use Goldnead\Messaging\Services\ConversationService;
use Goldnead\Notifications\Facades\Notifications;
use Goldnead\Teams\Models\Team;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Statamic\Facades\User;

/**
 * Chorfinder, zweite Haelfte: Nachrichten, Community, Zusagen, Meldungen.
 *
 * Laeuft nach `SeedsChorfinder` (Konten, Profile, Teams entstehen dort). Alles
 * geht durch die Dienste der Addons, nie an ihnen vorbei: die Policies, die
 * Bereinigung der Texte und die Ereignisse (und damit die Meldungen) sollen so
 * laufen, wie sie im Betrieb laufen.
 *
 * Die Reihenfolge am Ende ist Absicht. Erst gehen die Meldungen hinaus, dann
 * stellt Bea Mails fuer Kommentare ab, dann kommen die letzten Aktionen. So
 * stehen in der Warteschlange alle drei Zustaende nebeneinander: zugestellt,
 * bewusst uebersprungen (`preference_disabled`) und offen. Alles Erfundene,
 * keine echte Person, keine Adresse ausser `.beispiel`.
 */
class SeedsChorfinderGespraeche
{
    /** @var array<string, \Statamic\Contracts\Auth\User> */
    protected array $u = [];

    /** @return array<string, int> */
    public function run(): array
    {
        foreach (array_keys(SeedsChorfinder::LEUTE) as $schluessel) {
            $this->u[$schluessel] = User::findByEmail(SeedsChorfinder::email($schluessel))
                ?? throw new \RuntimeException("Account $schluessel is missing, run SeedsChorfinder first.");
        }

        $this->nachrichten();
        $this->community();
        $this->termine();
        $this->meldungen();

        return [
            'chorfinder-gespraeche' => DB::table('conversations')->count(),
            'chorfinder-nachrichten' => DB::table('messages')->count(),
            'chorfinder-beitraege' => DB::table('community_posts')->count(),
            'chorfinder-kommentare' => DB::table('community_comments')->count(),
            'chorfinder-zusagen' => DB::table('event_rsvps')->count(),
            'chorfinder-zustellzeilen' => DB::table('notification_deliveries')->count(),
        ];
    }

    protected function nachrichten(): void
    {
        $c = app(ConversationService::class);
        $team = fn (string $name) => Team::query()->where('name', $name)->firstOrFail();
        $profil = fn (string $slug) => SeedsChorfinder::uuid('choir', $slug);

        // 1. Anonym angefragt, beantwortet, am Ende gibt sich Bea zu erkennen.
        $k = $c->start($this->u['bea'], $team('Kammerchor Alsterhain'),
            'Hello, I have sung alto for ten years, most recently in a church choir, and I am looking for a choir that also dares to sing contemporary music. Do you still have room in the alto, and may I come and listen once?',
            anonymous: true, subject: ['choir', $profil('kammerchor-alsterhain')]);
        $c->reply($k, $this->u['tom'], 'Hello! The alto is well covered, but you can come and listen any time. Wednesdays at 19:30 in the Gemeindesaal Eppendorf. Would you like to introduce yourself briefly?');
        $c->reply($k, $this->u['bea'], 'Gladly. I will drop by on Wednesday and say who I am then.');
        $c->shareProfile($k, $this->u['bea']);
        $c->markRead($k, $this->u['tom']);
        $c->reply($k, $this->u['mia'], 'I sit in the alto, I will save you a seat next to me. See you Wednesday!');

        // 2. Offen, an das Gospel-Team. Die letzte Zeile hat Lena noch nicht gelesen.
        $k = $c->start($this->u['bea'], $team('Elbtöne Gospelchor'),
            'Hi Lena, do you need to audition to join? I am usually more on the classical side.',
            subject: ['choir', $profil('elbtoene-gospelchor')]);
        $c->reply($k, $this->u['lena'], 'No audition. Just come to Kulturhaus Neustadt on Thursday at 19:00, the first rehearsal is free.');
        $c->markRead($k, $this->u['bea']);
        $c->reply($k, $this->u['bea'], 'Wonderful, see you Thursday!');

        // 3. Anonym und unbeantwortet, vom Team gemeldet: die Zeile fuer die Moderation.
        $k = $c->start($this->u['felix'], $team('Kammerchor Alsterhain'),
            'I need a choir RIGHT NOW, answer me by tomorrow! Anyone who does not answer is rude.',
            anonymous: true, subject: ['choir', $profil('kammerchor-alsterhain')]);
        ConversationParticipant::query()
            ->where('conversation_id', $k->id)
            ->where('user_id', (string) $this->u['tom']->id())
            ->update(['flagged' => true]);

        // 4. Von Person zu Person: Tom fragt Lena nach einem Satz.
        $k = $c->start($this->u['tom'], null,
            'Do you still have the mixed choir arrangement of "Wade in the Water" somewhere? I would like to try it out in spring.',
            recipientUser: $this->u['lena']);
        $c->reply($k, $this->u['lena'], 'It is in the choir library, I will send you the PDF tomorrow.');
        $c->markRead($k, $this->u['tom']);
    }

    protected function community(): void
    {
        $posts = app(PostService::class);
        $comments = app(CommentService::class);
        $reactions = app(ReactionService::class);
        $rooms = app(RoomService::class);

        $rooms->syncCurated();
        $raum = fn (string $slug) => Room::query()->where('slug', $slug)->firstOrFail();

        foreach (['bea', 'tom', 'lena', 'mia', 'felix'] as $wer) {
            $rooms->join($raum('community'), $this->u[$wer]);
        }
        $rooms->join($raum('stimme'), $this->u['bea']);
        $rooms->join($raum('chorleitung'), $this->u['tom']);
        $rooms->join($raum('chorleitung'), $this->u['lena']);

        $willkommen = $posts->create($this->u['moderation'],
            '<p>This is the <strong>demo</strong> of statamic-community. All rooms, posts and people are made up, and everything resets every night at 03:17 UTC.</p><p>Sign in above as one of the people and you can write, comment and react. As the moderator you also see what would need doing in the Control Panel.</p>',
            $raum('community'), 'community', '', 'Welcome to the demo');
        $rooms->pin($raum('community'), $willkommen);

        $hallo = $posts->create($this->u['bea'],
            '<p>Hello everyone, I am Bea and have sung alto for ten years. I moved to Hamburg and am looking for a choir that also sings contemporary music. Any tips on getting started?</p>',
            $raum('community'), 'community', 'Hamburg', 'Hello from Hamburg');

        $passion = $posts->create($this->u['tom'],
            '<p>For our Passion performance in spring we are looking for <strong>two or three tenors</strong>. Rehearsals Wednesdays at 19:30, Gemeindesaal Eppendorf. Reading music helps, and a trial month goes without saying.</p>',
            $raum('aushilfen'), 'offer', 'Hamburg', 'Tenors wanted for the Passion',
            Team::query()->where('name', 'Kammerchor Alsterhain')->first());

        $einsingen = $posts->create($this->u['lena'],
            '<p>I have been wondering for weeks: what really makes your warm-up better? For us it mostly helps <em>not</em> to start with scales, but with breath and yawning.</p><ul><li>Yawning with an open throat</li><li>Humming on "ng"</li><li>only then pitches</li></ul>',
            $raum('stimme'), 'question', '', 'Warm-ups: what makes the difference for you?');

        $passaggio = $posts->create($this->u['felix'],
            '<p>My tenor voice cracks in the passaggio around E4. Are there exercises you can recommend? I have sung in a choir for a year and have not had singing lessons yet.</p>',
            $raum('stimme'), 'question', '', 'My tenor voice cracks in the passaggio');

        $posts->create($this->u['mia'],
            '<p>I am collecting rounds to open rehearsals that work without sheet music. So far: "Dona nobis pacem", "Hallelujah" as a quodlibet and a tongue twister I wrote myself. Additions welcome.</p>',
            $raum('material'), 'community', '', 'Rounds to open a rehearsal');

        $posts->create($this->u['tom'],
            '<p>How much time do you give voice training in a 90-minute rehearsal? We are at 15 minutes and find that the programme still gets done. Is that a coincidence?</p>',
            $raum('chorleitung'), 'question', '', 'Rehearsal planning: how much voice training fits in?');

        $posts->create($this->u['jo'],
            "<p>This autumn I take over a men's choir with 14 singers. It has tradition, but few newcomers. What would you start with in the first three rehearsals?</p>",
            $raum('verein'), 'question', 'Freiburg', "Taking over a men's choir: where to start?");

        $posts->create($this->u['lena'],
            '<p>For this coming Sunday we are looking for <strong>an alto</strong> for the concert in the Kreuzkirche. Rehearsals Friday and Saturday. You know the piece or learn it quickly.</p>',
            $raum('aushilfen'), 'offer', 'Dresden', 'Alto wanted for Sunday');

        // Werbung, die die Moderation wieder ausblendet: Grund im CP sichtbar.
        $werbung = $posts->create($this->u['felix'],
            '<p>Cheap microphones for choir and band! Grab one now.</p>',
            $raum('material'), 'offer', '', 'Microphones at a giveaway price');
        $posts->hide($werbung, $this->u['moderation'], true, 'Advertising unrelated to the room.');

        // Kommentare, eine Ebene tief.
        $k1 = $comments->create($hallo, $this->u['tom'], '<p>Welcome, Bea! We sing on Wednesdays in the Gemeindesaal Eppendorf. Feel free to come and listen.</p>');
        $comments->create($hallo, $this->u['bea'], '<p>Thank you very much, I will be there on Wednesday!</p>', $k1);
        $comments->create($hallo, $this->u['mia'], '<p>I sit in the alto and look forward to meeting you.</p>');

        $comments->create($einsingen, $this->u['bea'], '<p>For us a song on "mmm" before any pitch helps. The voice gets softer straight away.</p>');
        $comments->create($einsingen, $this->u['tom'], '<p>Breath before tone, exactly. We start with a minute of silence, it changes the rehearsal.</p>');

        $c1 = $comments->create($passaggio, $this->u['lena'], '<p>A few one-to-one lessons with someone who teaches CVT are worth it. The passaggio is a matter of technique, not of effort.</p>');
        $comments->create($passaggio, $this->u['felix'], '<p>Thanks, I will try that.</p>', $c1);

        $comments->create($passion, $this->u['jo'], '<p>In case Freiburg does not work out: I will send you contacts from my choir federation.</p>');

        // Reaktionen. Eine je Konto und Ziel, eine zweite aendert die Art.
        foreach (['tom', 'lena', 'mia'] as $wer) {
            $reactions->react($willkommen, $this->u[$wer], 'like');
        }
        $reactions->react($hallo, $this->u['tom'], 'thanks');
        $reactions->react($hallo, $this->u['mia'], 'like');
        $reactions->react($einsingen, $this->u['bea'], 'helpful');
        $reactions->react($einsingen, $this->u['tom'], 'helpful');
        $reactions->react($passaggio, $this->u['lena'], 'thanks');
        $reactions->react($passion, $this->u['mia'], 'like');
        $reactions->react($k1, $this->u['bea'], 'thanks');
        $reactions->react($c1, $this->u['felix'], 'thanks');
        $reactions->react($c1, $this->u['bea'], 'helpful');

        // Spaeter im Lauf zugesagt: ein Beitrag, der noch niemand kommentiert hat.
        $this->kommentarZiel = $hallo;
    }

    /** Der Beitrag, unter den am Ende noch ein Kommentar kommt. */
    protected ?Post $kommentarZiel = null;

    protected function termine(): void
    {
        $program = [
            'probenwochenende-nordchoere' => [
                ['time' => 'Fri 18:00', 'title' => 'Arrival and dinner together'],
                ['time' => 'Fri 20:00', 'title' => 'Warm-up with the whole group'],
                ['time' => 'Sat 09:30', 'title' => 'Voice training in small groups'],
                ['time' => 'Sat 14:00', 'title' => "Rehearsal: the Nordchöre programme"],
                ['time' => 'Sat 19:30', 'title' => 'Open singing in the garden'],
                ['time' => 'Sun 10:30', 'title' => 'Closing concert at the parish hall'],
            ],
            'tiefdruck-tour' => [
                ['time' => '18:00', 'title' => 'Doors open'],
                ['time' => '19:00', 'title' => 'Support act'],
                ['time' => '20:00', 'title' => 'Tiefdruck, first half'],
                ['time' => '21:15', 'title' => 'Interval'],
                ['time' => '21:45', 'title' => 'Tiefdruck, second half and encores'],
            ],
            'stimmwerkstatt-vier-abende' => [
                ['time' => '19:00', 'title' => 'Breath and posture'],
                ['time' => '19:45', 'title' => 'Finding the sound: vowels and resonance'],
                ['time' => '20:30', 'title' => 'Exercise in the small choir'],
            ],
        ];

        foreach ($program as $slug => $zeilen) {
            Event::acrossBrands()->where('slug', $slug)->first()?->update(['program' => $zeilen]);
        }

        $rsvps = app(Rsvps::class);
        $event = fn (string $slug) => Event::acrossBrands()->where('slug', $slug)->firstOrFail();

        $wochenende = $event('probenwochenende-nordchoere');
        $rsvps->set($wochenende, $this->u['bea'], 'interested');
        $rsvps->set($wochenende, $this->u['tom'], 'going');
        $rsvps->set($wochenende, $this->u['mia'], 'going');
        $rsvps->set($wochenende, $this->u['lena'], 'going');
        $rsvps->set($wochenende, $this->u['felix'], 'not_going');

        $tour = $event('tiefdruck-tour');
        $rsvps->set($tour, $this->u['bea'], 'going');
        $rsvps->set($tour, $this->u['mia'], 'interested');

        $werkstatt = $event('stimmwerkstatt-vier-abende');
        $rsvps->set($werkstatt, $this->u['felix'], 'going');
        $rsvps->set($werkstatt, $this->u['jo'], 'interested');
    }

    protected function meldungen(): void
    {
        $dispatch = fn () => Artisan::call('notifications:dispatch-pending', ['--limit' => 200]);

        // Ein Kommentar vor dem Versand: Bea bekommt In-App und Mail geschrieben.
        app(CommentService::class)->create($this->kommentarZiel, $this->u['felix'], '<p>Welcome to the choir jungle. Ask away, nobody bites here.</p>');

        // Bea stellt Mails fuer Kommentare ab, bevor die Zustellung laeuft: die
        // Mail-Zeile endet `skipped / preference_disabled`, die In-App-Zeile
        // `accepted`. Beide stehen danach in der Warteschlange.
        // Unter der Standardmarke setzen, nicht ohne Marke: ohne aktuelle Marke
        // schliesst der Marken-Scope die Suche des Upserts aus, die Zeile wird
        // beim zweiten Lauf neu eingefuegt und bricht an UNIQUE(brand_id, uniqueness_key).
        $bea = IdentityContext::resolve($this->u['bea']);
        app('brand-context')->runFor(
            app('brand-context')->defaultId(),
            fn () => Notifications::preferences()->set($bea, 'community.comment', 'mail', false),
        );

        $dispatch();

        // Nach dem Versand: neue Fakten, noch nicht zugestellt. Die Zeilen stehen
        // `pending`, bis jemand `notifications:dispatch-pending` anstoesst; die
        // Chorfinder-Seite hat dafuer den Knopf "Jetzt zustellen".
        app(CommentService::class)->create($this->kommentarZiel, $this->u['tom'], '<p>Good to have you with us, Bea. See you Wednesday.</p>');
        $konv = DB::table('conversations')->where('recipient_team_id', Team::query()->where('name', 'Elbtöne Gospelchor')->value('id'))->value('id');
        app(ConversationService::class)->reply(
            \Goldnead\Messaging\Models\Conversation::query()->findOrFail($konv),
            $this->u['lena'],
            'One more tip: bring a water bottle, the hall gets warm.',
        );
    }
}
