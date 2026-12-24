<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * The accounts themselves are saved in the admin panel, on the "phone wallet" page. The panel also
     * decides whether customers are offered the button.
     */
    'apple_wallet' => [
        'offered' => true,

        /*
         * Apple's own certificate that signs certificates for cards (WWDR G4, valid until December 2030).
         * A copy travels inside every card, so that phones can follow the signature back to Apple.
         */
        'authority_path' => env('APPLE_WALLET_AUTHORITY_PATH', base_path('vendor/pkpass/pkpass/src/Certificate/AppleWWDRCA.pem')),
    ],

    'google_wallet' => [
        'offered' => true,
    ],

];
