<?php

namespace Tests\Feature;

use App\Models\InstagramInterest;
use App\Models\LeadLinkCode;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstagramOffersTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'off', 'instagram.whatsapp_numbers.GENIUS' => '5534999990002']);
        $this->store = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        Http::preventStrayRequests();
    }

    private ?User $owner = null;

    private function user(string $role = 'owner', bool $canDecide = true, ?int $storeId = null): User
    {
        // owner_slot é único: um só dono por teste.
        if ($role === 'owner' && $this->owner !== null) {
            return $this->owner;
        }

        $user = User::create([
            'name' => 'Teste', 'email' => uniqid().'@t.com', 'password' => 'senha-boa-123', 'role' => $role,
            'owner_slot' => $role === 'owner' ? 1 : null, 'store_id' => $storeId, 'can_decide' => $canDecide,
        ]);

        if ($role === 'owner') {
            $this->owner = $user;
        }

        return $user;
    }

    private function offer(string $status = 'active', array $extra = []): StoreOffer
    {
        $owner = $this->user();

        return StoreOffer::create([
            'store_id' => $this->store->id, 'product_name' => 'iPhone 16 Pro Max', 'storage' => '256 GB',
            'price_cents' => 529900, 'compare_at_cents' => 549900, 'status' => $status,
            'confirmed_by' => $status === 'active' ? $owner->id : null, 'confirmed_at' => $status === 'active' ? now() : null,
            ...$extra,
        ]);
    }

    private function interest(?StoreOffer $offer, string $comment = 'quanto tá?'): InstagramInterest
    {
        return InstagramInterest::create([
            'store_id' => $this->store->id, 'store_offer_id' => $offer?->id, 'username' => 'maria.souza', 'comment_text' => $comment,
        ]);
    }

    public function test_seller_cannot_confirm_a_price_but_owner_can(): void
    {
        $offer = $this->offer('draft');
        $seller = $this->user('seller', false, $this->store->id);

        $this->actingAs($seller)->post(route('painel.ofertas.confirm', $offer))->assertForbidden();
        $this->assertSame('draft', $offer->fresh()->status);

        $this->actingAs($this->user())->post(route('painel.ofertas.confirm', $offer))->assertRedirect();
        $this->assertSame('active', $offer->fresh()->status);
        $this->assertNotNull($offer->fresh()->confirmed_by);
    }

    public function test_changing_the_price_goes_back_to_draft_and_is_recorded(): void
    {
        $offer = $this->offer();

        $this->actingAs($this->user())->post(route('painel.ofertas.price', $offer), ['price' => '5199'])->assertRedirect();

        $offer->refresh();
        $this->assertSame('draft', $offer->status);
        $this->assertNull($offer->confirmed_by);
        $this->assertSame(519900, $offer->price_cents);
        $this->assertSame([529900, 519900], [$offer->history->last()->old_price_cents, $offer->history->last()->new_price_cents]);
        $this->assertFalse($offer->isUsable());
    }

    public function test_expired_paused_or_unconfirmed_offers_are_not_usable(): void
    {
        $this->assertTrue($this->offer()->isUsable());
        $this->assertFalse($this->offer('active', ['ends_at' => now()->subDay()])->isUsable());
        $this->assertFalse($this->offer('paused')->isUsable());
        $this->assertFalse($this->offer('draft')->isUsable());
    }

    public function test_no_suggestion_without_a_usable_offer(): void
    {
        $user = $this->user();

        foreach ([null, $this->offer('draft'), $this->offer('active', ['ends_at' => now()->subHour()])] as $offer) {
            $interest = $this->interest($offer);
            $this->actingAs($user)->post(route('painel.instagram.suggest', $interest))->assertSessionHas('error');
            $this->assertNull($interest->fresh()->suggested_message);
            $this->assertSame('new', $interest->fresh()->status);
        }
        $this->assertSame(0, LeadLinkCode::count());
    }

    public function test_suggestion_uses_only_offer_data_and_carries_a_code_and_link(): void
    {
        $interest = $this->interest($this->offer());

        $this->actingAs($this->user())->post(route('painel.instagram.suggest', $interest))->assertRedirect();

        $interest->refresh();
        $code = LeadLinkCode::sole();
        $this->assertSame('draft_ready', $interest->status);
        $this->assertMatchesRegularExpression('/^GN-[23456789A-HJ-NP-Z]{5}$/', $code->code);
        $this->assertStringContainsString('R$ 5.299,00', $interest->suggested_message);
        $this->assertStringContainsString('https://wa.me/5534999990002?text=', $interest->suggested_message);
        $this->assertStringContainsString($code->code, urldecode($interest->suggested_message));
        $this->assertDoesNotMatchRegularExpression('/\d+\s?x\s?de/i', $interest->suggested_message); // nenhum parcelamento inventado
    }

    public function test_installment_question_does_not_invent_installments(): void
    {
        $interest = $this->interest($this->offer(), 'dá pra parcelar em quantas vezes?');

        $this->actingAs($this->user())->post(route('painel.instagram.suggest', $interest));

        $text = $interest->fresh()->suggested_message;
        $this->assertStringContainsString('em quantas vezes ficaria bom', $text);
        $this->assertDoesNotMatchRegularExpression('/\d+x de/', $text);
    }

    public function test_suggestion_can_be_swapped_between_the_three_models(): void
    {
        $interest = $this->interest($this->offer());
        $user = $this->user();

        $this->actingAs($user)->post(route('painel.instagram.suggest', $interest));
        $first = $interest->fresh()->suggested_message;
        $this->actingAs($user)->post(route('painel.instagram.suggest', $interest));
        $second = $interest->fresh()->suggested_message;
        $this->actingAs($user)->post(route('painel.instagram.suggest', $interest));
        $third = $interest->fresh()->suggested_message;
        $this->actingAs($user)->post(route('painel.instagram.suggest', $interest));
        $fourth = $interest->fresh()->suggested_message;

        $this->assertNotSame($first, $second);
        $this->assertNotSame($first, $third);
        $this->assertNotSame($second, $third);
        $this->assertSame($first, $fourth, 'volta ao primeiro modelo depois de três');
        $this->assertSame(1, LeadLinkCode::count(), 'reaproveita o mesmo código');
    }

    public function test_only_who_can_decide_approves_and_nothing_is_sent(): void
    {
        $interest = $this->interest($this->offer());
        $this->actingAs($this->user())->post(route('painel.instagram.suggest', $interest));
        $seller = $this->user('seller', false, $this->store->id);

        $this->actingAs($seller)->post(route('painel.instagram.approve', $interest))->assertForbidden();
        $this->assertSame('draft_ready', $interest->fresh()->status);

        $this->actingAs($this->user())->post(route('painel.instagram.approve', $interest))->assertRedirect();
        $this->assertSame('approved', $interest->fresh()->status);

        $this->actingAs($this->user())->post(route('painel.instagram.sent', $interest));
        $this->assertSame('sent_manual', $interest->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_seller_does_not_see_or_touch_other_stores(): void
    {
        $other = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $interest = InstagramInterest::create(['store_id' => $other->id, 'username' => 'alguem']);
        $seller = $this->user('seller', true, $this->store->id);

        $this->actingAs($seller)->get(route('painel.instagram'))->assertOk()->assertDontSee('alguem');
        $this->actingAs($seller)->post(route('painel.instagram.dismiss', $interest))->assertForbidden();
    }

    public function test_pages_render(): void
    {
        $owner = $this->user();
        $this->offer();
        $this->interest($this->offer());

        $this->actingAs($owner)->get(route('painel.ofertas'))->assertOk()->assertSee('iPhone 16 Pro Max');
        $this->actingAs($owner)->get(route('painel.instagram'))->assertOk()->assertSee('maria.souza');
        $this->actingAs($owner)->get(route('painel.index'))->assertOk()->assertSee('Instagram');
    }

    public function test_ai_failure_falls_back_to_the_templates(): void
    {
        config(['ai.driver' => 'claude', 'ai.claude.api_key' => 'k', 'ai.claude.base_url' => 'https://api.anthropic.test']);
        Http::fake(['*' => Http::response(['error' => 'overloaded'], 529)]);
        $interest = $this->interest($this->offer());

        $this->actingAs($this->user())->post(route('painel.instagram.suggest', $interest));

        $this->assertStringContainsString('R$ 5.299,00', $interest->fresh()->suggested_message);
        $this->assertStringStartsWith('rules', $interest->fresh()->suggested_by);
    }

    public function test_ai_prompt_has_no_personal_data_from_the_comment(): void
    {
        config(['ai.driver' => 'claude', 'ai.claude.api_key' => 'k', 'ai.claude.base_url' => 'https://api.anthropic.test']);
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => '{"message": "Oi! O 16 Pro Max está R$ 5.299. Prefere à vista?"}']]])]);
        $interest = $this->interest($this->offer(), 'me chama no 34999990001 ou fulano@x.com');

        $this->actingAs($this->user())->post(route('painel.instagram.suggest', $interest));

        Http::assertSent(fn ($r) => ! str_contains(json_encode($r->data()), '34999990001') && ! str_contains(json_encode($r->data()), 'fulano@x.com'));
        $this->assertSame('ai', $interest->fresh()->suggested_by);
    }
}
