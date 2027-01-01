<?php

namespace App\Demo;

use Goldnead\BrandContext\Facades\BrandContext;
use Goldnead\BrandContext\Models\Brand;
use Goldnead\ClientRooms\Facades\ClientRooms;
use Goldnead\ClientRooms\Models\ClientRoom;
use Goldnead\ClientRooms\Models\ClientRoomFile;
use Goldnead\ClientRooms\Models\ClientRoomSession;
use Goldnead\ClientRooms\Models\ClientRoomTask;
use Goldnead\ClientRooms\Models\ClientRoomTaskSubmission;
use Goldnead\ClientRooms\Models\ClientRoomTaskSubmissionFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Die Eins-zu-eins-Beziehungen: sechs Klientenräume mit Verlauf.
 *
 * ## Wo Klientenräume in dieser Demo hingehören
 *
 * Zwei Marken, aus zwei verschiedenen Gründen. **Praxis Lindhorst** macht
 * 1:1-Begleitung; das ist der Fall, für den das Addon gebaut ist — eine
 * Person, eine Adresse, ein laufender Prozess aus Sitzungen und Aufgaben.
 * **Nordlicht Studio** ist die Agentur, und ihre Klienten sind die drei
 * Kundenmarken. Derselbe Raum, andere Sprache: aus der Sitzung wird der Jour
 * fixe, aus der Übungsaufgabe die Zulieferung. Beides nebeneinander zu zeigen
 * ist der Punkt, denn ein Raum, der nur für Stimmbildung funktioniert, wäre
 * eine Stimmbildungssoftware und kein Addon.
 *
 * Die drei anderen Marken bleiben leer, und das ist eine Aussage: ein Chor
 * (`chorwerkstatt`), eine Band (`halbmond`) und die Bösewicht-Marke
 * (`sonderzeichen`) haben keine Klienten. Eine Liste, die auf jeder Marke
 * gefüllt ist, beweist nicht, dass die Skopierung greift.
 *
 * ## Wiederholbarkeit
 *
 * `demo:seed` läuft oft hintereinander, also muss jeder Schritt hier beim
 * zweiten Lauf ein Nichts sein. Nur `open()` bringt das mit: der Raum ist über
 * `unique(brand_id, email)` eindeutig, und die Adresse wird dabei
 * kleingeschrieben, weshalb `BÄRBEL.Öztürk@Beispiel.DE` auch beim zehnten Lauf
 * denselben Raum findet. **Nicht** die Kontakt-Id ist der Schlüssel: ein Raum
 * kann ohne LeadHub-Kontakt bestehen, und genau das tun die drei
 * Agentur-Räume, für deren Adressen es unter `nordlicht` keinen Kontakt gibt.
 *
 * Sitzungen, Aufgaben und Einreichungen legen dagegen bedingungslos an. Als
 * stabiler Schlüssel dient deshalb **der Titel innerhalb des Raums** (bei
 * Einreichungen der Rumpf innerhalb der Aufgabe) — kein zusätzlicher Wert im
 * `meta`, der nur für den Seeder existierte. Der Titel ist das, was die
 * Redaktion im CP ohnehin sieht; steht er schon da, ist die Zeile da. Das
 * verbietet zwei gleichnamige Sitzungen im selben Raum, was hier keine
 * Einschränkung ist, sondern eine Ansage: „Jour fixe" allein wäre auch für
 * einen Menschen kein Titel.
 *
 * `completeTask()` und `attach()` brauchen keinen eigenen Schutz beziehungsweise
 * bekommen ihn über den Dateititel: eine erledigte Aufgabe bleibt erledigt und
 * feuert nichts, und eine Datei wird nur angehängt, wenn im Raum noch keine
 * mit demselben Titel liegt.
 *
 * ## Absichtliche Lücken
 *
 * Zu sieben der sechzehn Aufgaben gibt es **keine** Einreichung. Das ist kein
 * Sparen: der Bildschirm, den eine Coachin morgens aufmacht, lebt von der
 * Frage „was ist offen", und ein Demo, in dem alles abgegeben wurde, hat darauf
 * keine Antwort. Ebenso liegt eine Raumdatei auf `visible_to_client = false` —
 * die interne Notiz, die der Klient nie sieht.
 *
 * Läuft **nach** {@see SeedsCrm} und {@see SeedsTeam}: die Räume hängen sich
 * den LeadHub-Kontakt selbst an die Adresse (`Contacts::idFor()`), und die
 * Eigentümer sind CP-Konten, die es vorher geben muss.
 */
