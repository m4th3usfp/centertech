<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMedia;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CloudReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_ignores_the_case_of_the_email(): void
    {
        $user = $this->owner('Dono@Exemplo.com');

        $this->post('/login', ['email' => 'dono@exemplo.COM', 'password' => 'segredo-123'])->assertRedirect(route('painel.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_still_rejects_a_wrong_password(): void
    {
        $this->owner('dono@exemplo.com');

        $this->post('/login', ['email' => 'dono@exemplo.com', 'password' => 'errada'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_changing_ip_does_not_give_unlimited_attempts(): void
    {
        $this->owner('dono@exemplo.com');
        RateLimiter::clear('login-account|dono@exemplo.com');

        foreach (range(1, 30) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/login', ['email' => 'dono@exemplo.com', 'password' => 'errada']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/login', ['email' => 'dono@exemplo.com', 'password' => 'segredo-123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_media_upload_simulates_by_default_then_copies_and_updates_the_database(): void
    {
        Storage::fake('local');
        Storage::fake('s3');
        Storage::disk('local')->put('whatsapp-media/1.jpg', 'conteudo');
        Storage::disk('local')->put('broadcasts/abc.sent', "5534999990001@c.us\n");
        $media = $this->media('whatsapp-media/1.jpg');
        $lost = $this->media('whatsapp-media/sumiu.jpg');

        $this->artisan('whatsapp:media:upload')->expectsOutputToContain('Simulação')->assertSuccessful();

        Storage::disk('s3')->assertMissing('whatsapp-media/1.jpg');
        $this->assertSame('local', $media->fresh()->storage_disk);

        $this->artisan('whatsapp:media:upload --apply')->assertSuccessful();

        $this->assertSame('conteudo', Storage::disk('s3')->get('whatsapp-media/1.jpg'));
        Storage::disk('s3')->assertExists('broadcasts/abc.sent');
        Storage::disk('local')->assertExists('whatsapp-media/1.jpg');
        $this->assertSame('s3', $media->fresh()->storage_disk);
        $this->assertSame('local', $lost->fresh()->storage_disk, 'arquivo que não existe não pode ser marcado como enviado');
    }

    private function owner(string $email): User
    {
        return User::factory()->create(['email' => $email, 'password' => Hash::make('segredo-123'), 'role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);
    }

    private function media(string $path): WhatsappMedia
    {
        static $n = 0;
        $n++;
        $store = Store::firstOrCreate(['code' => 'CENTER'], ['name' => 'CENTER']);
        $account = WhatsappAccount::firstOrCreate(['label' => 'Conta'], ['store_id' => $store->id, 'provider' => 'web_extension']);
        $chat = WhatsappChat::firstOrCreate(['whatsapp_account_id' => $account->id, 'chat_key' => '1'], ['jid' => '1@c.us', 'kind' => 'individual']);
        $message = WhatsappMessage::create(['whatsapp_account_id' => $account->id, 'whatsapp_chat_id' => $chat->id, 'external_id' => "m{$n}",
            'direction' => 'in', 'type' => 'image', 'body' => '', 'sent_at' => now(), 'source' => 'waha']);

        return WhatsappMedia::create(['whatsapp_message_id' => $message->id, 'kind' => 'image', 'mime_type' => 'image/jpeg',
            'storage_disk' => 'local', 'storage_path' => $path, 'download_status' => 'done']);
    }
}
