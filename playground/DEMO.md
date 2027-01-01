# The demo project

A small agency, **Nordlicht Studio**, with three clients. All addons of the family installed
together, each brand with its own look, commerce running against Mollie's test account.

It is two things at once, on purpose:

1. **A showroom.** Show someone what the family can do without touching a client installation.
2. **The only test that runs everything together.** Every addon has its own test suite and none of
   them knows about the others. Twenty addons in one site is a situation nobody else creates, and
   that is exactly where the bugs are.

The second purpose is the more important one. The seed data is therefore **deliberately awkward**,
not pretty: see `app/Demo/DemoData.php`.

## The three clients

| Handle | Name | What they sell |
|---|---|---|
| `chorwerkstatt` | Chorwerkstatt Nord | Course, membership (subscription), training (three instalments), workshop, a free freebie |
| `halbmond` | Kollektiv Halbmond | Record, ticket, fan club (subscription) |
| `lindhorst` | Praxis Lindhorst | Intro session (free), five-session card, ongoing coaching (subscription with trial) |

Plus `nordlicht` as the agency's default brand and `sonderzeichen`, a brand whose name carries the
characters that break a mail header, a URL and an HTML attribute.

## Setting it up

The demo can be rebuilt from a fresh clone, and that is tested, not just claimed. Requirement: the
sibling repos sit next to it (`../../statamic-*`). The playground links them as path repositories, so
a local change is visible here immediately.

```bash
cp .env.example .env
touch database/database.sqlite      # SQLite does not create the file itself
composer install
php artisan key:generate

# CACHE_STORE=array only for this one call: the .env sets the cache to
# `database`, and this very migration creates the cache table. Without the
# prefix, `migrate` runs into "no such table: cache".
CACHE_STORE=array php artisan migrate --force

php artisan demo:seed
```

**Sign in:** `mira@nordlicht.beispiel` / `demo-local-password`. `SeedsTeam` creates the account; it
is the only one with superuser rights, the other four are deliberately restricted. Until 25 August
2026 the README and this file named an account `studio@local` that no step created and that is not
in the repo: whoever rebuilt the clone could not get in.

**No `vendor:publish --force`.** Since `config/` is versioned, that would overwrite exactly the
decisions of the demo that carry the setup: the product catalogue, the brand mapping, the LeadHub
feature switches, the file driver for users. The first clone build failed on this, and the error
looked like an addon bug. Whatever built files an addon needs (`public/vendor/…`) are already in the
repo.

`demo:seed` is **repeatable**. The second run is the one that finds the bugs: it hits everything that
cannot be written twice, and that is exactly what exposed several correct decisions of other addons
while this demo was being built (the activity log cannot be changed, the status column of an access
grant is protected against mass assignment, a step slug is unique per funnel).

`demo:seed --fresh` clears the commerce data first.

### The order is not arbitrary

- **Team before people.** `SeedsCrm` assigns contacts to CP accounts; in a fresh clone there are
  none yet. That is what killed the first clone build.
- **Automations before webhooks.** The automation installed from the template hangs on the
  `webhook_manager.outbound_failed` trigger and has to exist before the dead receiver fires.
- **Identity after the people.** The actors of the activities are the contacts there.

### What the setup creates

86 of the 105 tables carry data (as of 16 September 2026, after `demo:seed --fresh`). The nineteen
empty ones are empty for a reason:

- `marketing_campaigns`, `marketing_templates`: the flat driver, the content lives as YAML under
  `content/marketing/` and is **not** empty there.
- `marketing_message_events`, `funnel_mail_deliveries`, `leadhub_sync_logs`,
  `payment_webhook_events`, `payment_chargebacks`: runtime traces. They appear when something is
  really sent, clicked, synced or charged back, not before.
- `invoice_vat_id_checks`: no invoice is waiting for a check. The empty state says exactly that.
- `automation_settings`, `automation_opt_outs`, `leadhub_settings`, `webhook_settings`: settings and
  opt-out stores that only appear on use.
