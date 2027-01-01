<?php

namespace App\Demo;

use Goldnead\BrandContext\Facades\BrandContext;
use Goldnead\EmailTemplates\Services\EmailTemplateCollectionManager;
use Goldnead\EmailTemplates\Support\EmailTemplateBlueprint;
use Goldnead\EmailTemplates\Support\EmailTemplateData;

/**
 * Vier Vorlagen in die et_templates-Sammlung, damit der Schauraum eines hat:
 * echte Einträge, die EmailTemplates::resolve() zurückgibt, statt einer leeren
 * Sammlung und eines layout-Selects ohne Optionen.
 *
 * Drei Dinge macht dieser Seeder:
 *
 *   1. Das layout-Select neu befüllen. Der Blueprint auf der Platte wurde
 *      geschrieben, als config('email-templates.layouts') noch leer war, also
 *      trägt sein Select keine Optionen. Die Optionen entstehen aus den Keys
 *      dieser Config zum Zeitpunkt, an dem der Blueprint gebaut wird — das Addon
 *      baut ihn aber nur neu, wenn er fehlt. Also stoßen wir den kanonischen
 *      Builder des Addons einmal an, damit "Transactional" und "Kampagne"
 *      wählbar werden. Idempotent, und die Marken-Feld-Logik des Addons bleibt.
 *
 *   2. Vier Vorlagen über den öffentlichen CollectionManager schreiben (nicht
 *      per Entry::make von Hand): er wandelt den HTML-Body nach Bard, stempelt
 *      die Marke und ist per Slug idempotent.
 *
 *   3. Eine Vorlage (magic-link) trägt absichtlich unbekannte Merge-Variablen
 *      ({{ login.magic_url }}, {{ login.expires_in }}). Das dokumentierte
 *      "unbekannte Tags bleiben stehen" ist genau der Fall, den ein Schauraum
 *      zeigen soll: ein Tippfehler wird in der Vorschau sichtbar, statt still
 *      im Postfach zu verschwinden.
 */
class SeedsEmailTemplates
{
    /** @return array<string, int> */
    public function run(): array
    {
        $this->blueprintOptionenNachziehen();

        $manager = app(EmailTemplateCollectionManager::class);

        // Die Sammlung, ihr Blueprint und die Live-Preview-Verdrahtung sicher
        // vorhanden — billiger No-op, wenn schon da.
        $manager->ensure();

        // Die Marke steht NICHT in EmailTemplateData: die Entry-Klasse stempelt
        // beim Speichern die aktuelle. Ein Seeder, der einfach durchläuft, legt
        // darum alles unter der Standardmarke ab — genau der Zustand bis zum
        // 03.09.2026: vier Vorlagen, alle `nordlicht`, und unter
        // `chorwerkstatt` eine leere Liste, die sich wie ein kaputter Screen
        // liest statt wie eine leere Marke. Deshalb je Marke ein runFor-Rahmen.
        BrandContext::runFor('nordlicht', function () use ($manager) {
            foreach ($this->vorlagen() as $data) {
                $manager->upsert($data);
            }
        });

        BrandContext::runFor('chorwerkstatt', function () use ($manager) {
            foreach ($this->chorwerkstattVorlagen() as $data) {
                $manager->upsert($data);
            }
        });

        return [
            'vorlagen' => \Statamic\Facades\Entry::query()
                ->where('collection', EmailTemplateCollectionManager::HANDLE)
                ->count(),
        ];
    }

    /**
     * Den Blueprint einmal über den Builder des Addons neu schreiben, damit das
     * layout-Select die Keys aus config('email-templates.layouts') als Optionen
     * bekommt. Ohne das sieht ein Redakteur ein Auswahlfeld, das nichts wählen
     * lässt.
     */
    protected function blueprintOptionenNachziehen(): void
    {
        EmailTemplateBlueprint::make()->save();
    }

