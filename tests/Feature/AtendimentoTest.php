<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMedia;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AtendimentoTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/atendimento')->assertRedirect('/login');
    }

    public function test_page_shows_conversations_and_composer(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $this->makeMessage($account, $chat, 'in', 'Oi, tem a tela do iPhone 11?');

        $user = $this->makeUser('owner@center.com');

        $response = $this->actingAs($user)->get('/atendimento');

        $response->assertOk();
        $response->assertSee('Maria Fernanda');
        $response->assertSee('Oi, tem a tela do iPhone 11?');
        $response->assertSee('Envio manual');
        $response->assertSee('id="inboxMessageText"', false);
        $response->assertDontSee('Fase somente leitura');
        $response->assertSee(route('atendimento.chat', $chat), false);
    }

    public function test_seller_sees_only_the_conversations_from_their_store(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);

        $centerChat = $this->makeChat($this->makeAccount($center), 'Cliente Center', '5534999990001');
        $geniusChat = $this->makeChat($this->makeAccount($genius), 'Cliente Genius', '5534999990002');

        $this->makeMessage($centerChat->account, $centerChat, 'in', 'Mensagem do CENTER');
        $this->makeMessage($geniusChat->account, $geniusChat, 'in', 'Mensagem do GENIUS');

        $seller = $this->makeUser('vendedor@center.com', 'seller', $center->id);

        $this->actingAs($seller)->get('/atendimento')
            ->assertOk()
            ->assertSee('Cliente Center')
            ->assertDontSee('Cliente Genius');

        $this->actingAs($seller)->getJson(route('atendimento.chat', $geniusChat))->assertForbidden();
        $this->actingAs($seller)->getJson(route('atendimento.messages', $geniusChat))->assertForbidden();
    }

    public function test_show_endpoint_returns_the_header_thread_and_details(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $this->makeMessage($account, $chat, 'in', 'Oi, tudo bem?');

        $user = $this->makeUser('owner@center.com');

        $response = $this->actingAs($user)->getJson(route('atendimento.chat', $chat));

        $response->assertOk()->assertJsonStructure([
            'chatId', 'header', 'thread', 'details', 'latestMessageId', 'lastDay',
        ]);

        $this->assertSame($chat->id, $response->json('chatId'));
        $this->assertStringContainsString('Maria Fernanda', $response->json('header'));
        $this->assertStringContainsString('Oi, tudo bem?', $response->json('thread'));
        $this->assertStringContainsString('CENTER', $response->json('details'));
    }

    public function test_messages_endpoint_returns_only_messages_after_the_given_id(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');

        $first = $this->makeMessage($account, $chat, 'in', 'Primeira mensagem');
        $second = $this->makeMessage($account, $chat, 'in', 'Segunda mensagem');

        $user = $this->makeUser('owner@center.com');

        $response = $this->actingAs($user)->getJson(
            route('atendimento.messages', $chat).'?after='.$first->id
        );

        $response->assertOk();
        $this->assertCount(1, $response->json('messages'));
        $this->assertSame($second->id, $response->json('latestMessageId'));

        $html = $response->json('messages.0.html');
        $this->assertStringContainsString('Segunda mensagem', $html);
        $this->assertStringNotContainsString('Primeira mensagem', $html);
    }

    public function test_search_finds_a_conversation_by_a_word_in_any_message(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);

        $boleto = $this->makeChat($account, 'Ester', '5534999990001');
        $this->makeMessage($account, $boleto, 'in', 'Vocês parcelam no BOLETO?');

        $outra = $this->makeChat($account, 'Joana', '5534999990002');
        $this->makeMessage($account, $outra, 'in', 'Tem capinha?');

        $user = $this->makeUser('owner@center.com');

        $this->actingAs($user)->get('/atendimento?q=boleto')
            ->assertOk()
            ->assertSee('Ester')
            ->assertDontSee('Joana');
    }

    public function test_ignored_conversations_are_not_listed_but_groups_are(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $this->makeChat($account, 'Contato visível', '5534999990001');

        $ignored = $this->makeChat($account, 'Contato ignorado', '5534999990002');
        $ignored->update(['ignored' => true]);

        $group = $this->makeGroupChat($account, 'Center Tech equipe', '1@g.us');
        $this->makeMessage($account, $group, 'in', 'Tem carregador?', senderName: 'Fulano');

        $user = $this->makeUser('owner@center.com');

        $this->actingAs($user)->get('/atendimento')
            ->assertOk()
            ->assertSee('Contato visível')
            ->assertSee('Center Tech equipe')
            ->assertDontSee('Contato ignorado');
    }

    public function test_group_conversation_renders_sender_name_and_group_badge(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $group = $this->makeGroupChat($account, 'Center Tech equipe', '1@g.us');

        $this->makeMessage($account, $group, 'in', 'Alguém tem carregador?', senderName: 'Fulano');
        $this->makeMessage($account, $group, 'out', 'Temos sim');

        $user = $this->makeUser('owner@center.com');

        $response = $this->actingAs($user)->getJson(route('atendimento.chat', $group));

        $response->assertOk();
        $this->assertStringContainsString('Grupo', $response->json('header'));
        $this->assertStringContainsString('Center Tech equipe', $response->json('header'));
        $this->assertStringContainsString('Fulano', $response->json('thread'));
        $this->assertStringContainsString('Alguém tem carregador?', $response->json('thread'));
        $this->assertStringContainsString('Temos sim', $response->json('thread'));
        $this->assertStringContainsString('Grupo', $response->json('details'));
    }

    public function test_avatar_is_served_only_to_users_with_access_to_the_store(): void
    {
        Storage::fake('local');

        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $account = $this->makeAccount($center);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');

        Storage::disk('local')->put('whatsapp-avatars/'.$chat->id.'.jpg', 'conteudo-fake');
        $chat->update([
            'avatar_disk' => 'local',
            'avatar_path' => 'whatsapp-avatars/'.$chat->id.'.jpg',
            'avatar_updated_at' => now(),
        ]);

        $centerSeller = $this->makeUser('vendedor-avatar@center.com', 'seller', $center->id);
        $geniusSeller = $this->makeUser('vendedor-avatar@genius.com', 'seller', $genius->id);

        $this->actingAs($centerSeller)
            ->get(route('atendimento.avatar', $chat))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($geniusSeller)
            ->get(route('atendimento.avatar', $chat))
            ->assertForbidden();
    }

    public function test_inbox_html_references_the_avatar_image_when_a_photo_exists(): void
    {
        Storage::fake('local');

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');

        Storage::disk('local')->put('whatsapp-avatars/'.$chat->id.'.jpg', 'conteudo-fake');
        $chat->update([
            'avatar_disk' => 'local',
            'avatar_path' => 'whatsapp-avatars/'.$chat->id.'.jpg',
            'avatar_updated_at' => now(),
        ]);

        $user = $this->makeUser('owner-avatar-html@center.com');

        $this->actingAs($user)
            ->get('/atendimento')
            ->assertOk()
            ->assertSee(route('atendimento.avatar', $chat), false)
            ->assertSee('<img src=', false);
    }

    public function test_missing_avatar_file_returns_not_found(): void
    {
        Storage::fake('local');

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $chat->update([
            'avatar_disk' => 'local',
            'avatar_path' => 'whatsapp-avatars/sumiu.jpg',
            'avatar_updated_at' => now(),
        ]);

        $user = $this->makeUser('owner-avatar@center.com');

        $this->actingAs($user)->get(route('atendimento.avatar', $chat))->assertNotFound();
    }

    public function test_a_non_numeric_store_filter_is_ignored_instead_of_crashing(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->makeAccount($store);
        $user = $this->makeUser('owner@center.com');

        $this->actingAs($user)->get('/atendimento?store=abc')->assertOk();
    }

    public function test_media_is_served_inline_only_to_users_with_access_to_the_store(): void
    {
        Storage::fake('local');

        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $account = $this->makeAccount($center);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $message = $this->makeMessage($account, $chat, 'in', '', 'image');

        Storage::disk('local')->put('whatsapp/teste.jpg', 'conteudo-fake');

        $media = WhatsappMedia::create([
            'whatsapp_message_id' => $message->id,
            'kind' => 'image',
            'mime_type' => 'image/jpeg',
            'filename' => 'teste.jpg',
            'storage_disk' => 'local',
            'storage_path' => 'whatsapp/teste.jpg',
            'download_status' => 'done',
        ]);

        $centerSeller = $this->makeUser('vendedor@center.com', 'seller', $center->id);
        $geniusSeller = $this->makeUser('vendedor@genius.com', 'seller', $genius->id);

        $this->actingAs($centerSeller)
            ->get(route('atendimento.media', $media))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->actingAs($geniusSeller)
            ->get(route('atendimento.media', $media))
            ->assertForbidden();
    }

    public function test_missing_media_file_returns_not_found(): void
    {
        Storage::fake('local');

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $message = $this->makeMessage($account, $chat, 'in', '', 'image');

        $media = WhatsappMedia::create([
            'whatsapp_message_id' => $message->id,
            'kind' => 'image',
            'mime_type' => 'image/jpeg',
            'filename' => 'sumiu.jpg',
            'storage_disk' => 'local',
            'storage_path' => 'whatsapp/sumiu.jpg',
            'download_status' => 'done',
        ]);

        $user = $this->makeUser('owner@center.com');

        $this->actingAs($user)->get(route('atendimento.media', $media))->assertNotFound();
    }

    public function test_owner_sends_text_through_waha_and_it_is_stored(): void
    {
        $this->configureWaha();
        Http::fake([
            'http://waha-center.local/api/sendText*' => Http::response(['id' => ['_serialized' => 'OUT-TEXTO-1']], 201),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-envio@center.com');

        $this->actingAs($user)
            ->postJson(route('atendimento.messages.store', $chat), ['text' => 'Oi, temos sim!'])
            ->assertOk()
            ->assertJsonPath('message.id', fn ($id) => is_int($id))
            ->assertJsonPath('messages.0.html', fn ($html) => str_contains($html, 'Oi, temos sim!'));

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_chat_id' => $chat->id,
            'external_id' => 'OUT-TEXTO-1',
            'direction' => 'out',
            'type' => 'chat',
            'body' => 'Oi, temos sim!',
            'source' => 'crm-inbox',
        ]);

        Http::assertSent(function ($request) use ($chat) {
            return str_contains($request->url(), '/api/sendText')
                && $request->hasHeader('X-Api-Key', 'chave-teste')
                && $request['session'] === 'CENTER'
                && $request['chatId'] === $chat->jid
                && $request['text'] === 'Oi, temos sim!';
        });
    }

    public function test_seller_sends_manually_in_a_group_from_their_store(): void
    {
        $this->configureWaha();
        Http::fake([
            'http://waha-center.local/api/sendText*' => Http::response(['id' => 'OUT-GRUPO-1'], 201),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $group = $this->makeGroupChat($account, 'Equipe', '120363405703953892@g.us');
        $seller = $this->makeUser('vendedor-grupo@center.com', 'seller', $store->id);

        $this->actingAs($seller)
            ->postJson(route('atendimento.messages.store', $group), ['text' => 'Bom dia, equipe!'])
            ->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_chat_id' => $group->id,
            'external_id' => 'OUT-GRUPO-1',
            'direction' => 'out',
            'body' => 'Bom dia, equipe!',
        ]);
    }

    public function test_seller_cannot_send_in_a_chat_from_another_store(): void
    {
        $this->configureWaha();
        Http::fake();

        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $chat = $this->makeChat($this->makeAccount($center), 'Maria Fernanda', '5534999990001');
        $seller = $this->makeUser('vendedor-outra@genius.com', 'seller', $genius->id);

        $this->actingAs($seller)
            ->postJson(route('atendimento.messages.store', $chat), ['text' => 'Não pode'])
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, WhatsappMessage::where('whatsapp_chat_id', $chat->id)->count());
    }

    public function test_empty_message_is_rejected_without_calling_waha(): void
    {
        $this->configureWaha();
        Http::fake();

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $chat = $this->makeChat($this->makeAccount($store), 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-vazio@center.com');

        $this->actingAs($user)
            ->postJson(route('atendimento.messages.store', $chat), ['text' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('text');

        Http::assertNothingSent();
    }

    public function test_waha_failure_does_not_store_the_message(): void
    {
        $this->configureWaha();
        Http::fake([
            'http://waha-center.local/api/sendText*' => Http::response(['error' => 'down'], 500),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $chat = $this->makeChat($this->makeAccount($store), 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-falha@center.com');

        $this->actingAs($user)
            ->postJson(route('atendimento.messages.store', $chat), ['text' => 'Vai falhar'])
            ->assertStatus(502);

        $this->assertSame(0, WhatsappMessage::where('whatsapp_chat_id', $chat->id)->count());
    }

    public function test_owner_sends_an_image_with_caption(): void
    {
        $this->configureWaha();
        Storage::fake('local');
        Http::fake([
            'http://waha-center.local/api/sendImage*' => Http::response(['id' => 'OUT-IMG-1'], 201),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-img@center.com');

        $this->actingAs($user)
            ->post(route('atendimento.messages.store', $chat), [
                'text' => 'Foto da peça',
                'media' => UploadedFile::fake()->image('peca.jpg', 12, 12),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_chat_id' => $chat->id,
            'external_id' => 'OUT-IMG-1',
            'direction' => 'out',
            'type' => 'image',
            'body' => 'Foto da peça',
        ]);

        $media = WhatsappMedia::query()->first();
        $this->assertNotNull($media);
        $this->assertSame('image', $media->kind);
        $this->assertSame('done', $media->download_status);
        $this->assertNotNull($media->storage_path);
        Storage::disk('local')->assertExists($media->storage_path);

        Http::assertSent(function ($request) use ($chat) {
            return str_contains($request->url(), '/api/sendImage')
                && $request['chatId'] === $chat->jid
                && ($request['caption'] ?? null) === 'Foto da peça'
                && isset($request['file']['data'])
                && $request['file']['mimetype'] === 'image/jpeg';
        });
    }

    public function test_owner_sends_a_document_file(): void
    {
        $this->configureWaha();
        Storage::fake('local');
        Http::fake([
            'http://waha-center.local/api/sendFile*' => Http::response(['id' => 'OUT-DOC-1'], 201),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-doc@center.com');

        $this->actingAs($user)
            ->post(route('atendimento.messages.store', $chat), [
                'text' => 'Segue o boleto',
                'media' => UploadedFile::fake()->createWithContent('boleto.pdf', '%PDF-falso'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_chat_id' => $chat->id,
            'external_id' => 'OUT-DOC-1',
            'type' => 'document',
            'body' => 'Segue o boleto',
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sendFile')
            && ($request['file']['filename'] ?? null) === 'boleto.pdf');
    }

    public function test_stickers_endpoint_exposes_saved_stickers_of_the_account(): void
    {
        Storage::fake('local');

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $message = $this->makeMessage($account, $chat, 'in', '', 'sticker');

        Storage::disk('local')->put('whatsapp-media/sticker-1.webp', 'webp-fake');

        WhatsappMedia::create([
            'whatsapp_message_id' => $message->id,
            'kind' => 'sticker',
            'mime_type' => 'image/webp',
            'storage_disk' => 'local',
            'storage_path' => 'whatsapp-media/sticker-1.webp',
            'download_status' => 'done',
        ]);

        $user = $this->makeUser('owner-stickers@center.com');

        $response = $this->actingAs($user)->getJson(route('atendimento.stickers.index', $chat));

        $response->assertOk()->assertJsonCount(1, 'stickers');
        $this->assertDatabaseHas('whatsapp_stickers', [
            'whatsapp_account_id' => $account->id,
            'storage_path' => 'whatsapp-media/sticker-1.webp',
        ]);
    }

    public function test_owner_sends_a_saved_sticker_through_waha(): void
    {
        $this->configureWaha();
        Storage::fake('local');
        Http::fake([
            'http://waha-center.local/api/sendSticker*' => Http::response(['id' => 'OUT-STICKER-1'], 201),
        ]);

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-sticker-envio@center.com');

        Storage::disk('local')->put('whatsapp-stickers/sticker.webp', 'webp-fake');

        $sticker = \App\Models\WhatsappSticker::create([
            'whatsapp_account_id' => $account->id,
            'sha256' => hash('sha256', 'webp-fake'),
            'storage_disk' => 'local',
            'storage_path' => 'whatsapp-stickers/sticker.webp',
            'mime_type' => 'image/webp',
            'filename' => 'figurinha.webp',
            'size_bytes' => 9,
            'source' => 'history',
        ]);

        $this->actingAs($user)
            ->postJson(route('atendimento.stickers.store', $chat), ['sticker_id' => $sticker->id])
            ->assertOk()
            ->assertJsonPath('message.id', fn ($id) => is_int($id));

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_chat_id' => $chat->id,
            'external_id' => 'OUT-STICKER-1',
            'direction' => 'out',
            'type' => 'sticker',
        ]);

        $this->assertDatabaseHas('whatsapp_media', [
            'kind' => 'sticker',
            'storage_path' => 'whatsapp-stickers/sticker.webp',
            'download_status' => 'done',
        ]);

        Http::assertSent(function ($request) use ($chat) {
            return str_contains($request->url(), '/api/sendSticker')
                && $request['session'] === 'CENTER'
                && $request['chatId'] === $chat->jid
                && $request['file']['mimetype'] === 'image/webp'
                && $request['file']['data'] === base64_encode('webp-fake');
        });
    }

    public function test_owner_imports_an_image_as_a_webp_sticker(): void
    {
        Storage::fake('local');

        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = $this->makeAccount($store);
        $chat = $this->makeChat($account, 'Maria Fernanda', '5534999990001');
        $user = $this->makeUser('owner-sticker-import@center.com');

        $this->actingAs($user)
            ->post(route('atendimento.stickers.store', $chat), [
                'image' => UploadedFile::fake()->image('figurinha.png', 64, 64),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('imported', true);

        $sticker = \App\Models\WhatsappSticker::firstOrFail();

        $this->assertSame('image/webp', $sticker->mime_type);
        Storage::disk('local')->assertExists($sticker->storage_path);
    }

    private function configureWaha(): void
    {
        config([
            'whatsapp.waha.accounts.center.api_key' => 'chave-teste',
            'whatsapp.waha.accounts.center.base_url' => 'http://waha-center.local',
            'whatsapp.waha.accounts.center.session' => 'CENTER',
        ]);
    }

    private function makeUser(string $email, string $role = 'owner', ?int $storeId = null): User
    {
        static $slot = 0;
        $slot++;

        return User::create([
            'name' => 'Teste '.$slot,
            'email' => $email,
            'password' => Hash::make('senha-boa-123'),
            'role' => $role,
            'owner_slot' => $role === 'owner' ? (($slot % 2) + 1) : null,
            'store_id' => $storeId,
            'can_decide' => true,
        ]);
    }

    private function makeAccount(Store $store): WhatsappAccount
    {
        static $ref = 0;
        $ref++;

        return WhatsappAccount::create([
            'store_id' => $store->id,
            'label' => $store->code.' - WhatsApp',
            'provider' => 'web_extension',
            'provider_account_ref' => 'conta-'.$ref,
            'active' => true,
        ]);
    }

    private function makeChat(WhatsappAccount $account, string $name, string $phone): WhatsappChat
    {
        return WhatsappChat::create([
            'whatsapp_account_id' => $account->id,
            'chat_key' => $phone,
            'jid' => $phone.'@c.us',
            'kind' => 'individual',
            'phone' => $phone,
            'display_name' => $name,
            'ignored' => false,
        ]);
    }

    private function makeGroupChat(WhatsappAccount $account, string $name, string $jid): WhatsappChat
    {
        return WhatsappChat::create([
            'whatsapp_account_id' => $account->id,
            'chat_key' => 'grupo_'.str_replace(['-', '@', '.'], '_', $jid),
            'jid' => $jid,
            'kind' => 'group',
            'display_name' => $name,
            'ignored' => false,
        ]);
    }

    private function makeMessage(
        WhatsappAccount $account,
        WhatsappChat $chat,
        string $direction,
        string $body,
        string $type = 'chat',
        ?string $senderName = null,
    ): WhatsappMessage {
        static $message = 0;
        $message++;

        $sentAt = now()->addSeconds($message);

        $chat->update(['last_message_at' => $sentAt]);

        return WhatsappMessage::create([
            'whatsapp_account_id' => $account->id,
            'whatsapp_chat_id' => $chat->id,
            'external_id' => 'msg-'.$message.'-'.$chat->id,
            'direction' => $direction,
            'sender_name' => $senderName ?? ($direction === 'in' ? $chat->display_name : null),
            'type' => $type,
            'body' => $body,
            'sent_at' => $sentAt,
            'source' => 'waha',
        ]);
    }
}