- `users` (Statamic is a file store there), `sessions`, `cache_locks`, `jobs`, `job_batches`,
  `failed_jobs`, `password_reset_tokens`: Laravel and Statamic themselves.

**This count belongs on a freshly seeded demo, not on your own working copy.** The local SQLite
collects rows over many runs that no seeder writes any more, and therefore looks fuller than any
rebuild. On 16 September 2026 there were revenue rows, withdrawals and cancellations locally that
did not exist on the public demo. To know what a visitor sees, count there:
`ssh … docker exec -u www-data … statamic-demo php -r '…'`.

Exactly one error is in the log afterwards, and it is intended: the outbound webhook to
`127.0.0.1:9` fails on purpose, so that the retry schedule, error classification and circuit breaker
have something to do.

### The volume, and why it is an exception

Every seeder here writes states: one row for each case a screen has to be able to render.
`SeedsInsights` is the only one that writes **volume** instead: around three hundred payments over
eighteen months, with growth, a summer dip, a December peak, referral sources, two currencies,
refunds, recovered carts and bumps.

The reason is `statamic-insights`. With eleven payments over three months a reporting addon cannot
answer a single question anyone asks a revenue chart; an empty history does not look like little
revenue but like a broken addon. The data is therefore deliberately **unremarkable**. The ugly
individual cases stay in `SeedsCommerce` and remain visible there, because three hundred special
cases would no longer be a hint but noise.

Three things depend on this and came up while building:

- **Order.** `SeedsInsights` runs **after** `SeedsInvoices`. The invoice seeder writes an invoice for
  every paid payment, and three hundred demo invoices per run would be a consecutive number series
  nobody asked for. Both places that run over all payments (`SeedsInvoices`, `SeedsAutomations`)
  exclude the volume via `provider_id not like 'demo_ins_%'`.
- **The agency now sells too.** Nordlicht Studio is the default brand: whoever signs in lands there.
  Without its own products the first screen of the showroom would be an empty revenue view. Hence
  `studio-website` and `studio-betreuung` in the catalogue.
- **One product per order.** `payment_items` is unique on `(payment_id, product)`: the same sheet
  music as bump and as upsell is not a second line item but an abort.

### Suite round of 23 September 2026 (ThriveCart tour)

Four own seeders, all after the volume and after the invoices, all repeatable. They write payments
via `DB::table()` **without `PaymentPaid`**; `SeedsInvoices` and `SeedsAutomations` exclude them via
`DemoData::MENGEN_PRAEFIXE` (`demo_ins_`, `demo_abo_`, `demo_seats_`, `tr_affdemo_`). `--fresh` also
wipes `affiliate_commissions`, `affiliate_payouts`, `affiliate_referrals`, `offer_seats`,
`offer_seat_pools`.

| Seeder | Addon | What gets created (brand Chorwerkstatt) |
|---|---|---|
| `SeedsAbos` | insights I1 | 57 subscriptions, around 287 paid cycles over 18 months: memberships with cancellations, price up (expansion) and down (contraction), annual passes, Swiss francs, two paused (with `paused_at` if payments P1 is migrated), two with a pause history, one suspended, two trials, three instalment plans |
| `SeedsInvoiceExports` | invoices R1, R2 | Five frozen documents `NL2026-08-901` to `-905` in August 2026: domestic 19 % and 7 %, OSS AT 20 %, OSS FI 25.5 %, reverse charge FR, one credit note. Numbers outside the counter |
| `SeedsOffers` | offers O1–O7 | `cw-workshop-spende` (pay what you want, from €10, DE/AT/CH only, short link `/go/workshop-herbst`, switches to `/warteliste` in ten days), `cw-mitglied-monatlich` (sign-up fee €49), coupon `CHOR20` (first three payments, main product only, funnel-wide, link + QR), `cw-stimmgruppe` (10 seats) with one purchased allocation: Sofie accepted, Alex is invited. Pages `/workshop` and `/warteliste` |
| `SeedsAffiliates` | affiliates X1–X3 | Five affiliates (active, active with 40 %, applied, association, blocked), rates on `offer:cw-stimmgruppe` (25 %), `cw-notenpaket` (bump 10 %), `cw-mitgliedschaft` (€5 fixed, 6 follow-up payments), JV contract with Jonas (30 %, one month old, five to go), 49 clicks, seven sales (link, bump, coupon `CLARA10`, JV, fixed amount, one without affiliate), seven commissions, one paid payout of €287.65. Page `/chorwerkstatt/partner` |