class SeedsClientRooms
{
    /**
     * @param  array<string, Brand>  $marken
     * @return array<string, int>
     */
    public function run(array $marken = []): array
    {
        foreach ($this->raeume() as $raum) {
            if (! isset($marken[$raum['marke']])) {
                continue;
            }

            BrandContext::runFor($marken[$raum['marke']], function () use ($raum) {
                $this->raumAufbauen($raum);
            });
        }

        return [
            'klientenraeume' => ClientRoom::query()->acrossBrands()->count(),
            'klienten_sitzungen' => ClientRoomSession::query()->count(),
            'klienten_aufgaben' => ClientRoomTask::query()->count(),
            'klienten_einreichungen' => ClientRoomTaskSubmission::query()->count(),
            'klienten_dateien' => ClientRoomFile::query()->count(),
            'klienten_einreichungsdateien' => ClientRoomTaskSubmissionFile::query()->count(),
        ];
    }

    /**
     * Einen Raum samt allem, was in ihm passiert ist.
     *
     * Die Reihenfolge ist nicht beliebig: erst der Raum, dann seine Sitzungen
     * und Aufgaben, und die Einreichung immer nach der Aufgabe, zu der sie
     * gehört. `touchActivity()` läuft bei jedem dieser Schreibvorgänge mit, das
     * Feld `last_activity_at` steht am Ende also auf dem letzten Vorgang und
     * nicht auf dem Zeitpunkt der Eröffnung.
     *
     * @param  array<string, mixed>  $raum
     */
    protected function raumAufbauen(array $raum): void
    {
        $klientenraum = ClientRooms::open($raum['adresse'], $raum['eigentuemer'], [
            'name' => $raum['name'],
            'notes' => $raum['notiz'],
        ]);

        foreach ($raum['sitzungen'] as [$titel, $wann, $dauer, $zusammenfassung]) {
            $this->sitzung($klientenraum, $titel, $wann, $dauer, $zusammenfassung);
        }

        foreach ($raum['aufgaben'] as $daten) {
            $aufgabe = $this->aufgabe($klientenraum, $daten);

            if ($daten['einreichung'] !== null) {
                [$text, $dateien] = $daten['einreichung'];

                $this->einreichung($aufgabe, $text, $raum['adresse'], $dateien);
            }

            // Erst einreichen, dann abhaken. Andersherum stünde im CP eine
            // erledigte Aufgabe, die danach noch etwas bekommen hat — ein
            // Ablauf, den es gibt, aber nicht als Normalfall in einem Demo.
            if ($daten['erledigt']) {
                ClientRooms::completeTask($aufgabe, $raum['eigentuemer']);
            }
        }

        foreach ($raum['dateien'] as [$titel, $dateiname, $sichtbar]) {
            $this->anhang($klientenraum, $titel, $dateiname, $sichtbar, $raum['eigentuemer']);
        }
    }

    /**
     * Eine Sitzung, wenn sie nicht schon im Raum steht.
     *
     * Gegen `$room->sessions()`, nicht gegen `ClientRoomSession::query()`: die
     * Sitzung trägt keine `brand_id` und ist deshalb gar nicht markenskopiert.
     * Ihre Marke ist die ihres Raums, und ein Titel wie „Kickoff" käme über
     * alle Räume hinweg mehrfach vor.
     */
    protected function sitzung(ClientRoom $raum, string $titel, string $wann, int $dauer, string $zusammenfassung): void
    {
        if ($raum->sessions()->where('title', $titel)->exists()) {
            return;
        }

        ClientRooms::recordSession($raum, $titel, $this->wann($wann), [
            // Alle Sitzungen liegen in der Vergangenheit und sind deshalb
            // `completed`. Eine geplante Sitzung wäre ein eigener Demo-Fall,
            // gehörte aber in die Zukunft und damit in einen Kalender, den
            // dieses Addon nicht führt.
            'status' => ClientRoomSession::STATUS_COMPLETED,
            'duration_minutes' => $dauer,
            'summary' => $zusammenfassung,
        ]);
    }

