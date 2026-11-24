<?php

namespace App\Services\Ai;

use App\Models\Lead;
use App\Models\LeadFollowup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Escreve o rascunho chamando a Messages API do Claude por HTTP (sem pacote novo).
 * Qualquer falha devolve null — o followup simplesmente continua "candidate".
 */
class ClaudeDrafter implements FollowupDrafter
{
    public function __construct(private readonly FollowupPrompt $prompt) {}

    public function draft(Lead $lead, LeadFollowup $followup, Collection $messages): ?DraftResult
    {
        $config = config('ai.claude');

        if (empty($config['api_key'])) {
            Log::warning('ai.draft: ANTHROPIC_API_KEY não configurada.');

            return null;
        }

        try {
            $payload = [
                'model' => $config['model'],
                'max_tokens' => $config['max_tokens'],
                'system' => $this->prompt->system(),
                'messages' => [
                    ['role' => 'user', 'content' => $this->prompt->user($lead, $followup, $messages)],
                ],
            ];

            // Opcional: nem todo modelo aceita "effort"; mandar um parâmetro recusado faria toda chamada falhar.
            if (filled($config['effort'] ?? null)) {
                $payload['output_config'] = ['effort' => $config['effort']];
            }

            $response = Http::withHeaders([
                'x-api-key' => $config['api_key'],
                'anthropic-version' => '2023-06-01',
            ])
                ->timeout($config['timeout'])
                ->post(rtrim($config['base_url'], '/').'/v1/messages', $payload);
        } catch (ConnectionException $e) {
            Log::warning('ai.draft: falha de conexão', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('ai.draft: resposta HTTP '.$response->status(), ['body' => mb_substr($response->body(), 0, 300)]);

            return null;
        }

        // Recusa de segurança: nada a aproveitar.
        if ($response->json('stop_reason') === 'refusal') {
            return null;
        }

        $text = collect($response->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');

        return $this->parse($text);
    }

    private function parse(string $text): ?DraftResult
    {
        // Aceita o JSON puro ou dentro de um bloco de código.
        if (! preg_match('/\{.*\}/s', $text, $match)) {
            return null;
        }

        $data = json_decode($match[0], true);

        if (! is_array($data)) {
            return null;
        }

        $message = trim((string) ($data['message'] ?? ''));

        if ($message === '') {
            return null;
        }

        $confidence = isset($data['confidence']) && is_numeric($data['confidence'])
            ? max(0.0, min(1.0, (float) $data['confidence']))
            : null;

        return new DraftResult($message, $confidence, isset($data['reason']) ? (string) $data['reason'] : null);
    }
}
