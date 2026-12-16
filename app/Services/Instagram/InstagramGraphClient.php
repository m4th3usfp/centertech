<?php

namespace App\Services\Instagram;

use App\Models\Store;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente somente-leitura da Instagram Graph API (Meta). Lê posts, comentários, curtidas e
 * métricas agregadas das contas Business/Creator das lojas. Nunca envia mensagem, DM nem
 * responde comentário — isso é feito por uma pessoa pelo próprio Instagram.
 */
class InstagramGraphClient
{
    /** @return array{ig_user_id: string, access_token: string}|null */
    public function credentials(Store $store): ?array
    {
        $code = strtoupper((string) $store->code);
        $account = config("instagram.graph.accounts.{$code}");
        $igUserId = is_array($account) ? trim((string) ($account['ig_user_id'] ?? '')) : '';
        $token = is_array($account) ? trim((string) ($account['access_token'] ?? '')) : '';

        if ($igUserId === '' || $token === '') {
            return null;
        }

        return ['ig_user_id' => $igUserId, 'access_token' => $token];
    }

    public function enabled(Store $store): bool
    {
        return $this->credentials($store) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function posts(Store $store, int $limit): array
    {
        $creds = $this->credentials($store);

        if ($creds === null) {
            return [];
        }

        return $this->fetchPages(
            $store,
            "/{$creds['ig_user_id']}/media",
            [
                'fields' => 'id,caption,media_type,permalink,timestamp,like_count,comments_count',
                'limit' => max(1, min(50, $limit)),
            ],
            max(1, config('instagram.graph.max_pages', 1)),
        );
    }

    /** @return list<array<string, mixed>> */
    public function comments(Store $store, string $mediaId): array
    {
        return $this->fetchPages(
            $store,
            "/{$mediaId}/comments",
            ['fields' => 'id,text,username,timestamp,like_count', 'limit' => 100],
            max(1, (int) config('instagram.graph.max_pages', 3)),
        );
    }

    /** @return list<array<string, mixed>> */
    public function likes(Store $store, string $mediaId): array
    {
        return $this->fetchPages(
            $store,
            "/{$mediaId}/likes",
            ['fields' => 'username', 'limit' => 100],
            max(1, (int) config('instagram.graph.max_pages', 3)),
        );
    }

    /**
     * Métricas agregadas do post (alcance, visualizações, salvos, compartilhamentos...).
     * A API não devolve quem visualizou — apenas números somados.
     *
     * @return array<string, int>
     */
    public function insights(Store $store, string $mediaId): array
    {
        $creds = $this->credentials($store);

        if ($creds === null) {
            return [];
        }

        $metrics = array_values(array_filter(array_map('trim', explode(',', (string) config('instagram.graph.insights_metrics', 'reach,views,saved,shares,likes,comments')))));

        if ($metrics === []) {
            return [];
        }

        $first = $this->request($store, $creds, "/{$mediaId}/insights", ['metric' => implode(',', $metrics)]);

        if ($first !== null) {
            return $this->normalizeInsights($first);
        }

        // Alguns tipos de mídia não aceitam todos os metrics juntos; tenta um por um.
        $values = [];

        foreach ($metrics as $metric) {
            $response = $this->request($store, $creds, "/{$mediaId}/insights", ['metric' => $metric]);

            if ($response !== null) {
                $values += $this->normalizeInsights($response);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function fetchPages(Store $store, string $path, array $query, int $maxPages): array
    {
        $creds = $this->credentials($store);

        if ($creds === null) {
            return [];
        }

        $items = [];
        $response = $this->request($store, $creds, $path, $query);
        $pages = 0;

        while ($response !== null && $pages < $maxPages) {
            $pages++;

            foreach (($response['data'] ?? []) as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }

            $next = data_get($response, 'paging.next');

            if (! is_string($next) || $next === '') {
                break;
            }

            // A URL de "próxima página" já vem completa (com access_token); só aceita o mesmo host
            // para nunca mandar o token para outro lugar.
            if (! $this->sameHost($next, (string) config('instagram.graph.base_url'))) {
                break;
            }

            $response = $this->requestUrl($store, $next);
        }

        return $items;
    }

    /** @return array<string, mixed>|null */
    private function request(Store $store, array $creds, string $path, array $query): ?array
    {
        $url = rtrim((string) config('instagram.graph.base_url'), '/').'/'.config('instagram.graph.version').$path;
        $query['access_token'] = $creds['access_token'];

        return $this->requestUrl($store, $url, $query);
    }

    /** @return array<string, mixed>|null */
    private function requestUrl(Store $store, string $url, array $query = []): ?array
    {
        try {
            $response = Http::timeout((int) config('instagram.graph.timeout', 20))->get($url, $query);
        } catch (\Throwable $e) {
            Log::warning("instagram.graph: erro de conexão ({$store->code}): {$e->getMessage()}");

            return null;
        }

        if (! $response->successful()) {
            Log::warning('instagram.graph: HTTP '.$response->status()." ({$store->code})", [
                'body' => mb_substr($response->body(), 0, 300),
            ]);

            return null;
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    private function sameHost(string $url, string $baseUrl): bool
    {
        return strcasecmp((string) parse_url($url, PHP_URL_HOST), (string) parse_url($baseUrl, PHP_URL_HOST)) === 0;
    }

    /** @param  array<string, mixed>  $response */
    private function normalizeInsights(array $response): array
    {
        $values = [];

        foreach (($response['data'] ?? []) as $metric) {
            if (! is_array($metric)) {
                continue;
            }

            $name = (string) ($metric['name'] ?? '');
            $value = data_get($metric, 'values.0.value');

            if ($name !== '' && is_numeric($value)) {
                $values[$name] = max(0, (int) round((float) $value));
            }
        }

        return $values;
    }
}
