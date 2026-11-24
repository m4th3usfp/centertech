<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rascunho de followup por IA
    |--------------------------------------------------------------------------
    | A IA SÓ escreve o rascunho (suggested_message). Nunca envia nada: quem
    | aprova e manda, pelo WhatsApp Web, é sempre uma pessoa.
    |
    | driver: "off" (padrão, comportamento antigo), "claude". Um driver "hermes"
    | pode ser acrescentado depois atrás de App\Services\Ai\FollowupDrafter.
    */

    'driver' => env('AI_DRIVER', 'off'),

    // Quantas mensagens recentes da conversa vão para a IA (sem telefone).
    'max_messages' => (int) env('AI_MAX_MESSAGES', 15),

    // Teto de rascunhos por rodada, para controlar custo e carga.
    'max_drafts_per_run' => (int) env('AI_MAX_DRAFTS_PER_RUN', 20),

    // Depois de uma tentativa sem resultado, só tenta o mesmo followup de novo após este tempo.
    'retry_after_minutes' => (int) env('AI_RETRY_AFTER_MINUTES', 360),

    'claude' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'model' => env('AI_CLAUDE_MODEL', 'claude-haiku-5-5'),
        // Vazio = não envia. Só preencha (low|medium|high) se o modelo escolhido aceitar esse parâmetro.
        'effort' => env('AI_CLAUDE_EFFORT'),
        'timeout' => (int) env('AI_CLAUDE_TIMEOUT', 40),
        'max_tokens' => (int) env('AI_CLAUDE_MAX_TOKENS', 1024),
    ],
];