    /**
     * Eine Aufgabe, und beim zweiten Lauf die vorhandene.
     *
     * Zurückgegeben wird in beiden Fällen ein Modell, weil der Aufrufer danach
     * noch einreichen und abhaken will. Ein `return` bei „gibt es schon" hätte
     * beim zweiten Lauf die Einreichung mit verschluckt — und die steht in
     * einer anderen Tabelle, die dann für immer leer bliebe.
     *
     * @param  array<string, mixed>  $daten
     */
    protected function aufgabe(ClientRoom $raum, array $daten): ClientRoomTask
    {
        if ($vorhanden = $raum->tasks()->where('title', $daten['titel'])->first()) {
            return $vorhanden;
        }

        return ClientRooms::addTask(
            $raum,
            $daten['titel'],
            $daten['faellig'] !== null ? $this->wann($daten['faellig']) : null,
            $raum->owner_user_id,
            [
                'description' => $daten['beschreibung'],
                'type' => $daten['art'],
                'priority' => $daten['rang'],
            ],
        );
    }

    /**
     * Was der Klient zurückgegeben hat.
     *
     * Der Rumpf ist der Schlüssel, und deshalb bekommt hier jede Einreichung
     * einen — auch die mit Datei. `submitTask()` nimmt Text ODER Datei und
     * wirft bei beidem leer; eine reine Dateiabgabe wäre also erlaubt, hätte
     * aber nichts, woran ein zweiter Lauf sie wiedererkennt, und der Raum
     * sammelte bei jedem `demo:seed` eine weitere Kopie derselben Aufnahme.
     *
     * Die Dateien werden erst nach dem Wächter geschrieben: eine temporäre
     * Datei anzulegen, die danach niemand benutzt, wäre Müll in
     * `sys_get_temp_dir()` bei jedem Lauf.
     *
     * `$absender` ist die Adresse des Klienten. Der Manager löst sie über
     * `Owners::resolveId()` auf und legt sie, wenn kein CP-Konto dahinter
     * steckt, im Klartext ab — das CP zeigt dann die Adresse statt eines
     * Namens, was für jemanden ohne Konto die richtige Antwort ist.
     *
     * @param  list<string>  $dateien  Dateinamen; der Inhalt kommt aus {@see inhalt()}
     */
    protected function einreichung(ClientRoomTask $aufgabe, string $text, string $absender, array $dateien): void
    {
        if ($aufgabe->submissions()->where('body', $text)->exists()) {
            return;
        }

        ClientRooms::submitTask(
            $aufgabe,
            $text,
            array_map(fn (string $name) => $this->hochgeladeneDatei($name, $this->inhalt($name)), $dateien),
            $absender,
        );
    }

    /**
     * Eine Datei im Raum selbst, vom Coach oder von der Agentur hochgeladen.
     *
     * Der Titel ist der Wächter. Der Dateiname taugt dafür nicht:
     * `Asset::upload()` macht aus einer zweiten `angebot.pdf` eine
     * `angebot-1.pdf`, ein Vergleich über `path` fände die erste also nie
     * wieder und jeder Lauf legte eine weitere Nummer daneben.
     */
    protected function anhang(ClientRoom $raum, string $titel, string $dateiname, bool $sichtbar, ?string $hochgeladenVon): void
    {
        if ($raum->files()->where('title', $titel)->exists()) {
            return;
        }

        ClientRooms::attach(
            $raum,
            $this->hochgeladeneDatei($dateiname, $this->inhalt($dateiname)),
            $titel,
            $sichtbar,
            $hochgeladenVon,
        );
    }

    // -- Dateien -------------------------------------------------------------

