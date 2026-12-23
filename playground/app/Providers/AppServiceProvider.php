<?php

namespace App\Providers;

use Goldnead\IdentityContracts\Contracts\ContactLocator;
use Goldnead\IdentityContracts\Identity;
use Goldnead\Leadhub\Models\Contact;
use Goldnead\Leadhub\Support\EmailNormalizer;
use Goldnead\Notifications\Facades\Notifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Statamic\Events\UserRegistering;
use Statamic\Facades\User;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Die einzige Stelle, an der der Join per E-Mail auf einen CRM-Kontakt
        // lebt (so sagt es das README von statamic-identity-contracts). Ohne
        // diese Bindung ist der NullContactLocator aktiv: jede Auflösung geht
        // ins Leere, jede Aktivität und jede Meldung bleibt ohne contact_uuid,
        // und der Empfänger-Filter der Meldungen ist tot.
        //
        // Bewusst VOR der Mollie-Logik unten, weil die bei einem Testschlüssel
        // früh zurückkehrt — eine Bindung dahinter würde dann nie greifen.
        //
        // Marken-Verhalten: liegt eine aktuelle Marke an, sucht der Kontakt im
        // globalen Scope dieser Marke (dieselbe Adresse existiert im Demo unter
        // zwei Marken). Ohne aktuelle Marke — Konsole, Queue — ohne Scope, damit
        // der Join überhaupt einen Treffer findet, statt an der Marken-Sperre
        // zu scheitern.
        $this->app->bind(ContactLocator::class, function () {
            return new class implements ContactLocator
            {
                public function locateByEmail(string $email): ?Identity
                {
                    $normalized = EmailNormalizer::normalize($email);

                    if ($normalized === null) {
                        return null;
                    }

                    $contact = $this->query()->where('email_normalized', $normalized)->first();

                    return $contact ? $this->toIdentity($contact) : null;
                }

                public function locateByUuid(string $uuid): ?Identity
                {
                    $contact = $this->query()->where('uuid', $uuid)->first();

                    return $contact ? $this->toIdentity($contact) : null;
                }

                protected function query()
                {
                    // Mit anliegender Marke im Scope bleiben, sonst darüber hinweg.
                    if (app()->bound('brand-context') && app('brand-context')->hasCurrent()) {
                        return Contact::query();
                    }

                    return Contact::withoutGlobalScopes();
                }

                protected function toIdentity(Contact $contact): Identity
                {
                    return Identity::contact(
                        (string) $contact->uuid,
                        $contact->email,
                        $contact->displayName(),
                    );
                }
            };
        });

        // statamic-teams 0.4.0 liest `teams.claims.policy` aus der Konfiguration
        // nirgends: die Policy kommt aus dem Container (`bindIf` auf
        // DenyClaimPolicy), und der Konfigurationsschluessel, den die Doku
        // nennt, bleibt wirkungslos. Die Bindung hier gewinnt. Steht der Fix
        // im Addon, ist diese Zeile ueberfluessig, aber harmlos.
        if (interface_exists(\Goldnead\Teams\Contracts\ClaimPolicy::class)) {
            $this->app->bind(\Goldnead\Teams\Contracts\ClaimPolicy::class, \App\Claims\DemoClaimPolicy::class);
        }

        // statamic-inbox erreicht auf der Demo nie einen Mailserver: Abruf,
        // Verbindungstest und Antwort laufen gegen einen Server im Speicher
        // bzw. ins Systemlog (App\Demo\Postfach). Das Addon bindet seine echten
        // Adapter per `bindIf`, eine Bindung hier gewinnt. Bewusst VOR der
        // Mollie-Logik, die frueh zurueckkehrt.
        if (interface_exists(\Goldnead\StatamicInbox\Contracts\MailboxClientFactory::class)) {
            $this->app->singleton(\Goldnead\StatamicInbox\Contracts\MailboxClientFactory::class, \App\Demo\Postfach\DemoImapServerFactory::class);
            $this->app->singleton(\Goldnead\StatamicInbox\Contracts\TransportFactory::class, \App\Demo\Postfach\DemoSmtp::class);
        }

        // The demo talks to Mollie's real test account when a test key is
        // configured, and falls back to the local stand-in when it is not.
        //
        // Deliberately keyed on the key rather than on an env flag: a demo that
        // claims to have run a real checkout while quietly using a fake is worse
        // than one that admits it has no key. `test_` is Mollie's own prefix, so
        // a live key here would be a mistake and is refused.
        $schluessel = (string) config('statamic-payments.key');

        if (str_starts_with($schluessel, 'test_')) {
            return;
        }

        if ($schluessel !== '') {
            throw new \RuntimeException(
                'Der Playground nimmt nur einen Mollie-TEST-Schlüssel. Ein Live-Schlüssel würde echtes Geld bewegen.'
            );
        }

        $this->app->singleton(\Goldnead\StatamicPayments\Contracts\PaymentGateway::class, \App\Support\PlaygroundGateway::class);

        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->meldungsTypenRegistrieren();

        // Das Demo nimmt keine fremden Konten an (Adrian, 17.11.2026). Statamics
        // eigene Route `/!/auth/register` hat keinen Schalter; `false` bricht sie
        // ab, bevor gespeichert wird. Die Route der App-API: config/app-api.php.
        Event::listen(UserRegistering::class, fn () => false);

        // Chorfinder (directory, messaging, community): drei Meldungen ueber die
        // verzoegerte Zustellung von statamic-notifications 1.11.
        \App\Demo\ChorfinderMeldungen::typenRegistrieren();
        \App\Demo\ChorfinderMeldungen::hoeren();

        // statamic-inline-edit: the demo page keeps picture paths in grid
        // rows. Tell the text save route, so it refuses to write them as text.
        if (class_exists(\Goldnead\StatamicInlineEdit\InlineEdit::class)) {
            \Goldnead\StatamicInlineEdit\InlineEdit::imageCells(
                fn (array $row, string $column) => $column === 'value'
                    && preg_match('~^/assets/.+\.(jpe?g|png|webp)$~i', (string) ($row['value'] ?? '')) === 1
            );
        }

        // Postfaecher der Inbox sind auf der Demo nur zum Ansehen da, siehe
        // die Middleware. Das Demo-Konto ist Superuser, ein Recht zu entziehen
        // griffe nicht.
        $this->app['router']->pushMiddlewareToGroup(
            'statamic.cp.authenticated',
            \App\Http\Middleware\PostfaecherSchreibgeschuetzt::class,
        );
    }

    /**
     * Die fünf Meldungs-Typen des Demos. Typen MÜSSEN in einem Provider stehen,
     * nicht im aufrufenden Code (README statamic-notifications): die Registry
     * lebt pro Prozess, und ein ad hoc registrierter Typ ist dem geplanten
     * Digest-Prozess unbekannt und wird dort still übersprungen.
     *
     * Jeder Typ sagt, wie er heißt (label), über welche Kanäle er voreingestellt
     * geht (defaultChannels) und wie er rendert (renderUsing). Das Wording und
     * die URL gehören dem Host, nie dem Addon — deshalb ist render ein Closure.
     *
     * Alle fünf gehen nur das Team an (Adrian, 23.12.2026): `appliesTo` hält sie
     * aus der Einstellungsseite der Mitglieder heraus. Am Versand ändert es nichts.
     */
    protected function meldungsTypenRegistrieren(): void
    {
        Notifications::registerType('payment.paid', function ($type) {
            $type->label('Zahlung eingegangen')
                ->appliesTo(self::istTeam(...))
                ->defaultChannels(['in_app', 'mail', 'digest'])
                ->renderUsing(fn ($item) => [
                    'message' => $item->message ?? 'Eine Zahlung ist eingegangen.',
                    'link' => $item->link ?? '/cp/payments',
                ]);
        });

        // Als einziger Typ pflichtig: eine fehlgeschlagene Zahlung muss den
        // Empfänger erreichen, auch wenn er sonst alles abgeschaltet hat.
        // required() ignoriert Präferenzen — sparsam einzusetzen, hier zu Recht.
        Notifications::registerType('payment.failed', function ($type) {
            $type->label('Zahlung fehlgeschlagen')
                ->appliesTo(self::istTeam(...))
                ->defaultChannels(['in_app', 'mail'])
                ->required()
                ->renderUsing(fn ($item) => [
                    'message' => $item->message ?? 'Eine Zahlung ist fehlgeschlagen.',
                    'link' => $item->link ?? '/cp/payments',
                ]);
        });

        Notifications::registerType('funnel.completed', function ($type) {
            $type->label('Funnel abgeschlossen')
                ->appliesTo(self::istTeam(...))
                ->defaultChannels(['in_app', 'digest'])
                ->renderUsing(fn ($item) => [
                    'message' => $item->message ?? 'Ein Funnel wurde abgeschlossen.',
                    'link' => $item->link ?? '/cp/funnels',
                ]);
        });

        Notifications::registerType('subscription.cancelled', function ($type) {
            $type->label('Abo gekündigt')
                ->appliesTo(self::istTeam(...))
                ->defaultChannels(['in_app', 'mail'])
                ->renderUsing(fn ($item) => [
                    'message' => $item->message ?? 'Ein Abo wurde gekündigt.',
                    'link' => $item->link ?? '/cp/payments/subscriptions',
                ]);
        });

        Notifications::registerType('booking.requested', function ($type) {
            $type->label('Termin angefragt')
                ->appliesTo(self::istTeam(...))
                ->defaultChannels(['in_app', 'mail'])
                ->renderUsing(fn ($item) => [
                    'message' => $item->message ?? 'Ein Termin wurde angefragt.',
                    'link' => $item->link ?? '/cp/bookings',
                ]);
        });
    }

    /** Team ist, wer ins Control Panel darf. Kontakte und Mitglieder dürfen es nicht. */
    public static function istTeam(Identity $empfaenger): bool
    {
        $nutzer = $empfaenger->userId === null ? null : User::find($empfaenger->userId);

        return $nutzer !== null && ($nutzer->isSuper() || $nutzer->hasPermission('access cp'));
    }
}
