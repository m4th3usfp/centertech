<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InstagramInterest;
use App\Models\Lead;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Models\WhatsappAccount;
use App\Services\Instagram\LinkCodeService;
use App\Services\Whatsapp\IncomingMessage;
use App\Services\Whatsapp\MessageRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LinkCodeTest extends TestCase
{
    use RefreshDatabase;

    private Store $genius;

    private Store $center;

    private WhatsappAccount $geniusAccount;

    private WhatsappAccount $centerAccount;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $this->center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->geniusAccount = $this->account($this->genius, 'g');
        $this->centerAccount = $this->account($this->center, 'c');
    }

    private function account(Store $store, string $token): WhatsappAccount
    {
        return WhatsappAccount::create(['store_id' => $store->id, 'label' => $store->code, 'provider' => 'web_extension', 'token_hash' => WhatsappAccount::hashToken($token)]);
    }

    private function interestWithCode(): array
    {
        $offer = StoreOffer::create(['store_id' => $this->genius->id, 'product_name' => 'iPhone 16 Pro Max', 'price_cents' => 529900, 'status' => 'active']);
        $interest = InstagramInterest::create(['store_id' => $this->genius->id, 'store_offer_id' => $offer->id, 'username' => 'maria', 'status' => 'approved']);

        return [$interest, $offer, app(LinkCodeService::class)->generate($this->genius, $interest)];
    }

    private function receive(WhatsappAccount $account, string $body, string $id = 'm1', bool $fromMe = false, string $chat = '5534988887777@c.us'): void
    {
        (new MessageRecorder)->record($account, new IncomingMessage($id, $chat, $fromMe, 'Maria', $body, 'chat', 1790000000), 'web_extension');
    }

    public function test_code_in_the_right_store_links_the_chat_and_opens_a_lead_with_the_offer(): void
    {
        [$interest, $offer, $code] = $this->interestWithCode();

        $this->receive($this->geniusAccount, "Oi! Vi o iPhone 16 Pro Max no Instagram da Genius Tech e quero saber mais. Código {$code->code}");

        $lead = Lead::sole();
        $this->assertSame('instagram_comment', $lead->source);
        $this->assertSame($offer->id, $lead->store_offer_id);
        $this->assertSame($this->genius->id, $lead->store_id);
        $this->assertNotNull($code->fresh()->used_at);
        $this->assertSame('contacted', $interest->fresh()->status);
        $this->assertSame($lead->id, $interest->fresh()->lead_id);
    }

    public function test_code_is_accepted_in_lowercase_inside_a_sentence(): void
    {
        [, , $code] = $this->interestWithCode();

        $this->receive($this->geniusAccount, 'oi, meu código é '.strtolower($code->code).' obrigado');

        $this->assertSame(1, Lead::count());
    }

    public function test_code_from_another_store_is_ignored(): void
    {
        [$interest, , $code] = $this->interestWithCode();

        $this->receive($this->centerAccount, "Código {$code->code}");

        $this->assertSame(0, Lead::count());
        $this->assertNull($code->fresh()->used_at);
        $this->assertSame('approved', $interest->fresh()->status);
    }

    public function test_used_or_expired_code_is_ignored(): void
    {
        [, , $code] = $this->interestWithCode();

        $this->receive($this->geniusAccount, $code->code, 'm1');
        $this->receive($this->geniusAccount, $code->code, 'm2', chat: '5534977776666@c.us');
        $this->assertSame(1, Lead::count(), 'o segundo contato não reaproveita o código');

        [, , $expired] = $this->interestWithCode();
        $expired->update(['expires_at' => now()->subMinute()]);
        $this->receive($this->geniusAccount, $expired->code, 'm3', chat: '5534966665555@c.us');
        $this->assertSame(1, Lead::count());
        $this->assertNull($expired->fresh()->used_at);
    }

    public function test_message_sent_by_the_store_or_unknown_code_does_nothing(): void
    {
        [, , $code] = $this->interestWithCode();

        $this->receive($this->geniusAccount, $code->code, 'm1', fromMe: true);
        $this->receive($this->geniusAccount, 'Código GN-ZZZZZ', 'm2');

        $this->assertSame(0, Lead::count());
        $this->assertNull($code->fresh()->used_at);
    }

    public function test_chat_without_a_known_phone_links_but_does_not_create_a_lead_yet(): void
    {
        [$interest, , $code] = $this->interestWithCode();

        $this->receive($this->geniusAccount, $code->code, 'm1', chat: '123456789012345@lid');

        $this->assertSame(0, Lead::count());
        $this->assertNotNull($code->fresh()->used_at);
        $this->assertNotNull($interest->fresh()->whatsapp_chat_id);
    }

    public function test_existing_open_lead_is_reused_and_gets_the_offer(): void
    {
        [, $offer, $code] = $this->interestWithCode();
        $this->receive($this->geniusAccount, 'oi', 'm0');
        $existing = Lead::create([
            'customer_id' => Customer::firstOrCreate(['phone' => '5534988887777'])->id,
            'store_id' => $this->genius->id, 'source' => 'whatsapp', 'status' => 'open',
        ]);

        $this->receive($this->geniusAccount, $code->code, 'm1');

        $this->assertSame(1, Lead::count());
        $this->assertSame($offer->id, $existing->fresh()->store_offer_id);
    }

    public function test_the_whatsapp_link_has_the_store_number_and_the_code(): void
    {
        config(['instagram.whatsapp_numbers.GENIUS' => '+55 (34) 99999-0002']);
        [, , $code] = $this->interestWithCode();

        $link = app(LinkCodeService::class)->whatsappLink($code->load('store'), 'iPhone 16 Pro Max 256 GB');

        $this->assertStringStartsWith('https://wa.me/5534999990002?text=', $link);
        $this->assertStringContainsString($code->code, rawurldecode($link));

        config(['instagram.whatsapp_numbers.GENIUS' => null]);
        $this->assertNull(app(LinkCodeService::class)->whatsappLink($code, 'x'));
    }
}
