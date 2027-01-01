<?php

namespace App\Demo;

use Goldnead\Directory\Models\DirectoryProfile;
use Goldnead\IdentityContracts\Identity;
use Goldnead\Teams\Models\Team;
use Goldnead\Teams\Services\ClaimService;
use Goldnead\Teams\Services\MembershipService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\User;

/**
 * Chorfinder, erste Haelfte: die Demo fuer statamic-directory und die Ansprueche
 * von statamic-teams, dazu die Konten, die messaging und community brauchen.
 *
 * Erfunden ist alles: Chornamen, Personen, Beschreibungen. Die Staedte und ihre
 * Koordinaten sind echt, weil eine Umkreissuche Koordinaten braucht, die zu
 * einer Stadt passen. Keine Zeile stammt aus Chorgesucht oder einem echten
 * Verzeichnis, und die Adressen enden auf `.beispiel`, die es nicht gibt.
 *
 * ## Was hier geschieht, in dieser Reihenfolge
 *
 * 1. Aufraeumen. Der Seeder darf zweimal laufen: er raeumt seine eigenen
 *    Tabellen und die Teams seiner Konten weg und baut neu. Fremde Teams
 *    (Kurse, Team-Demo) bleiben stehen.
 * 2. Konten. Sieben, alle mit bestaetigter Adresse, eines mit der Rolle
 *    `chorfinder_moderation`. Die Rolle hat nur drei CP-Bereiche und darf
 *    Ansprueche entscheiden.
 * 3. Chorprofile als Eintraege der Sammlung `choirs`. Die Projektion in
 *    `directory_profiles` baut ein Entry-Hook beim Speichern.
 * 4. Ansprueche ueber `ClaimService`, nicht ueber die Tabelle: zwei genehmigt
 *    (dabei entsteht je ein Team und die Bindung), einer abgelehnt, einer offen.
 *
 * Danach `SeedsChorfinderGespraeche` fuer Nachrichten, Community, Zusagen.
 */
class SeedsChorfinder
{
    public const PASSWORT = 'demo-local-password';

    /**
     * Die Personen. `anmelden` heisst: die Chorfinder-Seite bietet sie in der
     * Auswahl an. Die uebrigen schreiben nur Beitraege und Antworten.
     *
     * @var array<string, array<string, mixed>>
     */
    public const LEUTE = [
        'bea' => ['name' => 'Bea Lorenz', 'anmelden' => true, 'rolle' => 'Singer, looking for an alto place'],
        'tom' => ['name' => 'Tom Wiegand', 'anmelden' => true, 'rolle' => 'Directs Kammerchor Alsterhain'],
        'lena' => ['name' => 'Lena Voss', 'anmelden' => true, 'rolle' => 'Directs Elbtöne Gospelchor'],
        'moderation' => ['name' => 'Moderation Chorfinder', 'anmelden' => true, 'rolle' => 'Decides claims, moderates', 'cprolle' => 'chorfinder_moderation'],
        'mia' => ['name' => 'Mia Sander', 'anmelden' => false, 'rolle' => 'Alto in Kammerchor Alsterhain'],
        'felix' => ['name' => 'Felix Brandt', 'anmelden' => false, 'rolle' => 'Tenor, always looking'],
        'jo' => ['name' => 'Jo Kessler', 'anmelden' => false, 'rolle' => "Bass, wants to take over a men's choir"],
    ];

