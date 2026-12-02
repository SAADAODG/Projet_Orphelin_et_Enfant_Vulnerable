<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reverse proxy de confiance (rapport ANSSI du 17/11/2026, Vul-002 et Vul-003)
    |--------------------------------------------------------------------------
    |
    | IP (ou plages) du reverse proxy ANPTIC, séparées par des virgules, ou « * ».
    | Lu par le middleware TrustProxies de Laravel à chaque requête. Seuls
    | X-Forwarded-For, -Port et -Proto sont crus (bootstrap/app.php), jamais
    | X-Forwarded-Host. Vide : aucun proxy de confiance.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
