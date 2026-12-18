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

    /*
    |--------------------------------------------------------------------------
    | Assistente do painel
    |--------------------------------------------------------------------------
    | Responde perguntas sobre leads, conversas e ofertas (só leitura) e pode PROPOR
    | um rascunho de mensagem, que fica esperando a aprovação de uma pessoa.
    | Quem responde é escolhido em AI_AGENT_PROVIDER:
    |   claude -> precisa de AI_DRIVER=claude e ANTHROPIC_API_KEY;
    |   muse   -> precisa de MUSE_API_KEY (não depende de AI_DRIVER, que é só dos rascunhos).
    | Roda na fila "agent".
    */

    'agent' => [
        'provider' => env('AI_AGENT_PROVIDER', 'claude'),
        'queue' => env('AI_AGENT_QUEUE', 'agent'),
        'model' => env('AI_AGENT_MODEL'), // vazio = o modelo padrão do provedor
        'max_turns' => (int) env('AI_AGENT_MAX_TURNS', 6),
        'max_tokens' => (int) env('AI_AGENT_MAX_TOKENS', 1500),
        'runs_per_hour' => (int) env('AI_AGENT_RUNS_PER_HOUR', 20),
        // Quantos turnos anteriores da mesma conversa entram no contexto do drawer.
        'history_messages' => (int) env('AI_AGENT_HISTORY_MESSAGES', 8),
    ],

    // Muse, pela Meta Model API (formato Messages, autenticação Bearer).
    // Modelos "-contributor" são recusados: neles a Meta treina com o que é enviado (dados de clientes).
    'muse' => [
        'api_key' => env('MUSE_API_KEY'),
        'base_url' => env('MUSE_BASE_URL', 'https://api.meta.ai'),
        'model' => env('AI_MUSE_MODEL', 'muse-spark-1.3'),
        'timeout' => (int) env('AI_MUSE_TIMEOUT', 40),
    ],
];
