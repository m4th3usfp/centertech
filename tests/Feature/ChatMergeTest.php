<?php

namespace Tests\Feature;

use App\Jobs\Whatsapp\ResolveWahaChatPhone;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\ChatMerger;
use App\Services\Whatsapp\IncomingMessage;
use App\Services\Whatsapp\MessageRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatMergeTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '553484378760';

    private Store $store;

    private WhatsappAccount $account;

    private WhatsappChat $cus;

    private WhatsappChat $lid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->account = WhatsappAccount::create(['store_id' => $this->store->id, 'label' => 'Conta', 'provider' => 'web_extension']);

        $this->cus = WhatsappChat::create([
            'whatsapp_account_id' => $this->account->id, 'chat_key' => self::PHONE, 'jid' => self::PHONE.'@c.us',
            'kind' => 'individual', 'phone' => self::PHONE, 'display_name' => 'Anna Jullia Loja',
        ]);
        $this->lid = WhatsappChat::create([
            'whatsapp_account_id' => $this->account->id, 'chat_key' => '6902163501263', 'jid' => '6902163501263@lid',
            'kind' => 'individual', 'phone' => self::PHONE, 'display_name' => 'Anna Jullia',
        ]);

        $this->message($this->cus, 'a1', -5);
        $this->message($this->cus, 'a2', -4);
        $this->message($this->lid, 'b1', -1);

        $customer = Customer::create(['phone' => self::PHONE, 'name' => 'Anna Jullia']);
        Lead::create(['customer_id' => $customer->id, 'store_id' => $this->store->id, 'whatsapp_chat_id' => $this->lid->id, 'status' => 'open']);
    }

    public function test_merger_moves_messages_and_leads_and_keeps_the_lid_chat(): void
    {
        $merged = app(ChatMerger::class)->mergeDuplicatesOf($this->cus);

        $this->assertSame(1, $merged);
        $this->assertNull(WhatsappChat::find($this->cus->id));
        $this->assertSame(3, WhatsappMessage::where('whatsapp_chat_id', $this->lid->id)->count());
        $this->assertSame($this->lid->id, Lead::first()->whatsapp_chat_id);
        $this->assertTrue($this->lid->fresh()->last_message_at->greaterThan(now()->subHours(2)));
    }

    public function test_an_ignored_chat_keeps_the_union_ignored(): void
    {
        $this->cus->update(['ignored' => true]);

        app(ChatMerger::class)->mergeDuplicatesOf($this->lid);

        $this->assertTrue($this->lid->fresh()->ignored);
    }

    public function test_merging_with_no_duplicate_does_nothing(): void
    {
        $this->removeCusChat();

        $this->assertSame(0, app(ChatMerger::class)->mergeDuplicatesOf($this->lid));
        $this->assertNotNull($this->lid->fresh());
    }

    public function test_command_simulates_by_default_and_applies_with_the_flag(): void
    {
        $this->artisan('whatsapp:chats:merge-duplicates')
            ->expectsOutputToContain('Simulação')
            ->assertSuccessful();

        $this->assertNotNull(WhatsappChat::find($this->cus->id));
        $this->assertSame(2, WhatsappMessage::where('whatsapp_chat_id', $this->cus->id)->count());

        $this->artisan('whatsapp:chats:merge-duplicates --apply')->assertSuccessful();

        $this->assertNull(WhatsappChat::find($this->cus->id));
        $this->assertSame(3, WhatsappMessage::where('whatsapp_chat_id', $this->lid->id)->count());

        // Rodar de novo não faz mais nada.
        $this->artisan('whatsapp:chats:merge-duplicates --apply')
            ->expectsOutputToContain('Nenhuma conversa duplicada')
            ->assertSuccessful();
    }

    public function test_resolving_the_phone_of_a_lid_chat_merges_it_with_the_existing_phone_chat(): void
    {
        config([
            'whatsapp.waha.accounts.center.api_key' => 'k',
            'whatsapp.waha.accounts.center.base_url' => 'http://waha.local',
            'whatsapp.waha.accounts.center.session' => 'CENTER',
        ]);
        Http::fake(['http://waha.local/api/contacts*' => Http::response(['id' => '5534911112222@c.us'])]);

        $phoneChat = WhatsappChat::create([
            'whatsapp_account_id' => $this->account->id, 'chat_key' => '5534911112222', 'jid' => '5534911112222@c.us',
            'kind' => 'individual', 'phone' => '5534911112222',
        ]);
        $this->message($phoneChat, 'c1', -3);
        $newLid = WhatsappChat::create([
            'whatsapp_account_id' => $this->account->id, 'chat_key' => '111222333', 'jid' => '111222333@lid',
            'kind' => 'individual', 'phone' => null,
        ]);
        $this->message($newLid, 'c2', -2);

        (new ResolveWahaChatPhone($newLid->id))->handle();

        $this->assertNull(WhatsappChat::find($phoneChat->id));
        $this->assertSame(2, WhatsappMessage::where('whatsapp_chat_id', $newLid->id)->count());
        $this->assertSame('5534911112222', $newLid->fresh()->phone);
    }

    public function test_new_phone_message_goes_to_the_existing_lid_chat_instead_of_creating_another(): void
    {
        $this->removeCusChat();

        app(MessageRecorder::class)->record($this->account, new IncomingMessage(
            id: 'novo-1', chat: self::PHONE.'@c.us', fromMe: false, senderName: 'Anna', body: 'Oi de novo', type: 'chat', timestamp: now()->timestamp,
        ), 'web_extension');

        $this->assertSame(1, WhatsappChat::where('phone', self::PHONE)->count());
        $this->assertSame(1, WhatsappMessage::where('whatsapp_chat_id', $this->lid->id)->where('external_id', 'novo-1')->count());
    }

    public function test_report_shows_the_actions_for_the_merged_contact(): void
    {
        app(ChatMerger::class)->mergeDuplicatesOf($this->cus);

        $user = User::factory()->create(['role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);

        $this->actingAs($user)->get(route('painel.report', ['search' => self::PHONE]))
            ->assertOk()
            ->assertSee('Comprou')
            ->assertSee('Perdeu')
            ->assertDontSee('Anna Jullia Loja');
    }

    private function removeCusChat(): void
    {
        WhatsappMessage::where('whatsapp_chat_id', $this->cus->id)->delete();
        $this->cus->delete();
    }

    private function message(WhatsappChat $chat, string $externalId, int $hoursAgo): void
    {
        WhatsappMessage::create([
            'whatsapp_account_id' => $this->account->id,
            'whatsapp_chat_id' => $chat->id,
            'external_id' => $externalId,
            'direction' => 'in',
            'type' => 'text',
            'source' => 'web_extension',
            'body' => 'mensagem '.$externalId,
            'sent_at' => now()->addHours($hoursAgo),
        ]);

        $chat->update(['last_message_at' => now()->addHours($hoursAgo)]);
    }
}