    /**
     * Siebzehn Chorprofile. Stadt, Koordinaten, dann Art und Zielgruppe.
     * Drei sind absichtlich nicht oeffentlich: ein ausgeblendeter, ein
     * privater, und einer, der erst durch einen Anspruch einen Besitzer hat.
     *
     * @var list<array<string, mixed>>
     */
    public const CHOERE = [
        ['kammerchor-alsterhain', 'Kammerchor Alsterhain', 'Hamburg', 53.5511, 9.9937, 'kammer', 'erwachsene', 'Wednesdays 19:30, Gemeindesaal Eppendorf', 'Demanding a cappella repertoire from the Renaissance to contemporary music. We sing two projects a year and are looking for tenors for the next one.'],
        ['elbtoene-gospelchor', 'Elbtöne Gospelchor', 'Dresden', 51.0504, 13.7373, 'gospel', 'alle', 'Thursdays 19:00, Kulturhaus Neustadt', 'Gospel, spirituals and a bit of soul. No audition, no need to read music. If you can breathe, you can sing with us.'],
        ['jugendchor-nordwind', 'Jugendchor Nordwind', 'Lübeck', 53.8655, 10.6866, 'jugend', 'jugend', 'Mondays 17:00, music school', 'For voices aged 13 to 19. Pop songs in parts, one musical a year and voice training in small groups.'],
        ['pfeffersack-chor', 'Gemischter Chor Pfeffersack', 'Bremen', 53.0793, 8.8017, 'gemischt', 'erwachsene', 'Tuesdays 20:00, Schnoor', 'A choir that does not take itself too seriously. From folk songs to pop arrangements, a courtyard concert every spring.'],
        ['spreewind-chorgemeinschaft', 'Chorgemeinschaft Spreewind', 'Berlin', 52.5200, 13.4050, 'gemischt', 'alle', 'Fridays 18:30, Treptow', 'Four-part mixed choir, from beginners to choir directors. Rehearsals alternate with a quarter hour of voice training.'],
        ['pleissenklang', 'Vokalensemble Pleißeklang', 'Leipzig', 51.3397, 12.3731, 'kammer', 'erwachsene', 'Mondays 19:30, Leipzig-Plagwitz', 'Fourteen voices, no conductor, a lot of listening. We work up our programmes on retreat weekends.'],
        ['rheinische-singbrueder', 'Rheinische Singbrüder', 'Cologne', 50.9375, 6.9603, 'maenner', 'erwachsene', 'Wednesdays 20:00, Südstadt', "A men's choir with humour and ambition. We leave carnival to others and sing ballads and shanties."],
        ['kupfergasse-jazzchor', 'Jazzchor Kupfergasse', 'Düsseldorf', 51.2277, 6.7735, 'gospel', 'erwachsene', 'Tuesdays 19:30, Altstadt', 'Jazz arrangements for 16 voices. Auditions by arrangement, sample recordings on request.'],
        ['herbstlaub-seniorenchor', 'Seniorenchor Herbstlaub', 'Hanover', 52.3759, 9.7320, 'gemischt', 'senioren', 'Thursdays 15:00, Nordstadt', 'Afternoon singing with coffee. Old hits, new rounds, and time for a chat after rehearsal.'],
        ['sonnenwirbel-mainufer', 'Mainuferchor Sonnenwirbel', 'Frankfurt', 50.1109, 8.6821, 'gemischt', 'alle', 'Wednesdays 19:00, Sachsenhausen', 'Open project choir with a regular rehearsal. We sing pop choir repertoire and film music.'],
        ['neckarlicht-kammerchor', 'Kammerchor Neckarlicht', 'Stuttgart', 48.7758, 9.1829, 'kammer', 'erwachsene', 'Thursdays 20:00, Gaisburg', 'Sacred choral music, motets, passions. Rehearsals with voice training, performances at Advent and Easter.'],
        ['isarstimmen', 'Isarstimmen Gospel & Soul', 'Munich', 48.1351, 11.5820, 'gospel', 'erwachsene', 'Mondays 19:30, Giesing', 'Three concerts a year and a choir weekend in the Alpine foothills. New voices are admitted after a trial month.'],
        ['kuckucksberg-maennerchor', 'Männerchor Kuckucksberg', 'Freiburg', 47.9990, 7.8421, 'maenner', 'erwachsene', 'Tuesdays 20:00, Vauban', 'Founded in 1953, looking for a new choir director. The association does not have access to its profile yet.'],
        ['lindenhof-maedchenchor', 'Mädchenchor Lindenhof', 'Münster', 51.9607, 7.6261, 'frauen', 'jugend', 'Fridays 16:00, Aegidiimarkt', 'Voice training from age eight, concert choir from age twelve. Parents may listen in.'],
        ['nebelhorn-projektchor', 'Projektchor Nebelhorn', 'Rostock', 54.0924, 12.0991, 'gemischt', 'alle', 'By arrangement', 'Not returned by the directory: this profile is hidden.', 'hidden'],
        ['zwoelfuhr-hauschor', 'Hauschor Zwölfuhr', 'Berlin', 52.5000, 13.3600, 'gemischt', 'erwachsene', 'Sundays 12:00', 'A choir that only sings by invitation. The profile is private and shows up in no search.', 'private'],
    ];

