<?php

namespace App\Demo;

use App\Demo\Postfach\DemoImapServerFactory;
use Goldnead\BrandContext\Facades\BrandContext;
use Goldnead\BrandContext\Models\Brand;
use Goldnead\Leadhub\Facades\LeadHub;
use Goldnead\StatamicInbox\Contracts\MailboxClientFactory;
use Goldnead\StatamicInbox\Fetching\MailboxFetcher;
use Goldnead\StatamicInbox\Models\Conversation;
use Goldnead\StatamicInbox\Models\Mailbox;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Das Postfach der Agentur (statamic-inbox).
 *
 * Die Demo hat kein echtes Postfach und darf nie eins erreichen (siehe
 * App\Demo\Postfach). Die Gespraeche entstehen trotzdem auf dem echten Weg:
 * die Mails liegen als RFC822 in einem Server im Speicher, und der echte
 * Abrufer des Addons holt, parst, bereinigt und faedelt sie. So wie das
 * Addon selbst es in `scripts/playground-seed.php` tut.
 *
 * Was danach dasteht, unter der Vorgabemarke `nordlicht` (dort landet ein
 * Besucher im CP):
 *  - ein Verlauf mit Henrike Albers, drei Mails, die letzte mit Zitat und
 *    UNGELESEN; sie ist LeadHub-Kontakt, das Gespraech haengt an ihr
 *  - ein HTML-Newsletter mit entfernten Bildern, die das Addon blockiert
 *  - eine Anfrage von jemandem, der kein Kontakt ist
 *  - eine Rueckfrage zur Rechnung, beantwortet, Status „wartet"
 *  - ein Dank, erledigt
 *
 * Das Postfach und die Bilder des Newsletters zeigen auf Hosts unter
 * `.invalid`, die nie aufloesen (RFC 2606). Das ist
 * die dritte Sicherung, nicht die erste: die Adapter sind ersetzt, und die
 * Postfach-Routen sind gesperrt (PostfaecherSchreibgeschuetzt).
 *
 * Wiederholbar: die Inbox-Tabellen werden vorher geleert, der Kontakt ueber
 * seine Adresse wiedergefunden.
 */
class SeedsInbox
{
    public const POSTFACH = 'hallo@nordlicht.beispiel';

    /**
     * @param  array<string, Brand>  $marken
     * @return array<string, int>
     */
    public function run(array $marken = []): array
    {
        if (! Schema::hasTable('inbox_mailboxes')) {
            return ['postfach' => 0];
        }

        $marke = $marken['nordlicht'] ?? Brand::query()->where('handle', 'nordlicht')->firstOrFail();

        $this->leeren();

        return BrandContext::runFor($marke, fn () => $this->imMarkenkontext());
    }

    /** @return array<string, int> */
    protected function imMarkenkontext(): array
    {
        LeadHub::create([
            'email' => 'henrike.albers@kammerchor-altona.beispiel',
            'first_name' => 'Henrike',
            'last_name' => 'Albers',
            'full_name' => 'Henrike Albers',
            'status' => 'qualified',
            'source' => 'website',
        ]);

        $postfach = Mailbox::create([
            'name' => 'Studio',
            'email' => self::POSTFACH,
            'from_name' => 'Nordlicht Studio',
            'imap_host' => 'imap.nordlicht.invalid', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'username' => self::POSTFACH,
            'password' => 'demo-kein-echtes-passwort',
            'smtp_host' => 'smtp.nordlicht.invalid', 'smtp_port' => 465, 'smtp_encryption' => 'ssl',
            'inbox_folder' => 'INBOX',
            'sent_folder' => 'Gesendet',
            'import_since' => Carbon::now()->subDays(90),
        ] + $this->newsletterZulassen());

        $fabrik = app(MailboxClientFactory::class);

        if (! $fabrik instanceof DemoImapServerFactory) {
            // Ohne die Bindung im AppServiceProvider holte der Abrufer unten
            // echte Post von einem echten Host. Lieber hier aufhoeren.
            throw new \RuntimeException('statamic-inbox is not bound to the demo server (AppServiceProvider).');
        }

        $server = $fabrik->server($postfach);

        foreach ($this->mails() as [$ordner, $roh]) {
            $server->zustellen($ordner, $roh);
        }

        app(MailboxFetcher::class)->fetch($postfach->fresh());

        $this->zustaende();

        return [
            'postfach' => 1,
            'gespräche' => Conversation::query()->count(),
        ];
    }