    /**
     * Eine echte `UploadedFile` aus einer echten Datei auf der Platte.
     *
     * `attach()` und `submitTask()` nehmen nichts anderes, und das ist richtig
     * so: der Weg geht durch `RoomFiles::storeInto()`, dort durch den
     * Endungs-Wächter aus `statamic-clientrooms.allowed_extensions` und dann
     * durch Statamics `Asset::upload()`. Ein Seeder, der stattdessen eine Zeile
     * in `client_room_files` schriebe, hätte einen Datensatz, hinter dem keine
     * Datei liegt — und die Download-Adresse im CP führte ins Leere.
     *
     * `test: true` ist die einzige Abweichung vom Ernstfall. Ohne sie besteht
     * `UploadedFile` auf `is_uploaded_file()`, was außerhalb einer
     * HTTP-Anfrage nie zutrifft. Gelesen wird die Datei über `getRealPath()`,
     * nicht über `move()`, deshalb reicht das hier.
     *
     * Der Quellpfad wird von Statamics `Uploader` nach dem Schreiben gelöscht,
     * solange die Anwendung in der Konsole läuft. Aufgeräumt wird also von
     * selbst; der feste Name unter `sys_get_temp_dir()` ist trotzdem einer, den
     * ein zweiter Lauf gefahrlos überschreiben kann.
     */
    protected function hochgeladeneDatei(string $name, string $inhalt): UploadedFile
    {
        $pfad = sys_get_temp_dir().'/demo-clientrooms-'.md5($name).'.'.pathinfo($name, PATHINFO_EXTENSION);

        file_put_contents($pfad, $inhalt);

        // Der Mime-Typ bleibt offen: `UploadedFile` liest ihn dann aus dem
        // Inhalt, statt eine Behauptung des Seeders zu übernehmen. Genau das
        // täte ein Browser auch nicht, und die Endung entscheidet ohnehin.
        return new UploadedFile($pfad, $name, null, null, true);
    }

    /**
     * Der Inhalt einer Demo-Datei, passend zu ihrer Endung.
     *
     * Ein PDF, das wirklich eines ist: `finfo` liest die ersten Bytes, und ein
     * `application/pdf` in den Asset-Metadaten, hinter dem eine Textdatei
     * liegt, wäre genau die Sorte Halbwahrheit, die dieses Playground sonst
     * aufdeckt. Der Rest ist Text und gibt sich auch als solcher aus.
     */
    protected function inhalt(string $name): string
    {
        if (str_ends_with(mb_strtolower($name), '.pdf')) {
            return "%PDF-1.4\n"
                ."1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
                ."2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
                ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\n"
                ."trailer<</Root 1 0 R>>\n"
                ."%%EOF\n";
        }

        if (str_ends_with(mb_strtolower($name), '.mp3')) {
            // ID3v2-Kopf und ein paar MPEG-Rahmen: genug, dass die Datei als
            // Audio erkannt wird. Klingen soll sie nicht.
            return "ID3\x04\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64", 256);
        }

