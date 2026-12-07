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

    // Avisos do sininho: "sync" envia na hora; "database" ou "sqs" mandam para a fila (exige queue:work).
    'notificacoes' => [
        'fila' => env('NOTIFICACOES_FILA', 'sync'),
    ],

    // Log de auditoria: "arquivo" = só storage/logs/auditoria-*.log (vai ao CloudWatch, nada no banco);
    // "banco" = só a tabela `auditoria`; "ambos" = os dois.
    'auditoria' => [
        'destino' => env('AUDITORIA_DESTINO', 'arquivo'),
    ],

    /*
    | S.A.I.R. — previsão de gargalos operacionais por Andar e Setor.
    | Provedor padrão: OpenAI (token em SAIR_AI_API_KEY). Alternativa: Claude/Anthropic
    | (SAIR_AI_PROVIDER=anthropic e ANTHROPIC_API_KEY). Sem token (ou com SAIR_AI_ENABLED=false),
    | usa o motor de regras local, sem custo.
    */
    'sair' => [
        'enabled' => env('SAIR_AI_ENABLED', true),
        // anthropic (Claude Haiku, padrão) ou openai.
        'provider' => env('SAIR_AI_PROVIDER', 'anthropic'),
        'api_key' => env('SAIR_AI_PROVIDER', 'anthropic') === 'anthropic'
            ? (env('ANTHROPIC_API_KEY') ?: env('SAIR_AI_API_KEY'))
            : env('SAIR_AI_API_KEY'),
        'anthropic_url' => env('SAIR_AI_ANTHROPIC_URL', 'https://api.anthropic.com/v1/messages'),
        'api_url' => env('SAIR_AI_API_URL', 'https://api.openai.com/v1/chat/completions'),
        'model' => env('SAIR_AI_MODEL', env('SAIR_AI_PROVIDER', 'anthropic') === 'anthropic' ? 'claude-haiku-5-5' : 'gpt-4o-mini'),
        'max_tokens' => (int) env('SAIR_AI_MAX_TOKENS', 4096),
        // Mesma situação => mesma análise: a resposta fica em cache até os indicadores mudarem (segundos).
        'cache_ttl' => (int) env('SAIR_AI_CACHE_TTL', 1800),
        // No máximo uma chamada à API a cada N segundos, mesmo se os dados mudarem muito rápido.
        'intervalo_min' => (int) env('SAIR_AI_INTERVALO_MIN', 60),
    ],

];
