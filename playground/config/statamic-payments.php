<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mollie
    |--------------------------------------------------------------------------
    |
    | The live or test key from your Mollie dashboard. A test key starts with
    | `test_` and moves no money, which is what you want until the whole path
    | has run once end to end.
    |
    */

    'key' => env('MOLLIE_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Products
    |--------------------------------------------------------------------------
    |
    | What may be bought, and for how much. **The amount is read from here and
    | never from the request** — a checkout that accepted a posted price would
    | let anyone buy anything for a cent, which is the oldest mistake in online
    | payments and still the most common.
    |
    | `amount_cent` is an integer in minor units. Not a float: a float here is
    | how a cent goes missing every thousand orders.
    |
    | Empty as shipped. An addon that carried prices would be wrong about every
    | site that installed it.
    |
    |     'noten-paket' => [
    |         'name' => 'Notenpaket „Frühling"',
    |         'amount_cent' => 1900,
    |     ],
    |
    */

    // Lokal aus: Mollie prueft, ob die Adresse von aussen erreichbar ist, und
    // lehnt localhost ab. Der Zustand wird stattdessen geholt, siehe demo:poll.
    'webhook_url' => false,

    'products' => [
        'cw-begleit-cd' => ['name' => 'Sing-along practice CD', 'amount_cent' => 900, 'grants' => 'begleit-cd', 'digital' => true],
        'cw-noten' => ['name' => 'Sheet music pack (PDF)', 'amount_cent' => 1500, 'grants' => 'noten', 'digital' => true],
        'cw-stimmcheck' => ['name' => 'Voice check (free)', 'amount_cent' => 0, 'grants' => 'stimmcheck', 'digital' => true],
        'cw-mitgliedschaft' => ['name' => 'Chorwerkstatt membership', 'amount_cent' => 1900, 'interval' => '1 month', 'digital' => false, 'grants' => 'mitgliedschaft', 'pausable' => true, 'switch_to' => ['cw-mitgliedschaft-plus', 'cw-jahrespass']],
        'cw-mitgliedschaft-plus' => ['name' => 'Membership Plus', 'amount_cent' => 2400, 'interval' => '1 month', 'digital' => false, 'grants' => 'mitgliedschaft', 'pausable' => true, 'switch_to' => ['cw-mitgliedschaft']],
        'cw-jahrespass' => ['name' => 'Chorwerkstatt annual pass', 'amount_cent' => 18000, 'interval' => '1 year', 'digital' => false, 'grants' => 'mitgliedschaft', 'replaces' => ['cw-mitgliedschaft', 'cw-mitgliedschaft-plus']],
        'cw-ausbildung' => ['name' => 'Choir director training, three instalments', 'amount_cent' => 39900, 'interval' => '1 month', 'times' => 3, 'digital' => false, 'portal_cancel' => false],
        'cw-workshop' => ['name' => 'On-site workshop day', 'amount_cent' => 45000, 'digital' => true, 'grants' => 'workshop'],
        'hm-vinyl' => ['name' => 'Halbmond, the album on vinyl', 'amount_cent' => 2900, 'digital' => false],
        'hm-ticket' => ['name' => 'Concert ticket', 'amount_cent' => 2200, 'digital' => false],
        'hm-shirt' => ['name' => 'Shirt „Ännchen & Söhne"', 'amount_cent' => 3200, 'digital' => false],
        'lh-fuenferkarte' => ['name' => 'Five-session pass', 'amount_cent' => 45000, 'digital' => true],
        'lh-begleitung' => ['name' => 'Ongoing support, monthly', 'amount_cent' => 14900, 'interval' => '1 month', 'trial_days' => 14, 'trial_amount_cent' => 100, 'digital' => false],
        'lh-quartal' => ['name' => 'Quarterly support', 'amount_cent' => 39900, 'interval' => '3 months', 'digital' => false],
        'studio-website' => ['name' => 'Website package for choirs', 'amount_cent' => 149000, 'digital' => false],
        'studio-betreuung' => ['name' => 'Site care, monthly', 'amount_cent' => 19900, 'interval' => '1 month', 'digital' => false],
        'kaputt-negativ' => ['name' => 'Negative', 'amount_cent' => -500, 'digital' => true],
        'kaputt-string' => ['name' => 'Typed as text', 'amount_cent' => '19,00', 'digital' => true],
        'kaputt-ohne-preis' => ['name' => 'No price', 'digital' => true],
        'punkt.im.handle' => ['name' => 'Dot in the handle', 'amount_cent' => 1234, 'digital' => true],
    ],

    'entitlements' => [
        'enabled' => env('STATAMIC_PAYMENTS_ENTITLEMENTS', false),
    ],
];
