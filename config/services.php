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

    'messenger' => [
        'verify_token' => env('MESSENGER_VERIFY_TOKEN'),
        'page_access_token' => env('MESSENGER_PAGE_ACCESS_TOKEN'),
        'app_secret' => env('MESSENGER_APP_SECRET'),
        'graph_api_url' => env('MESSENGER_GRAPH_API_URL', 'https://graph.facebook.com'),
        'graph_api_version' => env('MESSENGER_GRAPH_API_VERSION', env('MESSENGER_GRAPH_VERSION', 'v21.0')),
        'timeout' => (int) env('MESSENGER_HTTP_TIMEOUT', 10),
        'async_queue' => (bool) env('MESSENGER_ASYNC_QUEUE', false),
        'max_reply_length' => (int) env('MESSENGER_MAX_REPLY_LENGTH', 1800),
    ],

    'muse' => [
        'endpoint' => env('MUSE_API_URL'),
        'api_key' => env('MUSE_API_KEY'),
        'model' => env('MUSE_MODEL', 'muse-default'),
        'timeout' => (int) env('MUSE_HTTP_TIMEOUT', 15),
        'assistant_name' => env('MUSE_ASSISTANT_NAME', 'MUSE'),
        'business_name' => env('MUSE_BUSINESS_NAME', env('APP_NAME', 'MUSE')),
        'support_hours' => env('MUSE_SUPPORT_HOURS', 'lunes a viernes de 9:00 a 18:00'),
        'provider' => [
            'url' => env('MUSE_PROVIDER_URL'),
            'api_key' => env('MUSE_PROVIDER_API_KEY'),
            'model' => env('MUSE_PROVIDER_MODEL', env('MUSE_MODEL', 'muse-default')),
            'timeout' => (int) env('MUSE_PROVIDER_TIMEOUT', 12),
        ],
        'fallback_reply' => env(
            'MUSE_FALLBACK_REPLY',
            'En este momento no pude procesar tu solicitud automáticamente. Un agente humano dará seguimiento a tu mensaje en breve.'
        ),
        'escalation_reply' => env(
            'MUSE_ESCALATION_REPLY',
            'He canalizado tu consulta con un especialista humano para brindarte información verificada y seguimiento puntual.'
        ),
        'system_prompt' => env(
            'MUSE_SYSTEM_PROMPT',
            'Eres MUSE, asistente financiero y de atención al cliente. Responde de forma clara, breve y verificable. Nunca inventes saldos, estados de cuenta, folios, fechas de pago ni confirmaciones que no estén explícitamente respaldadas. Si el usuario solicita un humano, reporta un problema sensible o pregunta por datos privados no verificados, indica escalamiento a un agente humano.'
        ),
    ],

    'reports_api' => [
        'url' => env('REPORTS_API_URL'),
        'token' => env('REPORTS_API_TOKEN', env('API_TOKEN')),
        'timeout' => (int) env('REPORTS_API_TIMEOUT', 10),
    ],

];
