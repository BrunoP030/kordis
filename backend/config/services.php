<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | S.A.I.R. — previsão de gargalos operacionais por Andar e Setor.
    | Com SAIR_AI_API_KEY preenchida, consulta o LLM (formato OpenAI chat/completions);
    | sem a chave (ou com SAIR_AI_ENABLED=false), usa o motor de regras local.
    */
    'sair' => [
        'enabled' => env('SAIR_AI_ENABLED', true),
        'provider' => env('SAIR_AI_PROVIDER', 'openai'),
        'api_url' => env('SAIR_AI_API_URL', 'https://api.openai.com/v1/chat/completions'),
        'api_key' => env('SAIR_AI_API_KEY'),
        'model' => env('SAIR_AI_MODEL', 'gpt-4o-mini'),
        // Evita gastar tokens a cada abertura de tela: a análise da IA fica em cache (segundos).
        'cache_ttl' => (int) env('SAIR_AI_CACHE_TTL', 120),
    ],

];