Since the same round `SeedsCourses` carries K1 to K6 in the course `einsingen-leiten`: lesson
`warum-einsingen` as a block builder (text, note, columns, download, FAQ, button), drip on the 15th
of the month, week 3 only for the group `team` and the tag "Chorleitung" (choir direction), a failed
payment pauses the drip (Mo Lindqvist is paused like that), five team seats, package
`chorleitung-paket` (the buyer `kasse@chor.beispiel` bought it and has a choir director in the team).
The quiz lesson `quiz-fundament` hangs on the questionnaire `cw-stimm-check` (pass mark 13 points),
Bärbel failed with 9 points. `courses:install` runs with `--merge` so the new fields get into
existing blueprints. Lessons render via `course_lesson_demo`.

**Tour** (CP pages with `?brand=chorwerkstatt`):

- Subscription metrics: `/cp/insights/subscriptions`, reports under
  `/cp/insights/reports/payments.mrr_movements` (and `subscription_cohorts`, `upcoming_charges`,
  `subscription_forecast`). After a deploy run `cache:clear`, Statamic caches the nav addresses.
- Tax report: `/cp/utilities/invoice-exports?brand=chorwerkstatt&month=2026-08`
- Offers and seats: `/cp/utilities/offers` → the workshop for the section → sold seats; coupons
  `/cp/utilities/coupons`; short link `/go/workshop-herbst?coupon=CHOR20`. The management and accept
  links are only in the mail log (tokens are random, the demo is open).
- Affiliates: `/cp/affiliates/partners`, `…/commissions`, `…/payouts` (CSV), `…/jv`, `…/rates`.
  Affiliate area `/chorwerkstatt/partner`, signed in as `clara.brandt@partner.beispiel`.
- Course: `/courses/einsingen-leiten/warum-einsingen` as `kasse@chor.beispiel`,
  `/courses/stimme-grundlagen/quiz-fundament` as `baerbel@kurs.beispiel`.

All frontend accounts use `demo-local-password`; the pages show a sign-in form (`partials/anmelden`).
Short links and QR codes point to `https://demo.adriangoldner.dev` (`config/statamic-offers.php`,
locally changeable via `OFFERS_LINKS_BASE_URL`). The consent service `affiliates` is in
`config/statamic-consent.php`; without it the affiliate programme never sets a cookie.

#### Second round: payments, funnels, automations

| Seeder | Addon | What gets created |
|---|---|---|
| `SeedsAbos` (extended) | payments P1–P3, O6 | `abo48` paused in the customer account until five weeks from now, with an earlier pause in the history; `abo49` paused in the CP without a date; `abo38` switched from Plus to membership (`meta.switches`), card expires in six weeks; `abo58` with `CHOR20` on the first three cycles (two paid at €15.20). The two "back from pause" ones show resumed subscriptions |
| `SeedsCommerce` (catalogue) | payments P1, P2, P4, P9 | `cw-mitgliedschaft` pausable, switchable to `cw-mitgliedschaft-plus` and `cw-jahrespass` (both new in the catalogue); the annual pass replaces a running membership; the instalment training cannot be cancelled by the customer in the account. Payments now carry their brand |
| `SeedsKundenkonto` | payments P7, P9 | Chorwerkstatt brand settings: greeting, pausing and switching allowed, block list `wegwerf.example` |
| `SeedsSuiteKasse` | funnels F1–F7 | Funnel `suite-kasse`: offers `sk-workshop` (two payment options, DE/AT/CH), bumps `sk-noten` and `sk-aufnahme` with rules per payment option, `sk-spende` (amount field), A/B test on purchase with 200 visits, three to ten days old (B wins 42:10; funnels only decides from 100 visits per variant, the last of which is one day old), `SUITE10`, in-app notice, tracking snippet, pixel ID as placeholder. Page `/einbetten-beispiel` |
| `SeedsSuiteAutomations` | automations A1, A2 | Ten workflows under Chorwerkstatt, each with one trigger and one log node (no mail), all `sync`. Three real runs with a set brand: subscription paused, course enrolled, upsell declined |

