<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Handle prefix
    |--------------------------------------------------------------------------
    |
    | How an offer is referred to where a product handle is expected. With the
    | default, `offer:fruehling-upsell` buys the offer `fruehling-upsell`.
    |
    | The prefix exists so an offer and a product can never be mistaken for one
    | another: a product is what a thing costs, an offer is what it costs
    | *here*, and a checkout that confused them would charge the wrong price.
    |
    */

    'handle_prefix' => 'offer:',

    /*
    |--------------------------------------------------------------------------
    | Counting
    |--------------------------------------------------------------------------
    |
    | Whether `{{ offers:show }}` counts an impression. Off means the accepted
    | count still rises but the shown count stays at zero, so the ratio becomes
    | meaningless — that is the trade, and it is here because a heavily cached
    | page counts nothing useful anyway.
    |
    */

    'count_impressions' => true,

    /*
    |--------------------------------------------------------------------------
    | Zahl, was du willst
    |--------------------------------------------------------------------------
    |
    | Die Obergrenze fuer einen frei gewaehlten Betrag, wenn das Angebot keine
    | eigene nennt, in kleinster Einheit. Sie ist keine Preisempfehlung,
    | sondern die Plausibilitaetspruefung gegen einen vertippten Betrag mit
    | drei Nullen zu viel.
    |
    */

    'pay_what_you_want' => [
        'max_cent' => 500000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gutschein-Links
    |--------------------------------------------------------------------------
    |
    | Der URL-Parameter, der einen Code vorbelegt: `?coupon=CHOR20`. Die
    | Kasse (statamic-funnels) liest ihn ueber `Offers::couponParameter()`;
    | wer ihn hier umbenennt, benennt ihn fuer beide Seiten um. Gedruckte
    | Flyer mit dem alten Namen fuehren danach ohne Rabatt auf die Seite.
    |
    */

    'coupon_link' => [
        'parameter' => 'coupon',
    ],

    /*
    |--------------------------------------------------------------------------
    | Kurzlinks (Link-Weiche)
    |--------------------------------------------------------------------------
    |
    | `prefix` ist der Pfad vor dem Slug: `go` ergibt `/go/herbst`. Er darf
    | keinem Seitenpfad der Site gleichen.
    |
    | `base_url` ist die Adresse, die in Links und QR-Codes steht. Leer heisst
    | `app.url`. Gesetzt wird sie, wenn das Control Panel unter einer anderen
    | Adresse laeuft als die Site, die auf dem Flyer stehen soll.
    |
    */

    // Playground: die Kurzlinks und QR-Codes zeigen auf die oeffentliche Demo,
    // auch lokal. Ein QR-Code mit 127.0.0.1 darin waere auf dem Flyer tot.
    // Zum Durchklicken auf dem eigenen Rechner OFFERS_LINKS_BASE_URL setzen.
    'links' => [
        'prefix' => 'go',
        'base_url' => env('OFFERS_LINKS_BASE_URL', 'https://demo.adriangoldner.dev'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Plaetze fuer Gruppen
    |--------------------------------------------------------------------------
    |
    | `prefix` ist der Pfad der Seiten, auf denen die Kaeuferin Plaetze
    | verteilt und Eingeladene sie annehmen. `after_claim_url` ist, wohin der
    | Knopf nach dem Annehmen fuehrt (z. B. die Anmeldung zum Kurs); leer
    | heisst kein Knopf.
    |
    */

    'seats' => [
        'prefix' => '!/statamic-offers/plaetze',
        'after_claim_url' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Seller
    |--------------------------------------------------------------------------
    |
    | Who the buyer withdraws *from*. Written into the withdrawal text below
    | wherever `{seller_name}` and `{seller_contact}` appear. Left null, the
    | application name and the mail sender address stand in — which is right
    | for a one-person site and wrong the moment a legal entity sells here, so
    | fill it in.
    |
    */

    // Playground: offensichtlich ein Beispiel. Ohne Eintrag stand in der
    // Widerrufsbelehrung der Kasse „Statamic, hello@example.com" (app.name und
    // mail.from der Demo), was nach einem vergessenen Wert aussieht.
    'seller' => [
        'name' => 'Nordlicht Studio (Demo)',
        'contact' => 'Beispielweg 1, 00000 Beispielstadt, widerruf@nordlicht.beispiel',
    ],

    /*
    |--------------------------------------------------------------------------
    | Withdrawal (Widerruf)
    |--------------------------------------------------------------------------
    |
    | The site-wide default an offer inherits unless it sets its own. Every key
    | may be overridden per offer in the Control Panel; an empty field there
    | means "this".
    |
    | **Entwurf, anwaltlich prüfen.** The wording below follows § 355, § 356
    | Abs. 5 and § 356a BGB and the Muster-Widerrufsbelehrung as of 2026, but
    | no text shipped in a config file is legal advice. Have it checked before
    | the first sale.
    |
    | Placeholders: `{days}`, `{seller_name}`, `{seller_contact}`.
    |
    | `waiver_text` is the sentence a buyer of digital content agrees to before
    | the content is delivered (§ 356 Abs. 5 BGB). The exact wording a buyer
    | agreed to is frozen on the payment, together with the version hash
    | `Offer::withdrawalTerms()` computes — so that changing this text later
    | never rewrites what an earlier buyer consented to.
    |
    */

    'withdrawal' => [
        'days' => 14,

        'text' => "Right of withdrawal\n\n"
            .'You have the right to withdraw from this contract within {days} days without giving any reason. '
            ."The withdrawal period is {days} days from the day the contract is concluded.\n\n"
            .'To exercise your right of withdrawal, you must inform us ({seller_name}, {seller_contact}) of your decision '
            .'to withdraw from this contract by means of a clear statement (for example by email or letter). '
            .'You may use the model withdrawal form for this, but you do not have to. '
            ."You can also withdraw using the \"Vertrag widerrufen\" (withdraw from contract) button on our website.\n\n"
            ."To meet the withdrawal deadline, it is enough to send your notice before the period has expired.\n\n"
            ."Effects of withdrawal\n\n"
            .'If you withdraw from this contract, we will reimburse all payments we have received from you '
            .'without undue delay and at the latest within fourteen days from the day we received your notice of withdrawal. '
            .'We use the same means of payment you used for the original transaction, '
            .'unless expressly agreed otherwise with you.',

        // § 356 Abs. 5 BGB. Entwurf, anwaltlich prüfen.
        'waiver_text' => 'I expressly request that performance begins before the withdrawal period expires, '
            .'and I know that I lose my right of withdrawal once performance begins.',

        // Whether the checkout may not proceed until the waiver is ticked. Off
        // only makes sense for a product that is not delivered before the
        // period ends.
        'checkbox_required' => true,

        // A separate note for business buyers, who have no statutory right of
        // withdrawal. Null means none is shown.
        'b2b_text' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkout fields — the library
    |--------------------------------------------------------------------------
    |
    | Every field a checkout *could* ask for, defined once. An offer then picks
    | from this list (`checkout_fields` on the offer); a funnel step that finds
    | no pick on the offer falls back to its own configuration.
    |
    | Add your own entries freely. Shape per entry:
    |
    |   'key' => [
    |       'label'    => 'Shown to the buyer', // a translation key works too
    |       'type'     => 'text',              // text | select | checkbox
    |       'required' => false,
    |       'options'  => ['a' => 'A'],         // select only
    |       'rules'    => ['size:2'],           // extra Laravel rules
    |   ],
    |
    | `country` is a two-letter ISO code as free text rather than a select,
    | because that is what the funnel's checkout already validates (`size:2`)
    | and what the invoice needs.
    |
    | Postal address is mandatory on an invoice over 250 € (§ 14 UStG), which
    | is why the first five are in the library by default.
    |
    */

    'checkout_fields' => [
        'name' => ['label' => 'statamic-offers::messages.checkout_field_name', 'type' => 'text', 'required' => true],
        'street' => ['label' => 'statamic-offers::messages.checkout_field_street', 'type' => 'text', 'required' => true],
        'postal_code' => ['label' => 'statamic-offers::messages.checkout_field_postal_code', 'type' => 'text', 'required' => true, 'rules' => ['max:16']],
        'city' => ['label' => 'statamic-offers::messages.checkout_field_city', 'type' => 'text', 'required' => true],
        'country' => ['label' => 'statamic-offers::messages.checkout_field_country', 'type' => 'text', 'required' => true, 'rules' => ['size:2']],
        'phone' => ['label' => 'statamic-offers::messages.checkout_field_phone', 'type' => 'text', 'required' => false],
        'company' => ['label' => 'statamic-offers::messages.checkout_field_company', 'type' => 'text', 'required' => false],
        'vat_id' => ['label' => 'statamic-offers::messages.checkout_field_vat_id', 'type' => 'text', 'required' => false, 'rules' => ['max:20']],
    ],
];
