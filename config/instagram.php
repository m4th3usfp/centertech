<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Instagram das lojas
    |--------------------------------------------------------------------------
    | O sistema pode ler posts, comentários, curtidas e métricas agregadas pela
    | Graph API (opcional) ou receber o @ e o comentário digitados à mão. Nos dois
    | casos só SUGERE a resposta; quem envia é sempre uma pessoa, pelo Instagram.
    */

    // Número de WhatsApp de cada loja, só dígitos com DDI (ex.: 5534999990001), para o link wa.me.
    'whatsapp_numbers' => [
        'CENTER' => env('STORE_WHATSAPP_CENTER'),
        'GENIUS' => env('STORE_WHATSAPP_GENIUS'),
    ],

    // Prefixo do código por loja (o resto vira as 2 primeiras letras do código da loja).
    'code_prefixes' => ['CENTER' => 'CT', 'GENIUS' => 'GN'],

    // Quanto tempo o código do link vale.
    'code_ttl_days' => (int) env('INSTAGRAM_CODE_TTL_DAYS', 14),

    // Nome que aparece nas mensagens.
    'store_names' => ['CENTER' => 'Center Tech', 'GENIUS' => 'Genius Tech'],

    /*
    |--------------------------------------------------------------------------
    | Instagram Graph API (opcional; lê posts, comentários, curtidas e métricas)
    |--------------------------------------------------------------------------
    | Cada conta precisa ser Business/Creator e estar ligada a uma Página do Facebook.
    | O token é segredo: fica só no .env/.env.production, nunca no Git nem no chat.
    | Sem as credenciais configuradas a aba Instagram continua funcionando no modo manual.
    | Nada aqui envia mensagem: quem aprova e envia é sempre uma pessoa.
    */
    'graph' => [
        'version' => env('INSTAGRAM_GRAPH_VERSION', 'v23.0'),
        'base_url' => rtrim((string) env('INSTAGRAM_GRAPH_BASE_URL', 'https://graph.facebook.com'), '/'),
        'timeout' => (int) env('INSTAGRAM_GRAPH_TIMEOUT', 20),
        'posts_limit' => (int) env('INSTAGRAM_SYNC_POSTS_LIMIT', 6),
        'max_pages' => (int) env('INSTAGRAM_SYNC_MAX_PAGES', 3),
        'insights_metrics' => env('INSTAGRAM_INSIGHTS_METRICS', 'reach,views,saved,shares,likes,comments'),
        'accounts' => [
            'CENTER' => [
                'ig_user_id' => env('INSTAGRAM_CENTER_IG_USER_ID'),
                'access_token' => env('INSTAGRAM_CENTER_ACCESS_TOKEN'),
            ],
            'GENIUS' => [
                'ig_user_id' => env('INSTAGRAM_GENIUS_IG_USER_ID'),
                'access_token' => env('INSTAGRAM_GENIUS_ACCESS_TOKEN'),
            ],
        ],
    ],
];