The consent service `meta_pixel` is in `config/statamic-consent.php`. `FUNNELS_META_CAPI_TOKEN` is
**not** set on the demo; nothing goes to Meta. Captcha and abandoned-cart emails stay off (real keys,
real mail).

**New addon templates.** `resources/views/vendor/` is ignored, the published templates do not come
with the build. `deploy/rollout.sh` therefore rewrites those of payments (customer account) and
funnels (checkout) with `--force` on every rollout. Locally once:

```bash
php artisan vendor:publish --tag=statamic-payments-views --force
php artisan vendor:publish --tag=statamic-funnels-views --force
php artisan vendor:publish --tag=statamic-funnels --force   # embed.js, funnels.css
```

**Tour, second round:**

- Subscriptions: `/cp/utilities/subscriptions?brand=chorwerkstatt`, search for `abo48`, `abo38`,
  `abo58`.
- Customer account: `/!/statamic-payments/konto/anmelden`, address `abo48@beispiel.de`; the sign-in
  link is in the mail log. There you see the subscription paused until a date, with a resume action.
  Use `abo38@beispiel.de` for the switch.
- Checkout: `/f/suite-kasse/kasse?coupon=SUITE10` (variant B, coupon prefilled, country, the section
  option ticks the practice recordings), `/f/suite-kasse/aufzeichnung` (amount field). With an
  Instagram or Facebook browser a notice appears to open the page in a normal browser.
- CP: `/cp/utilities/funnels` → the suite checkout with rules (A/B, bump rules, settings).
- Workflows: `/cp/automations`, runs under `/cp/automations/runs`.

**Webhook bridges (24 September 2026).** `SeedsSuiteWebhooks` creates three outbound webhooks on
suite moments in Chorwerkstatt: `payments.subscription_paused`, `offers.seat_accepted`,
`courses.learner_enrolled`. The target is `https://example.invalid/hook`; `.invalid` never resolves,
every delivery fails immediately and shows as a row with an error in the delivery list. The
deliveries are created during the seed run by the real events (seats of Sofie and Tom, paused
subscription, enrolment). Plus the matching seat-accepted workflow in automations. Tour: Webhooks →
Outbound → the seat-accepted webhook to the team list (grouped triggers, payload preview),
deliveries.

Published language files of webhook-manager (`resources/lang/vendor/webhook-manager`,
`lang/vendor/webhook-manager`, both ignored) override the labels of the package. Do not publish them;
the addon does not need them.

**Embedding from a page of your own (F4).** The demo cannot provide a foreign origin.
`/einbetten-beispiel` shows the snippet and runs it once on the same origin. From outside:

1. In the CP under Funnels → the suite checkout → Settings, add the origin of your own page under
   embedding, e.g. `http://localhost:8000` (scheme, host, port, no path).
2. Create an HTML file with the snippet from `/einbetten-beispiel` and serve it from exactly this
   origin (`python3 -m http.server 8000`), not as `file://`.
