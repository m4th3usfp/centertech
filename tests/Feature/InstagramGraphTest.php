<?php

namespace Tests\Feature;

use App\Jobs\Instagram\SyncInstagramStore;
use App\Models\InstagramInterest;
use App\Models\InstagramPost;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Models\User;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InstagramGraphTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private StoreOffer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $this->owner = User::create([
            'name' => 'Dono', 'email' => 'dono@t.com', 'password' => 'senha-boa-123',
            'role' => 'owner', 'owner_slot' => 1, 'can_decide' => true,
        ]);
        $this->offer = StoreOffer::create([
            'store_id' => $this->store->id, 'product_name' => 'iPhone 16 Pro Max', 'storage' => '256 GB',
            'price_cents' => 529900, 'compare_at_cents' => 549900, 'status' => 'active',
            'confirmed_by' => $this->owner->id, 'confirmed_at' => now(),
        ]);

        config([
            'ai.driver' => 'off',
            'instagram.whatsapp_numbers.GENIUS' => '5534999990002',
            'instagram.graph.base_url' => 'https://graph.test',
            'instagram.graph.version' => 'v23.0',
            'instagram.graph.accounts.GENIUS' => ['ig_user_id' => 'ig-user', 'access_token' => 'token-secreto'],
            'instagram.graph.accounts.CENTER' => ['ig_user_id' => null, 'access_token' => null],
        ]);
    }

    private function fakeGraph(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            return match (true) {
                str_contains($url, '/v23.0/ig-user/media') => Http::response(['data' => [[
                    'id' => 'media-1',
                    'caption' => 'iPhone 16 Pro Max 256 GB chegou!',
                    'media_type' => 'IMAGE',
                    'permalink' => 'https://instagram.com/p/abc123',
                    'timestamp' => '2026-12-15T12:00:00+0000',
                    'like_count' => 50,
                    'comments_count' => 3,
                ]]]),
                str_contains($url, '/v23.0/media-1/comments') => Http::response(['data' => [[
                    'id' => 'comment-1',
                    'username' => 'maria.souza',
                    'text' => 'quanto tá?',
                    'timestamp' => '2026-12-15T13:00:00+0000',
                ]]]),
                str_contains($url, '/v23.0/media-1/likes') => Http::response(['data' => [
                    ['username' => 'joao.like'],
                ]]),
                str_contains($url, '/v23.0/media-1/insights') => Http::response(['data' => [
                    ['name' => 'reach', 'values' => [['value' => 1200]]],
                    ['name' => 'views', 'values' => [['value' => 1800]]],
                    ['name' => 'saved', 'values' => [['value' => 45]]],
                    ['name' => 'shares', 'values' => [['value' => 12]]],
                ]]),
                default => Http::response(['error' => 'unexpected '.$url], 500),
            };
        });
    }

    public function test_sync_reads_post_comments_likes_and_aggregated_insights_without_sending(): void
    {
        $this->fakeGraph();

        $summary = app(InstagramSyncService::class)->syncStore($this->store);

        $this->assertSame(['configured' => true, 'posts' => 1, 'new_comments' => 1, 'new_likes' => 1], $summary);

        $post = InstagramPost::sole();
        $this->assertSame('media-1', $post->ig_media_id);
        $this->assertEquals(50, $post->like_count);
        $this->assertEquals(1200, $post->reach);
        $this->assertEquals(1800, $post->views);
        $this->assertNotNull($post->insights_checked_at);

        $comment = InstagramInterest::where('kind', 'comment')->sole();
        $this->assertSame('maria.souza', $comment->username);
        $this->assertSame('graph', $comment->source);
        $this->assertSame($this->offer->id, $comment->store_offer_id);
        $this->assertSame($post->id, $comment->instagram_post_id);
        $this->assertSame('new', $comment->status);
        $this->assertNotNull($comment->occurred_at);

        $like = InstagramInterest::where('kind', 'like')->sole();
        $this->assertSame('joao.like', $like->username);
        $this->assertSame($this->offer->id, $like->store_offer_id);
        $this->assertSame($post->id, $like->instagram_post_id);

        // Rodar de novo não duplica nem cria outro interessado para a mesma curtida.
        $again = app(InstagramSyncService::class)->syncStore($this->store);
        $this->assertSame(0, $again['new_comments']);
        $this->assertSame(0, $again['new_likes']);
        $this->assertSame(2, InstagramInterest::count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'access_token=token-secreto'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'send') || str_contains($r->url(), 'messages'));
    }

    public function test_unconfigured_store_returns_zero_without_http(): void
    {
        config(['instagram.graph.accounts.GENIUS' => ['ig_user_id' => null, 'access_token' => null]]);
        Http::preventStrayRequests();

        $summary = app(InstagramSyncService::class)->syncStore($this->store);

        $this->assertFalse($summary['configured']);
        $this->assertSame(0, InstagramInterest::count());
    }

    public function test_sync_button_queues_one_job_per_configured_store(): void
    {
        Queue::fake();

        $this->actingAs($this->owner)
            ->post(route('painel.instagram.sync'))
            ->assertRedirect()
            ->assertSessionHas('status');

        Queue::assertPushed(SyncInstagramStore::class, fn ($job) => $job->storeId === $this->store->id);
        Queue::assertPushed(SyncInstagramStore::class, 1);
    }

    public function test_sync_button_explains_when_instagram_is_not_configured(): void
    {
        config(['instagram.graph.accounts.GENIUS' => ['ig_user_id' => null, 'access_token' => null]]);
        Queue::fake();

        $this->actingAs($this->owner)
            ->post(route('painel.instagram.sync'))
            ->assertRedirect()
            ->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_like_suggestion_is_specific_to_the_post_product_and_uses_the_note(): void
    {
        $like = InstagramInterest::create([
            'store_id' => $this->store->id, 'store_offer_id' => $this->offer->id,
            'username' => 'joao.like', 'kind' => 'like', 'source' => 'graph',
        ]);

        $this->actingAs($this->owner)->post(route('painel.instagram.suggest', $like))->assertRedirect();

        $text = $like->fresh()->suggested_message;
        $this->assertStringContainsString('curtiu o post do iPhone 16 Pro Max 256 GB', $text);
        $this->assertStringContainsString('R$ 5.299,00', $text);
        $this->assertStringNotContainsString('Oi, tudo bem', $text);

        $this->actingAs($this->owner)
            ->post(route('painel.instagram.update', $like), ['store_offer_id' => $this->offer->id, 'profile_note' => 'Vi que você curte fotografia'])
            ->assertRedirect();
        $this->actingAs($this->owner)->post(route('painel.instagram.suggest', $like));

        $this->assertStringContainsString('Vi que você curte fotografia.', $like->fresh()->suggested_message);
    }

    public function test_assigning_another_stores_offer_is_rejected(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $otherOffer = StoreOffer::create([
            'store_id' => $center->id, 'product_name' => 'iPhone 15', 'price_cents' => 399900,
            'status' => 'active', 'confirmed_by' => $this->owner->id, 'confirmed_at' => now(),
        ]);
        $interest = InstagramInterest::create(['store_id' => $this->store->id, 'username' => 'maria.souza']);

        $this->actingAs($this->owner)
            ->post(route('painel.instagram.update', $interest), ['store_offer_id' => $otherOffer->id])
            ->assertSessionHas('error');

        $this->assertNull($interest->fresh()->store_offer_id);
    }

    public function test_instagram_page_shows_kind_post_metrics_and_sync_state(): void
    {
        $this->fakeGraph();
        app(InstagramSyncService::class)->syncStore($this->store);

        $this->actingAs($this->owner)->get(route('painel.instagram'))
            ->assertOk()
            ->assertSee('Graph API configurada para')
            ->assertSee('curtiu')
            ->assertSee('comentou')
            ->assertSee('1.200 de alcance')
            ->assertSee('1.800 visualizações')
            ->assertSee('Ver post');
    }
}
