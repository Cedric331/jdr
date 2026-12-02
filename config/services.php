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
    |---------------------------------------------------------------------
    | Fournisseurs d'IA
    |---------------------------------------------------------------------
    |
    | Les cles vivent UNIQUEMENT dans le .env. Elles ne sont jamais ecrites
    | en base, jamais saisies dans Filament, jamais envoyees au navigateur.
    | Tant qu'elles sont vides, les implementations inertes prennent le
    | relais et l'application reste utilisable.
    |
    */

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),

        // Cle d'ADMINISTRATION, distincte de la precedente. Elle ne sert
        // qu'a lire la depense reelle de l'organisation, pour la confronter
        // a notre estimation. Facultative : sans elle, le tableau de bord
        // se contente de `ai_prices`.
        'admin_key' => env('ANTHROPIC_ADMIN_KEY'),
    ],

    // Une seule cle pour la VOIX du MJ et les ILLUSTRATIONS, jamais pour la
    // narration : c'est Claude qui arbitre la partie. Vide, la synthese
    // retombe sur le conteneur local et le module images reste inerte.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],

];