    /**
     * Seit statamic-inbox 0.2.0 sortiert der Abrufer Massenmail aus
     * (`skip_bulk`, Vorgabe an): der Newsletter mit `List-Unsubscribe` unten
     * wuerde nie ein Gespraech, und `zustaende()` bricht an „Pixelpost" ab.
     * Die Demo zeigt ihn aber gerade, mit den blockierten Bildern. Die Spalte
     * gibt es erst ab 0.2.0, daher nur setzen, wo sie existiert.
     *
     * @return array<string, bool>
     */
    protected function newsletterZulassen(): array
    {
        return Schema::hasColumn('inbox_mailboxes', 'skip_bulk') ? ['skip_bulk' => false] : [];
    }

    protected function zustaende(): void
    {
        $gespraech = fn (string $betreff) => Conversation::query()
            ->where('subject', 'like', $betreff.'%')
            ->firstOrFail();

        foreach (['Pixelpost', 'Registration form', 'Invoice', 'Thank you'] as $betreff) {
            $gespraech($betreff)->forceFill(['unread' => false])->save();
        }

        // Absichtlich ungelesen: die Liste zeigt den Punkt, das Menue die Zahl.
        $gespraech('New website')->forceFill(['unread' => true])->save();
        $gespraech('Invoice')->forceFill(['status' => Conversation::STATUS_WAITING])->save();
        $gespraech('Thank you')->forceFill(['status' => Conversation::STATUS_CLOSED])->save();
    }

    /** @return list<array{0: string, 1: string}> */
    protected function mails(): array
    {
        $vor = fn (string $abstand) => Carbon::now()->sub($abstand)->toRfc2822String();
        $wir = 'Nordlicht Studio <'.self::POSTFACH.'>';
        $henrike = 'Henrike Albers <henrike.albers@kammerchor-altona.beispiel>';

        return [
            ['INBOX', $this->text([
                'Date' => $vor('6 days'),
                'Message-ID' => '<ha-001@kammerchor-altona.beispiel>',
                'Subject' => 'New website for the chamber choir',
                'From' => $henrike,
                'To' => $wir,
            ], "Hello,\n\nwe are a chamber choir of 28 people and our website is from 2014. We would need a rehearsal calendar, a page for concerts with ticket sales and a protected area for sheet music.\n\nDo you build that kind of thing, and roughly what would it cost?\n\nKind regards\nHenrike Albers\nBoard, Kammerchor Altona\n")],
            ['Gesendet', $this->text([
                'Date' => $vor('5 days'),
                'Message-ID' => '<ns-out-001@nordlicht.beispiel>',
                'In-Reply-To' => '<ha-001@kammerchor-altona.beispiel>',
                'References' => '<ha-001@kammerchor-altona.beispiel>',
                'Subject' => 'Re: New website for the chamber choir',
                'From' => $wir,
                'To' => $henrike,
            ], "Hello Ms Albers,\n\nthank you for your enquiry. That is exactly what we build: a calendar, concerts with checkout and a sheet music area with sign-in.\n\nI suggest a 30-minute call, and you will get an offer afterwards. Does Thursday at 5 pm suit you?\n\nKind regards\nMira Andresen\nNordlicht Studio\n")],
            ['INBOX', $this->text([
                'Date' => $vor('4 hours'),
                'Message-ID' => '<ha-002@kammerchor-altona.beispiel>',
                'In-Reply-To' => '<ns-out-001@nordlicht.beispiel>',
                'References' => '<ha-001@kammerchor-altona.beispiel> <ns-out-001@nordlicht.beispiel>',
                'Subject' => 'Re: New website for the chamber choir',
                'From' => $henrike,
                'To' => $wir,
            ], "Hello Ms Andresen,\n\nThursday at 5 pm works. I will bring our treasurer, who looks after ticket sales.\n\nHenrike\n\nOn ".Carbon::now()->sub('5 days')->format('j F Y').", Nordlicht Studio <".self::POSTFACH."> wrote:\n> Hello Ms Albers,\n>\n> thank you for your enquiry. That is exactly what we build: a calendar,\n> concerts with checkout and a sheet music area with sign-in.\n")],
            ['INBOX', $this->newsletter($vor('1 day'))],
            ['INBOX', $this->text([
                'Date' => $vor('2 days'),
                'Message-ID' => '<tw-001@musikschule-elbufer.beispiel>',
                'Subject' => 'Registration form for the music school',
                'From' => 'Tobias Wendt <t.wendt@musikschule-elbufer.beispiel>',
                'To' => self::POSTFACH,
            ], "Good day,\n\nwe are looking for someone to rebuild our registration form for instrumental lessons. Today the registrations arrive as PDFs by email, and we type everything out by hand.\n\nWould you have capacity in November?\n\nKind regards\nTobias Wendt\nMusikschule am Elbufer\n")],
            ['INBOX', $this->text([
                'Date' => $vor('3 days'),
                'Message-ID' => '<fk-001@praxis-lindhorst.beispiel>',
                'Subject' => 'Invoice NS-2026-041',
                'From' => 'Frida Kolbe <verwaltung@praxis-lindhorst.beispiel>',
                'To' => self::POSTFACH,
            ], "Hello,\n\ninvoice NS-2026-041 lists the September support twice. Could you check that?\n\nThanks and regards\nFrida Kolbe\n")],
            ['Gesendet', $this->text([
                'Date' => $vor('2 days 20 hours'),
                'Message-ID' => '<ns-out-002@nordlicht.beispiel>',
                'In-Reply-To' => '<fk-001@praxis-lindhorst.beispiel>',
                'References' => '<fk-001@praxis-lindhorst.beispiel>',
                'Subject' => 'Re: Invoice NS-2026-041',
                'From' => $wir,
                'To' => 'Frida Kolbe <verwaltung@praxis-lindhorst.beispiel>',
            ], "Hello Ms Kolbe,\n\nyou are right, the item is listed twice. Accounting will send you a corrected invoice by Friday.\n\nKind regards\nMira Andresen\n")],
            ['INBOX', $this->text([
                'Date' => $vor('9 days'),
                'Message-ID' => '<ct-001@halbmond.beispiel>',
                'Subject' => 'Thank you for the relaunch',
                'From' => 'Carla Timm <carla@halbmond.beispiel>',
                'To' => self::POSTFACH,
            ], "Hello Nordlicht,\n\nthe new site has been online since Monday, and the pre-orders for the record are coming in. Thank you!\n\nCarla\n")],
        ];
    }

