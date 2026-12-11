<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tokens de sellado
    |--------------------------------------------------------------------------
    | La tarjeta web rota su QR cada `token_window` segundos. Se acepta la
    | ventana actual y la anterior para tolerar desfases de reloj.
    */
    'token_window' => 30,

    // Cookie que recuerda la tarjeta del cliente en su navegador (días).
    'card_cookie_days' => 365 * 5,

    // Sin cron (hosting compartido): cada ~10 min, una petición web lanza los recordatorios de citas tras responder.
    'lazy_scheduler' => env('BARBERPASS_LAZY_SCHEDULER', true),

    /*
    |--------------------------------------------------------------------------
    | Apple Wallet (.pkpass)
    |--------------------------------------------------------------------------
    | Ver docs/CERTIFICADOS.md. Si falta cualquiera de estos valores, los
    | endpoints de Apple responden 503 y no se envían notificaciones.
    */
    'apple' => [
        'pass_type_id' => env('APPLE_PASS_TYPE_ID'),
        'team_id' => env('APPLE_TEAM_ID'),
        'certificate' => env('APPLE_PASS_CERT_PATH'),       // PEM con el certificado del pase
        'private_key' => env('APPLE_PASS_KEY_PATH'),        // PEM con la clave privada
        'key_password' => env('APPLE_PASS_KEY_PASSWORD'),
        'wwdr' => env('APPLE_WWDR_CERT_PATH'),              // Apple WWDR G4 en PEM
        'apns_host' => env('APPLE_APNS_HOST', 'https://api.push.apple.com'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Wallet
    |--------------------------------------------------------------------------
    */
    'google' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT_PATH'), // JSON de la cuenta de servicio
        'class_prefix' => env('GOOGLE_WALLET_CLASS_PREFIX', 'barberpass_'),
        'api' => 'https://walletobjects.googleapis.com/walletobjects/v1',
    ],
];