3. Load the popup and the embedded checkout. Without the entry the browser refuses the frame
   (`frame-ancestors` in the checkout's response), and the popup then opens as a new window.

The nightly reset removes the entry again.

### Inbox (statamic-inbox, 25 September 2026)

`SeedsInbox` creates the mailbox "Studio" (`hallo@nordlicht.beispiel`) under `nordlicht` with five
conversations: a thread with Henrike Albers (LeadHub contact, three mails, the last one with a quote
and unread), an HTML newsletter with blocked remote images, an enquiry without a contact, an invoice
question in status "waiting", and a completed thank-you. The mails run through the addon's real
fetcher, but from an in-memory server. CP: `/cp/inbox`.

**The demo never reaches a mail server.** Three safeguards, each sufficient on its own:

1. `AppServiceProvider` binds `MailboxClientFactory` to `App\Demo\Postfach\DemoImapServerFactory`
   (memory, `inbox:fetch` finds nothing, the connection test succeeds without a connection) and
   `TransportFactory` to `DemoSmtp` (replies go to the system log). Important: the addon sends via
   the mailbox's SMTP, not via the site mailer. `MAIL_MAILER=log` alone would not catch it.
2. `PostfaecherSchreibgeschuetzt` answers creating, changing and testing a mailbox with 403. The demo
   account is a superuser, a revoked permission would not apply there. Viewing works.
3. The mailbox hosts are under `.invalid`.

The role `agentur` has `view inbox` and `reply inbox`, not `manage inbox mailboxes`. The demo has no
scheduler; `inbox:fetch` would run against the empty in-memory server anyway.

## Mollie

The playground takes a **test key** from `MOLLIE_KEY` and then runs against Mollie's real test
account. Without a key it falls back to `App\Support\PlaygroundGateway`. A **live key is refused**: a
demo that claims to have paid for real while asking a dummy is worse than one that admits it has no
key.

Mollie checks whether the webhook address is reachable from **its** side and rejects `localhost` with
422. The playground therefore sets `webhook_url => false` and **fetches** the state instead of having
it pushed:

```bash
php artisan demo:poll        # everything still open
php artisan demo:poll 49     # one specific payment
```

This is the same method the webhook route calls. For production it is **wrong**: whoever closes the
tab is followed up by a webhook and by nothing else.

Test card: `4242 4242 4242 4242`, an expiry date in the future, any three digits as CVC.

## What is broken on purpose

Do not touch, that is the point:

- **Offers** pointing at a product that does not exist or that the catalogue rejects
- **Products** with a negative price, a price as text, without a price, and one with a dot in the
  handle
- A **product row that tries to shadow the configuration** (`cw-kurs`, 259.00 instead of 249.00: the
  configuration wins and the screen says so), and a **product pointer to a concert that was never
  created** (`sz-phantom`: flagged and counted above the table)
- **Coupons** that are expired, not yet started, used up or typed as 500 %
- A **subscription** the provider never confirmed, and one it suspended
- The funnel **`sackgassen`**: a loop, an orphan, a dead end, a disabled step in the middle, a slug
  that looks like an addon path, and a label over 200 characters
- The funnel **`vinyl`** has a deadline that is already over
- A post without a brand, one dated in the future, one from 1999, one draft
- An **outbound webhook to `127.0.0.1:9`** that never answers: it is the only error in the log after
  a setup, and it is meant to be there. Without it the retry schedule, error classification and
  circuit breaker would have nothing to do
- A **date in the night of the clock change** (28 March 2027, 02:30, an hour that does not exist) and
  one in a different time zone from its event
- An **account without any role** and one whose name carries `&`, `<` and quotation marks
- A **mail template with a placeholder nobody fills**: unknown tags stay in place instead of silently
  disappearing

## The setup in code

```
app/Demo/DemoData.php            The awkward values, in one place
app/Demo/SeedsBrands.php         Five brands
app/Demo/SeedsCommerce.php       Catalogue, offers, coupons, payments, subscriptions
app/Demo/SeedsProducts.php       Eleven product records, all six types, two deliberately crooked
app/Demo/SeedsTeam.php           Five accounts, three roles, four brand assignments
app/Demo/SeedsCrm.php            Contacts, companies, tasks, pipeline, tags, segments, suppressions,
                                 freebies, access grants, notifications, traces
app/Demo/SeedsFunnels.php        Four paths, one of them deliberately crooked
app/Demo/SeedsEvents.php         Tour, course, consultation hour, including a cancelled date
app/Demo/SeedsEmailTemplates.php Four templates, one with an unknown placeholder
app/Demo/SeedsIdentity.php       Who did what: contact, anonymous, CP account, system
app/Demo/SeedsAutomations.php    Six recipes, ten of the eleven logic nodes, one red run
app/Demo/SeedsWebhooks.php       Six inbound endpoints (one verification method each), one dead receiver
app/Demo/SeedsProof.php          Bookings via the Cal.com path, consents via the real cookie
app/Demo/SeedsCampaign.php       Lists as YAML, one campaign, one real send run
app/Demo/SeedsAbos.php           57 subscriptions with history for the subscription metrics
app/Demo/SeedsInvoiceExports.php One tax month for the invoice export
app/Demo/SeedsOffers.php         Pay-what-you-want price, sign-up fee, short link, group seats
app/Demo/SeedsAffiliates.php     Affiliate programme: affiliates, rates, JV, commissions, payout
app/Demo/SeedsKundenkonto.php    Brand settings for customer account and checkout protection
app/Demo/SeedsSuiteKasse.php     Funnel suite-kasse: A/B, bump rules, embedding, tracking
app/Demo/SeedsSuiteAutomations.php Ten workflows on the new triggers, three runs
app/Demo/DemoSeiten.php          Create a page and hang it into the tree
app/Console/Commands/DemoSeed.php
app/Console/Commands/DemoPoll.php
```

**Everything goes through the public facades of the addons, never directly to the model.** This is
the most important rule here, and it was expensive to learn: the earlier seeder wrote with
`Model::withoutGlobalScopes()->updateOrCreate()`. That created values the addons do not know at all
(a subscriber status `confirmed` that does not exist, so every marketing dashboard showed zero),
wrong scoping (a hard bounce on one brand instead of globally, so a dead mailbox was mailable
elsewhere) and half aggregates (grants without an entitlement). Above all, not a single domain event
fired, which is why `leadhub_events`, `suppression_events` and `lead_magnet_downloads` were all at
zero. A seeder that writes the row itself only proves that the table has columns.

The catalogue is written into `config/statamic-payments.php`, not into a table: a product is
configuration, and a payment addon that ships prices would be wrong. Since `statamic-products` the
catalogue exists **twice** (configuration as the old home, table as the new one), and one row exists
in both on purpose. The configuration wins, and that is exactly what the screen shows.

## Language

`APP_LOCALE=en`. The demo is public and its audience buys Statamic addons internationally, so the
content, the templates and the Control Panel are in English. Invented names, street names,
`.beispiel` domains, slugs and keys stay as they are.

## What the brands look like

Every brand brings its own stylesheet in `public/marken/` and sets the `--csnt-*` tokens of the
consent banner in it. That is the point: the same mechanism, three looks. Chorwerkstatt petrol with
almost sharp corners, Halbmond signal red and rectangular, Lindhorst sage with pills and sentence
case. If a banner looks the same in all three brands, a token has been lost.

## Switching brands

At the top right of the Control Panel. The dashboard greets you with a guide that shows the three
clients with their real numbers and jumps straight there. Without it the first thing after signing in
would be an empty dashboard on an installation full of data.

**What stands out here, and is a decision, not a detail:** contacts, dates, subscribers, access
grants, notifications, traces and **product data** are separated by brand: an agency with three brands
gets three catalogues. **Payments, offers and subscriptions are not**: the whole commerce part is one
pool, anyone with payment rights sees all clients. Almost everything hangs on a brand: contacts,
subscribers, suppressions, access grants, notifications, traces, webhooks. That is why there is little
to see on the agency brand, and that is intended.
