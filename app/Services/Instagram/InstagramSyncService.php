<?php

namespace App\Services\Instagram;

use App\Models\InstagramInterest;
use App\Models\InstagramPost;
use App\Models\Store;
use App\Models\StoreOffer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sincroniza o Instagram de uma loja para dentro do CRM. Só LÊ a Graph API e grava posts,
 * comentários e curtidas como interessados em fase "new". Nunca responde, nunca manda DM e
 * nunca envia mensagem: a sugestão é gerada depois e só sai com aprovação humana.
 */
class InstagramSyncService
{
    public function __construct(private readonly InstagramGraphClient $client) {}

    /**
     * @return array{configured: bool, posts: int, new_comments: int, new_likes: int}
     */
    public function syncStore(Store $store): array
    {
        $summary = ['configured' => false, 'posts' => 0, 'new_comments' => 0, 'new_likes' => 0];

        if (! $this->client->enabled($store)) {
            return $summary;
        }

        $summary['configured'] = true;

        $offers = StoreOffer::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->get()
            ->filter(fn (StoreOffer $offer) => $offer->isUsable())
            ->values();

        $posts = $this->client->posts($store, max(1, (int) config('instagram.graph.posts_limit', 6)));
        $seen = [];

        foreach ($posts as $row) {
            $mediaId = (string) ($row['id'] ?? '');

            if ($mediaId === '' || isset($seen[$mediaId])) {
                continue;
            }

            $seen[$mediaId] = true;

            $post = InstagramPost::query()->updateOrCreate(
                ['store_id' => $store->id, 'ig_media_id' => $mediaId],
                [
                    'caption' => isset($row['caption']) ? (string) $row['caption'] : null,
                    'media_type' => isset($row['media_type']) ? (string) $row['media_type'] : null,
                    'permalink' => isset($row['permalink']) ? (string) $row['permalink'] : null,
                    'posted_at' => $this->timestamp($row['timestamp'] ?? null),
                    'like_count' => max(0, (int) ($row['like_count'] ?? 0)),
                    'comments_count' => max(0, (int) ($row['comments_count'] ?? 0)),
                    'synced_at' => CarbonImmutable::now(),
                ],
            );

            $offer = $this->matchOffer((string) $post->caption, $offers);
            $summary['posts']++;

            foreach ($this->client->comments($store, $mediaId) as $comment) {
                if ($this->importComment($store, $post, $comment, $offer) !== null) {
                    $summary['new_comments']++;
                }
            }

            foreach ($this->client->likes($store, $mediaId) as $like) {
                if ($this->importLike($store, $post, $like, $offer) !== null) {
                    $summary['new_likes']++;
                }
            }

            $insights = $this->client->insights($store, $mediaId);

            if ($insights !== []) {
                $post->update(array_filter([
                    'reach' => $insights['reach'] ?? null,
                    'views' => $insights['views'] ?? $insights['impressions'] ?? null,
                    'saved' => $insights['saved'] ?? null,
                    'shares' => $insights['shares'] ?? null,
                    'insights_checked_at' => CarbonImmutable::now(),
                ], fn ($value) => $value !== null));
            }
        }

        return $summary;
    }

    /** @param  array<string, mixed>  $comment */
    private function importComment(Store $store, InstagramPost $post, array $comment, ?StoreOffer $offer): ?InstagramInterest
    {
        $username = $this->username($comment['username'] ?? data_get($comment, 'from.username'));
        $text = trim((string) ($comment['text'] ?? ''));

        if ($username === '' || $text === '') {
            return null;
        }

        $interest = InstagramInterest::query()->firstOrCreate(
            [
                'store_id' => $store->id,
                'kind' => 'comment',
                'username' => $username,
                'instagram_post_id' => $post->id,
            ],
            [
                'source' => 'graph',
                'store_offer_id' => $offer?->id,
                'ig_interaction_id' => isset($comment['id']) ? (string) $comment['id'] : null,
                'comment_text' => $text,
                'post_url' => $post->permalink,
                'occurred_at' => $this->timestamp($comment['timestamp'] ?? null),
                'status' => 'new',
            ],
        );

        return $interest->wasRecentlyCreated ? $interest : null;
    }

    /** @param  array<string, mixed>  $like */
    private function importLike(Store $store, InstagramPost $post, array $like, ?StoreOffer $offer): ?InstagramInterest
    {
        $username = $this->username($like['username'] ?? data_get($like, 'from.username'));

        if ($username === '') {
            return null;
        }

        // Quem comentou no mesmo post já está na fila como comentário: a curtida não duplica.
        $already = InstagramInterest::query()
            ->where('store_id', $store->id)
            ->where('username', $username)
            ->where('instagram_post_id', $post->id)
            ->exists();

        if ($already) {
            return null;
        }

        $interest = InstagramInterest::query()->firstOrCreate(
            [
                'store_id' => $store->id,
                'kind' => 'like',
                'username' => $username,
                'instagram_post_id' => $post->id,
            ],
            [
                'source' => 'graph',
                'store_offer_id' => $offer?->id,
                'ig_interaction_id' => $post->ig_media_id.':'.$username,
                'comment_text' => null,
                'post_url' => $post->permalink,
                'occurred_at' => $post->posted_at ?? CarbonImmutable::now(),
                'status' => 'new',
            ],
        );

        return $interest->wasRecentlyCreated ? $interest : null;
    }

    private function username(mixed $value): string
    {
        $name = ltrim(trim((string) $value), '@');

        return mb_strtolower($name);
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Associa automaticamente a oferta confirmada cujo produto aparece na legenda do post.
     * Se nenhuma ou mais de uma oferta casar, fica sem oferta (o vendedor escolhe no painel).
     *
     * @param  Collection<int, StoreOffer>  $offers
     */
    private function matchOffer(string $caption, Collection $offers): ?StoreOffer
    {
        $caption = Str::lower(Str::ascii($caption));

        if (trim($caption) === '') {
            return null;
        }

        $matches = $offers->filter(function (StoreOffer $offer) use ($caption) {
            $name = Str::lower(Str::ascii($offer->product_name));

            return $name !== '' && preg_match('/'.preg_quote($name, '/').'/u', $caption) === 1;
        })->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