    /** @return array<string, int> */
    public function run(): array
    {
        $this->aufraeumen();

        $leute = $this->leute();
        $choere = $this->choere();

        $this->ansprueche($leute, $choere);

        return [
            'chorfinder-konten' => count($leute),
            'chorfinder-profile' => count($choere),
            'chorfinder-ansprueche' => DB::table('team_claims')->count(),
        ];
    }

    /** Stabiler Schluessel fuer Konten und Profile. */
    public static function uuid(string $art, string $schluessel): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "chorfinder-demo:$art:$schluessel")->toString();
    }

    public static function email(string $schluessel): string
    {
        return $schluessel.'@chorfinder.beispiel';
    }

    protected function aufraeumen(): void
    {
        // Abhaengige zuerst. Die Tabellen gehoeren in dieser Demo allein dem
        // Chorfinder, deshalb wird nicht nach Zeilen gefiltert.
        foreach ([
            'messages', 'conversation_participants', 'conversations',
            'community_reactions', 'community_comments', 'community_room_memberships', 'community_posts',
            'event_rsvps',
            'team_claim_outbox', 'team_claim_limit_locks', 'team_claims',
        ] as $tabelle) {
            if (Schema::hasTable($tabelle)) {
                DB::table($tabelle)->delete();
            }
        }

        if (Schema::hasTable('community_rooms')) {
            DB::table('community_rooms')->update(['pinned_post_id' => null]);
        }

        // Die Teams der eigenen Konten, nicht alle. Kurse und die Team-Demo
        // haben eigene.
        $schluessel = array_map(fn ($k) => self::uuid('user', $k), array_keys(self::LEUTE));
        $teams = Team::query()->whereIn('owner_id', $schluessel)->pluck('id')->all();

        if ($teams !== []) {
            foreach (['team_members', 'team_invitations'] as $tabelle) {
                DB::table($tabelle)->whereIn('team_id', $teams)->delete();
            }
            DB::table('teams')->whereIn('id', $teams)->delete();
        }

        // Meldungen der drei Typen und ihre Zustellzeilen, nur an Konten: die an
        // Kontakte gehoeren SeedsIdentity.
        if (Schema::hasTable('notification_items')) {
            $typen = ['claim.decided', 'message.received', 'community.comment'];
            $ids = DB::table('notification_items')->whereIn('type', $typen)
                ->where('recipient_type', '!=', Identity::TYPE_CONTACT)->pluck('id')->all();

            if ($ids !== [] && Schema::hasTable('notification_deliveries')) {
                DB::table('notification_deliveries')->whereIn('notification_item_id', $ids)->delete();
            }
            DB::table('notification_items')->whereIn('id', $ids)->delete();
        }

        // Die Chorprofile; der Hook raeumt die Projektion mit ab, der Rest steht
        // sicherheitshalber darunter.
        Entry::query()->where('collection', 'choirs')->get()->each(fn ($e) => $e->delete());
        DirectoryProfile::query()->delete();
    }

    /** @return array<string, \Statamic\Contracts\Auth\User> */
    protected function leute(): array
    {
        $konten = [];

        foreach (self::LEUTE as $schluessel => $daten) {
            $nutzer = User::findByEmail(self::email($schluessel));

            if (! $nutzer) {
                $nutzer = User::make()->id(self::uuid('user', $schluessel))->email(self::email($schluessel));
                $nutzer->password(self::PASSWORT);
            }

            $nutzer->set('name', $daten['name']);
            // Bestaetigt: Community und die Anspruchs-Policy verlangen es.
            $nutzer->set('email_verified_at', '2026-09-01 10:00:00');
            $nutzer->set('chorfinder_rolle', $daten['rolle']);
            $nutzer->save();

            if (isset($daten['cprolle']) && ! $nutzer->hasRole($daten['cprolle'])) {
                $nutzer->assignRole($daten['cprolle']);
                $nutzer->save();
            }

            $konten[$schluessel] = $nutzer;
        }

        return $konten;
    }

    /** @return array<string, string> Schluessel => Eintrags-id */
    protected function choere(): array
    {
        $ids = [];

        foreach (self::CHOERE as $zeile) {
            [$slug, $titel, $stadt, $lat, $lng, $art, $gruppe, $probe, $text] = $zeile;
            $sonder = $zeile[9] ?? null;
            $id = self::uuid('choir', $slug);

            Entry::make()
                ->collection('choirs')
                ->id($id)
                ->slug($slug)
                ->locale(Site::default()->handle())
                ->published(true)
                ->data([
                    'title' => $titel,
                    'city' => $stadt,
                    'description' => 'Sample entry: '.$text,
                    'choir_type' => $art,
                    'target_group' => $gruppe,
                    'rehearsal' => $probe,
                    'visibility' => $sonder === 'private' ? 'private' : 'public',
                    'hidden' => $sonder === 'hidden',
                    'lat' => $lat,
                    'lng' => $lng,
                ])
                ->save();

            $ids[$slug] = $id;
        }

        return $ids;
    }

    /**
     * @param  array<string, \Statamic\Contracts\Auth\User>  $leute
     * @param  array<string, string>  $choere
     */
    protected function ansprueche(array $leute, array $choere): void
    {
        $claims = app(ClaimService::class);
        $site = Site::default()->handle();

        $a = $claims->request('directory', $choere['kammerchor-alsterhain'], $site, $leute['tom'],
            'I have directed Kammerchor Alsterhain since 2019 and chair the association. The programme booklet from last spring is attached as proof.',
            'tom@chorfinder.beispiel');
        $claims->approve($a->id, $leute['moderation'], 'The board confirmed by email. Approved.');

        $b = $claims->request('directory', $choere['elbtoene-gospelchor'], $site, $leute['lena'],
            "I direct the Elbtöne choir and maintain the association's website. The address in the legal notice matches this account.",
            'lena@chorfinder.beispiel');
        $claims->approve($b->id, $leute['moderation'], 'Legal notice checked. Approved.');

        // Abgelehnt: Lena wollte auch einen Chor, der ihr nicht gehört.
        $c = $claims->request('directory', $choere['jugendchor-nordwind'], $site, $leute['lena'],
            'I would like to maintain Jugendchor Nordwind as a second profile, we work with the music school.',
            'lena@chorfinder.beispiel');
        $claims->reject($c->id, $leute['moderation'], 'The director did not confirm the claim.');

        // Offen: Jo will den Männerchor Kuckucksberg. Das ist die Zeile, die
        // der Besucher als Moderation entscheiden kann.
        $claims->request('directory', $choere['kuckucksberg-maennerchor'], $site, $leute['jo'],
            'I take over as director of Männerchor Kuckucksberg this autumn. The chairman is happy to confirm that by phone.',
            'jo@chorfinder.beispiel');

        // Ein zweites Mitglied im Kammerchor, damit eine Nachricht an das Team
        // zwei Leute erreicht und nicht nur den Besitzer.
        $alsterhain = Team::query()->where('name', 'Kammerchor Alsterhain')->first();

        if ($alsterhain) {
            app(MembershipService::class)->add($alsterhain, $leute['mia'], 'member');
        }
    }
}