        return "Demo file from demo:seed. The content is a placeholder, the extension is the point.\n";
    }

    /**
     * Ein Zeitpunkt aus einem Ausdruck wie `-14 days`.
     *
     * Feste Uhrzeit, kein `now()`: eine Sitzung, die bei jedem Lauf eine halbe
     * Minute später stattgefunden hat, ist im Diff nicht von einer echten
     * Änderung zu unterscheiden. Elf Uhr, weil eine Sitzung um Mitternacht
     * niemandem etwas erklärt.
     */
    protected function wann(string $ausdruck): Carbon
    {
        $tag = str_starts_with($ausdruck, '-')
            ? Carbon::today()->sub(ltrim($ausdruck, '-'))
            : Carbon::today()->add(ltrim($ausdruck, '+'));

        return $tag->setTime(11, 0);
    }

    // -- Die Räume -----------------------------------------------------------

    /**
     * Sechs Räume: drei in der Praxis, drei in der Agentur.
     *
     * Die Adressen kommen zum Teil aus {@see DemoData::AWKWARD_EMAILS} —
     * `a@b.de` als kürzest mögliche und `BÄRBEL.Öztürk@Beispiel.DE` als die mit
     * Großbuchstaben und Nicht-ASCII im lokalen Teil. Die zweite ist hier der
     * eigentliche Prüfstein: der Raum wird unter der kleingeschriebenen Form
     * abgelegt, und wenn `open()` das beim zweiten Lauf nicht wieder findet,
     * verbietet der eindeutige Index den Neuanlage-Versuch und der Seeder
     * bricht ab. Die übrigen Adressen sind mit Absicht unauffällig: die
     * Bösartigkeit gehört an die Stellen, an denen sie etwas prüft, nicht in
     * jede Zeile.
     *
     * Die Agentur-Räume laufen auf den Absenderadressen der drei Kundenmarken.
     * Unter `nordlicht` gibt es zu keiner davon einen LeadHub-Kontakt, also
     * bleibt `contact_id` dort null — der Fall, in dem ein Raum für sich allein
     * steht und das CP keinen Kontaktverweis anzeigen kann.
     *
     * @return list<array<string, mixed>>
     */
    protected function raeume(): array
    {
        return [
            [
                'marke' => 'lindhorst',
                'adresse' => 'a@b.de',
                'name' => 'Ana María Ñuñez',
                'eigentuemer' => 'said@nordlicht.beispiel',
                'notiz' => 'Came in through the intro call form. Sings alto in the chamber choir, hoarse after every rehearsal for three weeks.',
                'sitzungen' => [
                    ['Intro call: hoarse after rehearsal', '-62 days', 60, 'History taken, breathing observed sitting and standing. No medical finding, but clearly pressed breathing from the second hour of rehearsal.'],
                    ['Second session: breath support sitting', '-45 days', 60, 'Exercise setup on lip trills and sirens. The tone carries when sitting, tips away when standing.'],
                    ['Third session: register transition', '-17 days', 75, 'First pass through the passaggio on "ng". Ana hears the switch herself before it comes, which is new.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Lip trills, five minutes a day',
                        'beschreibung' => 'Every morning before the first coffee, sitting down. Not practice, just warming up.',
                        'art' => 'exercise',
                        'rang' => 'high',
                        'faellig' => '-11 days',
                        'erledigt' => false,
                        'einreichung' => ['Managed it on six of ten days. On the others I was running late and skipped it instead of catching up in the car.', []],
                    ],
                    [
                        'titel' => 'Send a recording of the last choir rehearsal',
                        'beschreibung' => 'A phone is fine. The interesting part is the second half, when the voice gets tired.',
                        'art' => 'homework',
                        'rang' => 'medium',
                        'faellig' => '+5 days',
                        'erledigt' => false,
                        'einreichung' => [
                            'Recording from last Tuesday. From minute 40 you can hear what I mean.',
                            ['rehearsal-recording-chamber-choir.mp3'],
                        ],
                    ],
                    [
                        'titel' => 'Note which days your voice was hoarse',
                        'beschreibung' => 'For four weeks, one line a day. Date, rehearsal yes or no, how it felt.',
                        'art' => 'reflection',
                        'rang' => 'low',
                        'faellig' => '-31 days',
                        'erledigt' => true,
                        'einreichung' => ['Noted for four weeks. Striking: it was almost always hoarse on Tuesdays and Thursdays, the two rehearsal days close together.', []],
                    ],
                ],
                'dateien' => [
                    ['Breath support exercise sheet', 'breath-support-exercise-sheet.pdf', true],
                ],
            ],
            [
                'marke' => 'lindhorst',
                'adresse' => 'aennchen@beispiel.de',
                'name' => "Sängerin's Ännchen",
                'eigentuemer' => 'said@nordlicht.beispiel',
                'notiz' => 'The voice tightens up in front of an audience. Technically everything is there, it just does not come out.',
                'sitzungen' => [
                    ['Intro call: tightness in front of an audience', '-34 days', 60, 'Alone in the room everything carries. As soon as someone listens, the larynx rises. Not a technique problem but a coordination one.'],
                    ['Second session: stage fright and breath', '-13 days', 60, 'Sang with eyes closed in front of two listeners. It works. With eyes open it tips back at once.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Hum for three minutes before every performance',
                        'beschreibung' => 'No warm-up, just humming. Also on the way to the stage.',
                        'art' => 'practice',
                        'rang' => 'medium',
                        'faellig' => '+9 days',
                        'erledigt' => false,
                        // Offen und ohne Abgabe: der Normalfall zwischen zwei
                        // Sitzungen, und der, den das CP zeigen können muss.
                        'einreichung' => null,
                    ],
                    [
                        'titel' => 'Upload the recording from the concert in Kiel',
                        'beschreibung' => 'If someone recorded it. If not, that is an answer too.',
                        'art' => 'homework',
                        'rang' => 'low',
                        'faellig' => '-4 days',
                        'erledigt' => false,
                        // Überfällig und nichts abgegeben. Ohne diese Zeile gäbe
                        // es im ganzen Demo keine Aufgabe, bei der jemand
                        // nachfassen müsste.
                        'einreichung' => null,
                    ],
                    [
                        'titel' => 'Fill in the vocal load questionnaire',
                        'beschreibung' => 'Eight questions, five minutes. The basis for the next session.',
                        'art' => 'reflection',
                        'rang' => 'medium',
                        'faellig' => '-20 days',
                        'erledigt' => true,
                        'einreichung' => ['Filled in. I had not realised the four hours of talking a day before.', []],
                    ],
                ],
                'dateien' => [],
            ],
            [
                'marke' => 'lindhorst',
                // Die Adresse mit Großbuchstaben und Umlauten. Sie steht hier
                // wegen `Emails::normalize()`: der Raum wird klein abgelegt,
                // gesucht wird klein, und beim zweiten Lauf muss genau diese
                // Zeile wieder gefunden werden.
                'adresse' => 'BÄRBEL.Öztürk@Beispiel.DE',
                'name' => 'Bärbel Öztürk-Weiß',
                'eigentuemer' => 'said@nordlicht.beispiel',
                'notiz' => 'Directs a choir herself and comes for her own voice. Saturday appointments only.',
                'sitzungen' => [
                    ['Intro call: the voice does not carry in choir', '-52 days', 60, 'Directing and singing on the same evening. The speaking voice eats up the singing voice, not the other way round.'],
                    ['Second session: register work', '-25 days', 90, 'A longer session because of the long journey. Chest voice is stable up to the transition, above it the tone drops.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Record a scale on "ng"',
                        'beschreibung' => 'One octave up and down, twice a week, always record in the same room.',
                        'art' => 'exercise',
                        'rang' => 'medium',
                        'faellig' => '+2 days',
                        'erledigt' => false,
                        'einreichung' => null,
                    ],
                    [
                        'titel' => 'Send the rehearsal plan for the next four weeks',
                        'beschreibung' => 'So that appointments do not fall on the days after a double rehearsal.',
                        'art' => 'homework',
                        'rang' => 'high',
                        'faellig' => '-7 days',
                        'erledigt' => false,
                        'einreichung' => ['The plan is done except for the last week, one concert is still open. The double rehearsals are Tuesday and Thursday.', []],
                    ],
                ],
                'dateien' => [],
            ],
            [
                'marke' => 'nordlicht',
                'adresse' => 'hallo@chorwerkstatt.beispiel',
                'name' => 'Chorwerkstatt Nord',
                'eigentuemer' => 'mira@nordlicht.beispiel',
                'notiz' => 'Website and course signup. The contact is the board, decisions need a meeting.',
                'sitzungen' => [
                    ['Kickoff: website and course signup', '-90 days', 90, 'Scope agreed: new course pages, signup through the existing form, the newsletter stays as it is.'],
                    ['Weekly check-in: signup flow', '-30 days', 45, 'Signup works, payment is still missing. Open question: who writes the course copy.'],
                    ['Weekly check-in: newsletter handover', '-9 days', 45, 'Access handed over, their first own send has gone out. From now on Chorwerkstatt writes it themselves.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Deliver the logo as a vector file',
                        'beschreibung' => 'SVG or EPS. The PNG from the old site is not good enough for print.',
                        'art' => 'homework',
                        'rang' => 'high',
                        'faellig' => '-21 days',
                        'erledigt' => false,
                        'einreichung' => null,
                    ],
                    [
                        'titel' => 'Approve the copy for the course page',
                        'beschreibung' => 'The draft is in the room. Please make changes directly in the document.',
                        'art' => 'homework',
                        'rang' => 'medium',
                        'faellig' => '+7 days',
                        'erledigt' => false,
                        'einreichung' => [
                            'Approved except for the pricing section, which still goes to the board meeting.',
                            ['course-page-copy-approval.pdf'],
                        ],
                    ],
                    [
                        'titel' => 'Set up access to the newsletter account',
                        'beschreibung' => 'A separate account for the agency, no shared password.',
                        'art' => 'homework',
                        'rang' => 'high',
                        'faellig' => '-35 days',
                        'erledigt' => true,
                        'einreichung' => ['The account is set up, the invite went to post@nordlicht.beispiel.', []],
                    ],
                ],
                'dateien' => [
                    ['Website relaunch quote', 'website-relaunch-quote.pdf', true],
                ],
            ],
            [
                'marke' => 'nordlicht',
                'adresse' => 'crew@halbmond.beispiel',
                'name' => 'Kollektiv Halbmond',
                'eigentuemer' => 'mira@nordlicht.beispiel',
                'notiz' => 'Tour page and advance sales. Replies come at night, daytime appointments are difficult.',
                'sitzungen' => [
                    ['Kickoff: tour page and advance sales', '-75 days', 60, 'One page, twenty dates, one ticket vendor. Advance sales live elsewhere, we only link.'],
                    ['Weekly check-in: vinyl pre-order', '-21 days', 45, 'Pre-orders run through the shop. The image rights for the tour photos are still open.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Clear the image rights for the tour photos',
                        'beschreibung' => 'Who took them and what the contract says. Without that none of the pictures go online.',
                        'art' => 'homework',
                        'rang' => 'urgent',
                        'faellig' => '-9 days',
                        'erledigt' => false,
                        'einreichung' => ['Cleared for twelve of twenty photos, the rest are by the photographer in Kiel, who is not replying.', []],
                    ],
                    [
                        'titel' => 'Send the set list for the tour page',
                        'beschreibung' => 'Order does not matter, we only need the titles for the page.',
                        'art' => 'homework',
                        'rang' => 'low',
                        'faellig' => '+14 days',
                        'erledigt' => false,
                        'einreichung' => null,
                    ],
                ],
                'dateien' => [],
            ],
            [
                'marke' => 'nordlicht',
                'adresse' => 'praxis@lindhorst.beispiel',
                'name' => 'Praxis Lindhorst',
                'eigentuemer' => 'mira@nordlicht.beispiel',
                'notiz' => 'Practice website, booking and the client area. The practice uses the same room it gives its own clients.',
                'sitzungen' => [
                    ['Kickoff: practice website', '-120 days', 90, 'Reviewed what exists: the old site stays online until booking is in place.'],
                    ['Weekly check-in: booking', '-40 days', 45, 'Booking is in test mode. Cancellation notice period and no-show fee still need to go into the copy.'],
                    ['Weekly check-in: client area', '-6 days', 60, 'First rooms created. Open question: what the client may see and what stays an internal note.'],
                ],
                'aufgaben' => [
                    [
                        'titel' => 'Confirm the opening hours',
                        'beschreibung' => 'The ones in the legal notice have been wrong since the move.',
                        'art' => 'homework',
                        'rang' => 'medium',
                        'faellig' => '-50 days',
                        'erledigt' => true,
                        'einreichung' => ['Tuesday to Friday 9am to 6pm, Saturday by arrangement only. Closed on Mondays.', []],
                    ],
                    [
                        'titel' => 'Proofread the privacy policy',
                        'beschreibung' => 'Especially the section on recordings from the sessions.',
                        'art' => 'homework',
                        'rang' => 'high',
                        'faellig' => '+3 days',
                        'erledigt' => false,
                        'einreichung' => null,
                    ],
                    [
                        'titel' => 'Agree on the consent text for recordings',
                        'beschreibung' => 'One sentence the client reads and confirms before the first recording.',
                        'art' => 'homework',
                        'rang' => 'urgent',
                        'faellig' => '-2 days',
                        'erledigt' => false,
                        'einreichung' => null,
                    ],
                ],
                'dateien' => [
                    ['Practice website approval', 'practice-website-approval.pdf', true],
                    // Nicht für den Klienten sichtbar: die eine Datei, an der
                    // sich zeigt, ob `visible_to_client` im Mitgliederbereich
                    // wirklich filtert oder nur im CP als Häkchen steht.
                    ['Internal note on the migration', 'internal-note-migration.pdf', false],
                ],
            ],
        ];
    }
}
