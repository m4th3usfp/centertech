<?php

namespace Tests\Feature;

use App\Jobs\Whatsapp\SyncWahaChatAvatar;
use App\Models\Store;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyncWahaChatAvatarTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'chave-do-center';

    private const BASE_URL = 'http://waha-center.local';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.waha.accounts.center.api_key' => self::API_KEY,
            'whatsapp.waha.accounts.center.base_url' => self::BASE_URL,
            'whatsapp.waha.accounts.center.session' => 'CENTER',
            'filesystems.default' => 'local',
        ]);

        Storage::fake('local');
    }

    public function test_it_downloads_and_stores_a_contact_picture(): void
    {
        Http::fake([
            self::BASE_URL.'/api/CENTER/chats/*/picture' => Http::response(['url' => 'https://cdn.local/avatar.jpg']),
            'https://cdn.local/avatar.jpg' => Http::response('imagem-fake', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $chat = $this->chat('5511999998888@c.us', 'Maria');

        (new SyncWahaChatAvatar($chat->id))->handle();

        $chat->refresh();

        $this->assertSame('local', $chat->avatar_disk);
        $this->assertSame("whatsapp-avatars/{$chat->id}.jpg", $chat->avatar_path);
        $this->assertNotNull($chat->avatar_updated_at);
        Storage::disk('local')->assertExists($chat->avatar_path);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/picture')
            && $request->hasHeader('X-Api-Key', self::API_KEY));
    }

    public function test_a_contact_without_a_picture_is_marked_as_checked_without_a_file(): void
    {
        Http::fake([
            self::BASE_URL.'/api/CENTER/chats/*/picture' => Http::response([], 200),
        ]);

        $chat = $this->chat('120363025246125486@g.us', 'Center Tech equipe', 'group');

        (new SyncWahaChatAvatar($chat->id))->handle();

        $chat->refresh();

        $this->assertNull($chat->avatar_path);
        $this->assertNotNull($chat->avatar_updated_at);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://cdn.local/avatar.jpg');
    }

    private function chat(string $jid, string $name, string $kind = 'individual'): WhatsappChat
    {
        $store = Store::firstOrCreate(['code' => 'CENTER'], ['name' => 'CENTER']);
        $account = WhatsappAccount::firstOrCreate(
            ['store_id' => $store->id, 'label' => 'WhatsApp CENTER'],
            ['provider' => 'waha', 'active' => true],
        );

        return WhatsappChat::create([
            'whatsapp_account_id' => $account->id,
            'chat_key' => preg_replace('/@.*$/', '', $jid),
            'jid' => $jid,
            'kind' => $kind,
            'display_name' => $name,
        ]);
    }
}
