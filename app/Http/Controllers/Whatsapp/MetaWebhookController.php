<?php

namespace App\Http\Controllers\Whatsapp;

use App\Http\Controllers\Controller;
use App\Jobs\Whatsapp\ProcessMetaWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook da Meta WhatsApp Cloud API. Ver
 * https://developers.facebook.com/docs/whatsapp/cloud-api/webhooks.
 */
class MetaWebhookController extends Controller
{
    /** Checagem feita pela Meta ao salvar a URL do webhook no painel do app. */
    public function verify(Request $request): Response
    {
        $token = config('whatsapp.meta.verify_token');
        $matches = is_string($token) && $token !== ''
            && $request->query('hub_verify_token') === $token
            && $request->query('hub_mode') === 'subscribe';

        if (! $matches) {
            return response('', 403);
        }

        return response((string) $request->query('hub_challenge'), 200);
    }

    public function receive(Request $request): Response
    {
        if (! $this->signatureIsValid($request)) {
            return response('', 401);
        }

        $payload = $request->json()->all();

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? null;

                if (is_array($value)) {
                    // Só enfileira e responde 200 — quem grava de verdade é o job, fora do
                    // ciclo da requisição (a Meta reentrega se a resposta demorar).
                    ProcessMetaWebhook::dispatch($value);
                }
            }
        }

        // A Meta reenvia (com backoff) qualquer resposta fora da faixa 2xx, então erros de
        // conta desconhecida ou de mensagem em formato inesperado só são ignorados, não falham.
        return response('', 200);
    }

    private function signatureIsValid(Request $request): bool
    {
        $secret = config('whatsapp.meta.app_secret');

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $header = (string) $request->header('X-Hub-Signature-256');

        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, substr($header, strlen('sha256=')));
    }
}