    /**
     * @return array<int, EmailTemplateData>
     */
    protected function vorlagen(): array
    {
        return [
            // Kampagne: die einzige der vier mit der Marketing-Hülle. Nutzt nur
            // dokumentierte Merge-Variablen, inklusive der Abmelde-URL im Body
            // (dort gehört sie hin, nicht in die Blade-Hülle).
            EmailTemplateData::fromArray([
                'slug' => 'willkommen',
                'title' => 'Welcome',
                'subject' => 'Welcome to {{ sender.name }}, {{ contact.first_name }}',
                'preview' => 'Good to have you here.',
                'layout' => 'kampagne',
                'body' => '<h2>Hello {{ contact.first_name }},</h2>'
                    .'<p>good to have you on the list. We write to you as '
                    .'{{ contact.full_name }} at {{ contact.email }}.</p>'
                    .'<p>One exercise to take away every two weeks, nothing more.</p>'
                    .'<p><a href="{{ unsubscribe_url }}">If it gets too much, unsubscribe here.</a></p>',
                'description' => 'Greeting after signing up. Campaign layout.',
            ]),

            // Transaktional: Beleg nach einer Zahlung. Der Betrag steht als
            // krummer Wert aus DemoData im Text, damit die Formatierung an einer
            // Zahl mit Nachkommastelle geprüft wird.
            EmailTemplateData::fromArray([
                'slug' => 'zahlung-bestaetigt',
                'title' => 'Payment confirmed',
                'subject' => 'Payment confirmed, {{ contact.first_name }}',
                'preview' => 'We have received your payment.',
                'layout' => 'transactional',
                'body' => '<p>{{ contact.salutation }},</p>'
                    .'<p>we received your payment of <strong>'
                    .number_format(DemoData::AWKWARD_AMOUNTS['krumm'] / 100, 2, '.', ',')
                    .'&nbsp;EUR</strong> on {{ date }}. Thank you.</p>'
                    .'<p>Your access is open from now on.</p>',
                'description' => 'Receipt after a successful payment.',
            ]),

            // Transaktional: Kündigungsbestätigung. Ruhig, keine Rückgewinnung.
            EmailTemplateData::fromArray([
                'slug' => 'abo-gekuendigt',
                'title' => 'Subscription cancelled',
                'subject' => 'Sorry to see you go, {{ contact.first_name }}: your subscription is ending',
                'preview' => 'We have received your cancellation.',
                'layout' => 'transactional',
                'body' => '<p>Hello {{ contact.first_name }},</p>'
                    .'<p>we have received your cancellation. Your access stays until the '
                    .'end of the paid period, then it ends.</p>'
                    .'<p>If you want to come back, you know where to find us.</p>',
                'description' => 'Confirmation after a subscription cancellation.',
            ]),

            // Transaktional, und absichtlich mit unbekannten Merge-Variablen:
            // {{ login.magic_url }} und {{ login.expires_in }} stehen NICHT im
            // dokumentierten Beispielsatz. In der Vorschau bleiben sie sichtbar
            // stehen — der dokumentierte Fall, den der Schauraum zeigen soll.
            EmailTemplateData::fromArray([
                'slug' => 'magic-link',
                'title' => 'Sign-in link',
                'subject' => 'Your sign-in link, {{ contact.first_name }}',
                'preview' => 'One click and you are in.',
                'layout' => 'transactional',
                'body' => '<p>Hello {{ contact.first_name }},</p>'
                    .'<p>click the link and you are signed in:</p>'
                    .'<p><a href="{{ login.magic_url }}">Sign in now</a></p>'
                    .'<p>The link expires in {{ login.expires_in }}. If this was not '
                    .'you, ignore this email.</p>',
                'description' => 'Passwordless login. Deliberately carries two unknown '
                    .'merge variables to show that "unknown tags stay in place".',
            ]),
        ];
    }