    /** @param array<string, string> $kopf */
    protected function text(array $kopf, string $inhalt): string
    {
        return "MIME-Version: 1.0\r\n".$this->kopf($kopf)
            ."Content-Type: text/plain; charset=\"UTF-8\"\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            .str_replace("\n", "\r\n", $inhalt);
    }

    /** HTML mit Zaehlpixel und Titelbild von fremden Hosts. Das Addon laedt beide nicht. */
    protected function newsletter(string $datum): string
    {
        $html = <<<'HTML'
            <!DOCTYPE html>
            <html><head><style>body{font-family:Georgia,serif}</style></head>
            <body>
            <img src="https://bilder.pixelpost.invalid/wochenbrief-39.jpg" alt="Cover of the weekly letter 39" width="560">
            <h1>The Web Design Weekly, issue 39</h1>
            <p>This week: why forms with three fields get submitted more often than forms with nine, and a look at typefaces for long texts.</p>
            <p><a href="https://pixelpost.beispiel/ausgabe-39">Read in the browser</a></p>
            <img src="https://zaehler.pixelpost.invalid/open.gif?u=4411" width="1" height="1" alt="">
            </body></html>
            HTML;

        return "MIME-Version: 1.0\r\n".$this->kopf([
            'Date' => $datum,
            'Message-ID' => '<wb-39.4411@pixelpost.beispiel>',
            'Subject' => 'Pixelpost: The Web Design Weekly, issue 39',
            'From' => 'Pixelpost <newsletter@pixelpost.beispiel>',
            'To' => self::POSTFACH,
            'List-Unsubscribe' => '<https://pixelpost.beispiel/abmelden?u=4411>',
        ])."Content-Type: multipart/alternative; boundary=\"b_pixelpost_39\"\r\n\r\n"
            ."--b_pixelpost_39\r\nContent-Type: text/plain; charset=\"UTF-8\"\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            ."The Web Design Weekly, issue 39. https://pixelpost.beispiel/ausgabe-39\r\n\r\n"
            ."--b_pixelpost_39\r\nContent-Type: text/html; charset=\"UTF-8\"\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            .str_replace("\n", "\r\n", $html)."\r\n\r\n--b_pixelpost_39--\r\n";
    }

    /** @param array<string, string> $kopf */
    protected function kopf(array $kopf): string
    {
        $zeilen = '';

        foreach ($kopf as $name => $wert) {
            $zeilen .= "{$name}: {$wert}\r\n";
        }

        return $zeilen;
    }

    /** Ueber den Query Builder: die Modelle tragen den Markenscope. */
    protected function leeren(): void
    {
        foreach (['inbox_attachments', 'inbox_messages', 'inbox_conversations', 'inbox_fetch_failures', 'inbox_mailboxes'] as $tabelle) {
            if (Schema::hasTable($tabelle)) {
                DB::table($tabelle)->delete();
            }
        }

        // Die Zeitleisten-Eintraege zeigen auf Nachrichten-Ids, die es nach
        // dem Leeren nicht mehr gibt; ihr Dedupe-Schluessel wuerde den neuen
        // Eintrag verhindern.
        if (Schema::hasTable('leadhub_events')) {
            DB::table('leadhub_events')->where('source_type', 'inbox_message')->delete();
        }
    }
}
