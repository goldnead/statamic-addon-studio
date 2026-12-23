<?php

/*
|--------------------------------------------------------------------------
| statamic-app-api, nur der Schluessel, den das Demo aendert
|--------------------------------------------------------------------------
|
| Die Paketdatei wird nur auf der obersten Ebene daruntergelegt
| (`mergeConfigFrom`), deshalb steht `auth` hier vollstaendig.
*/

return [

    'auth' => [
        // Das Demo ist oeffentlich und nimmt keine fremden Konten an
        // (Adrian, 17.11.2026). Ohne diese Datei stellt der naechste Rollout
        // die Route `session/register` wieder an.
        'registration' => false,

        'password_reset_url' => null,
    ],

];
