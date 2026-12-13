<?php

namespace Tests\Feature;

use App\Jobs\Whatsapp\ResolveWahaChatPhone;
use App\Jobs\Whatsapp\SyncWahaChatAvatar;
use App\Models\Store;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappGroupMessage;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\WahaChatSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WahaChatSyncTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'chave-do-center';

    private const BASE_URL = 'http://waha-center.local';

    private WhatsappAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whatsapp.waha.accounts.center.api_key' => self::API_KEY,
            'whatsapp.waha.accounts.center.base_url' => self::BASE_URL,
            'whatsapp.waha.accounts.center.session' => 'CENTER',
            'whatsapp.group_denylist' => ['Center Tech equipe'],
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->account = WhatsappAccount::create([
            'store_id' => $store->id,
            'label' => 'WhatsApp CENTER',
            'provider' => 'waha',
            'active' => true,
        ]);
    }

    public function test_it_imports_individuals_groups_names_phones_and_recent_history(): void
    {
        Queue::fake();
        Http::fake(fn ($request) => $this->wahaResponse($request->url()));

        $result = app(WahaChatSync::class)->sync('CENTER', 50);

        $this->assertSame(3, $result['chats']);
        $this->assertSame(1, $result['groups']);
        $this->assertSame(3, $result['messages']);
        $this->assertSame(1, $result['skipped']);

        $this->assertSame(4, WhatsappChat::count());

        $maria = WhatsappChat::where('chat_key', '5511999998888')->sole();
        $this->assertSame('individual', $maria->kind);
        $this->assertSame('Maria', $maria->display_name);
        $this->assertSame('5511999998888', $maria->phone);
        $this->assertNotNull($maria->last_message_at);

        $group = WhatsappChat::where('chat_key', 'grupo_120363025246125486')->sole();
        $this->assertSame('group', $group->kind);
        $this->assertSame('Center Tech equipe', $group->display_name);
        $this->assertNull($group->phone);
        $this->assertFalse($group->ignored);

        $self = WhatsappChat::where('chat_key', '113404366831863')->sole();
        $this->assertSame('individual', $self->kind);
        $this->assertSame('Você', $self->display_name);
        $this->assertSame('5519999833188', $self->phone);

        $lid = WhatsappChat::where('chat_key', '234982123540724')->sole();
        $this->assertSame('Contato LID', $lid->display_name);
        $this->assertNull($lid->phone);

        $this->assertSame(3, WhatsappMessage::count());
        $this->assertSame(1, $maria->messages()->count());
        $this->assertSame(2, $group->messages()->count());
        $this->assertSame('Fulano', $group->messages()->where('direction', 'in')->sole()->sender_name);
        $this->assertSame('Alguém tem carregador?', $group->messages()->where('direction', 'in')->sole()->body);
        $this->assertSame('Temos sim', $group->messages()->where('direction', 'out')->sole()->body);

        // Grupo na denylist continua visível na inbox, mas não entra na tabela de tópicos.
        $this->assertSame(0, WhatsappGroupMessage::count());

        Queue::assertPushed(SyncWahaChatAvatar::class, 4);
        Queue::assertPushed(ResolveWahaChatPhone::class, 1);

        Http::assertSent(fn ($request) => $request->hasHeader('X-Api-Key', self::API_KEY));
    }

    public function test_running_the_sync_twice_does_not_duplicate_messages(): void
    {
        Queue::fake();
        Http::fake(fn ($request) => $this->wahaResponse($request->url()));

        app(WahaChatSync::class)->sync('CENTER', 50);
        $second = app(WahaChatSync::class)->sync('CENTER', 50);

        $this->assertSame(0, $second['messages']);
        $this->assertSame(3, WhatsappMessage::count());
        $this->assertSame(4, WhatsappChat::count());
    }

    public function test_it_merges_the_same_contact_when_waha_lists_both_lid_and_phone_chats(): void
    {
        Queue::fake();
        Http::fake(function ($request) {
            $path = urldecode((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_ends_with($path, '/api/contacts')) {
                return Http::response(['id' => '5534999999999@c.us']);
            }

            if (str_ends_with($path, '/api/CENTER/chats')) {
                return Http::response([
                    [
                        'id' => ['_serialized' => '5534999999999@c.us'],
                        'name' => 'Contato Telefone',
                        'isGroup' => false,
                        'timestamp' => 1790000100,
                        'contact' => ['number' => '5534999999999', 'name' => 'Contato Telefone'],
                    ],
                    [
                        'id' => ['_serialized' => '999999999999999@lid'],
                        'name' => 'Contato LID',
                        'isGroup' => false,
                        'timestamp' => 1790000200,
                        'contact' => [],
                    ],
                ]);
            }

            if (str_ends_with($path, '/chats/5534999999999@c.us/messages')) {
                return Http::response([[
                    'id' => 'false_5534999999999@c.us_1',
                    'from' => '5534999999999@c.us',
                    'to' => '5511999999999@c.us',
                    'fromMe' => false,
                    'timestamp' => 1790000100,
                    'body' => 'Mensagem no telefone',
                    '_data' => ['type' => 'chat', 'notifyName' => 'Contato Telefone'],
                ]]);
            }

            if (str_ends_with($path, '/chats/999999999999999@lid/messages')) {
                return Http::response([[
                    'id' => 'false_999999999999999@lid_1',
                    'from' => '999999999999999@lid',
                    'to' => '5511999999999@c.us',
                    'fromMe' => false,
                    'timestamp' => 1790000200,
                    'body' => 'Mensagem no lid',
                    '_data' => ['type' => 'chat', 'notifyName' => 'Contato LID'],
                ]]);
            }

            return Http::response(['error' => 'not found'], 404);
        });

        $result = app(WahaChatSync::class)->sync('CENTER', 50);

        $this->assertSame(1, $result['merged']);
        $this->assertSame(1, WhatsappChat::where('phone', '5534999999999')->count());

        // Política única do ChatMerger (a mesma do fluxo ao vivo): fica a conversa "@lid",
        // porque é ela que continua recebendo as mensagens do WhatsApp.
        $chat = WhatsappChat::where('phone', '5534999999999')->sole();
        $this->assertSame('999999999999999@lid', $chat->jid);
        $this->assertSame('Contato LID', $chat->display_name);
        $this->assertSame(2, $chat->messages()->count());
        $this->assertTrue($chat->messages()->where('body', 'Mensagem no lid')->exists());
    }

    private function wahaResponse(string $url)
    {
        $path = urldecode((string) parse_url($url, PHP_URL_PATH));

        if (str_ends_with($path, '/api/CENTER/chats')) {
            return Http::response([
                [
                    'id' => ['_serialized' => '5511999998888@c.us'],
                    'name' => 'Maria',
                    'isGroup' => false,
                    'timestamp' => 1790000100,
                    'contact' => [
                        '_serialized' => '5511999998888@c.us',
                        'number' => '5511999998888',
                        'name' => 'Maria',
                        'isGroup' => false,
                    ],
                ],
                [
                    'id' => ['_serialized' => '120363025246125486@g.us'],
                    'name' => 'Center Tech equipe',
                    'isGroup' => true,
                    'timestamp' => 1790000200,
                    'contact' => ['isGroup' => true],
                ],
                [
                    'id' => ['_serialized' => '113404366831863@lid'],
                    'name' => '+55 19 99983-3188',
                    'isGroup' => false,
                    'timestamp' => 1790000300,
                    'contact' => ['isMe' => true],
                ],
                [
                    'id' => ['_serialized' => '234982123540724@lid'],
                    'name' => 'Contato LID',
                    'isGroup' => false,
                    'timestamp' => 1790000400,
                    'contact' => [],
                ],
                [
                    'id' => ['_serialized' => '123@newsletter'],
                    'name' => 'Canal da loja',
                    'isGroup' => false,
                ],
            ]);
        }

        if (str_ends_with($path, '/chats/5511999998888@c.us/messages')) {
            return Http::response([
                [
                    'id' => 'false_5511999998888@c.us_ABC',
                    'from' => '5511999998888@c.us',
                    'to' => '5511999999999@c.us',
                    'fromMe' => false,
                    'timestamp' => 1790000100,
                    'body' => 'Oi, tem a tela?',
                    '_data' => ['type' => 'chat', 'notifyName' => 'Maria'],
                ],
            ]);
        }

        if (str_ends_with($path, '/chats/120363025246125486@g.us/messages')) {
            return Http::response([
                [
                    'id' => 'true_120363025246125486@g.us_2',
                    'from' => '5511999999999@c.us',
                    'to' => '120363025246125486@g.us',
                    'fromMe' => true,
                    'timestamp' => 1790000201,
                    'body' => 'Temos sim',
                    '_data' => ['type' => 'chat'],
                ],
                [
                    'id' => 'false_120363025246125486@g.us_1',
                    'from' => '120363025246125486@g.us',
                    'to' => '5511999999999@c.us',
                    'fromMe' => false,
                    'timestamp' => 1790000200,
                    'body' => 'Alguém tem carregador?',
                    'participant' => '113362037915713@lid',
                    '_data' => ['type' => 'chat', 'notifyName' => 'Fulano', 'chatName' => 'Center Tech equipe'],
                ],
            ]);
        }

        if (str_ends_with($path, '/chats/113404366831863@lid/messages')
            || str_ends_with($path, '/chats/234982123540724@lid/messages')) {
            return Http::response([]);
        }

        return Http::response(['error' => 'not found'], 404);
    }
}