    /**
     * Dieselben vier Sorten für die zweite Marke, damit ein Durchgang unter
     * `chorwerkstatt` nicht auf eine leere Liste läuft und man die Hüllen in
     * zwei Farben nebeneinander sehen kann (Chorwerkstatt Nord: #7a4a1e).
     *
     * Eigene Slugs, weil ein Slug je Sammlung eindeutig ist: die Marke steht im
     * Eintrag, nicht im Dateinamen.
     *
     * Der Inhalt ist der einer Chorwerkstatt und nicht der eines Abo-Produkts:
     * Workshops mit festen Terminen, kein Abo, keine Rückgewinnung.
     *
     * @return array<int, EmailTemplateData>
     */
    protected function chorwerkstattVorlagen(): array
    {
        return [
            // Die einzige mit der Kampagnen-Hülle, Gegenstück zu `willkommen`.
            EmailTemplateData::fromArray([
                'slug' => 'cw-willkommen',
                'title' => 'Welcome to Chorwerkstatt',
                'subject' => 'Welcome to Chorwerkstatt, {{ contact.first_name }}',
                'preview' => 'What to expect and when we write.',
                'layout' => 'kampagne',
                'body' => '<h2>Hello {{ contact.first_name }},</h2>'
                    .'<p>you are now on the {{ sender.name }} list. We write to you at '
                    .'{{ contact.email }} when a new workshop date is set.</p>'
                    .'<p>Once a month, plus an exercise that works without a choir too. '
                    .'Nothing else.</p>'
                    .'<p><a href="{{ unsubscribe_url }}">If it gets too much, unsubscribe here.</a></p>',
                'description' => 'Greeting after signing up. Campaign layout, Chorwerkstatt brand.',
            ]),

            // Beleg nach der Anmeldung. Wieder der krumme Betrag, damit die
            // Formatierung an einer Nachkommastelle geprüft wird.
            EmailTemplateData::fromArray([
                'slug' => 'cw-workshop-bestaetigt',
                'title' => 'Workshop place confirmed',
                'subject' => 'Your place on {{ date }} is confirmed, {{ contact.first_name }}',
                'preview' => 'Registration and payment have arrived.',
                'layout' => 'transactional',
                'body' => '<p>{{ contact.salutation }},</p>'
                    .'<p>your place is booked. We received <strong>'
                    .number_format(DemoData::AWKWARD_AMOUNTS['krumm'] / 100, 2, '.', ',')
                    .'&nbsp;EUR</strong> on {{ date }}.</p>'
                    .'<p>Bring comfortable clothes and something to drink. We provide the sheet music.</p>',
                'description' => 'Receipt after registration and payment for a workshop.',
            ]),

            // Erinnerung kurz vorher. Der Fall, den ein Abo-Produkt nicht hat.
            EmailTemplateData::fromArray([
                'slug' => 'cw-probe-erinnerung',
                'title' => 'Rehearsal day reminder',
                'subject' => 'The day after tomorrow, {{ contact.first_name }}',
                'preview' => 'A short reminder of your date.',
                'layout' => 'transactional',
                'body' => '<p>Hello {{ contact.first_name }},</p>'
                    .'<p>we will see you on {{ date }}. We start on time, '
                    .'so allow a few minutes of buffer.</p>'
                    .'<p>If you cannot make it after all, let us know. Then someone '
                    .'from the waiting list moves up.</p>',
                'description' => 'Reminder two days before the workshop.',
            ]),

            // Abmeldung. Ruhig, keine Rückgewinnung, wie beim Gegenstück.
            EmailTemplateData::fromArray([
                'slug' => 'cw-abmeldung-bestaetigt',
                'title' => 'Unsubscribe confirmed',
                'subject' => 'You are unsubscribed, {{ contact.first_name }}',
                'preview' => 'We will not write to you any more.',
                'layout' => 'transactional',
                'body' => '<p>Hello {{ contact.first_name }},</p>'
                    .'<p>we have received your request. We will not write to you from now on.</p>'
                    .'<p>The dates stay public on our site.</p>',
                'description' => 'Confirmation after leaving the list.',
            ]),
        ];
    }
}
