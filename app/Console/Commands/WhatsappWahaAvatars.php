<?php

namespace App\Console\Commands;

use App\Jobs\Whatsapp\SyncWahaChatAvatar;
use App\Models\Store;
use App\Models\WhatsappChat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:waha:avatars {store : Código da loja (CENTER, GENIUS, MIXCELL ou MATHEUS)} {--force : Baixar de novo mesmo as conversas que já têm foto}')]
#[Description('Baixa as fotos de perfil das conversas pelo WAHA (pela fila) sem reimportar mensagens')]
class WhatsappWahaAvatars extends Command
{
    public function handle(): int
    {
        $storeCode = strtoupper((string) $this->argument('store'));
        $store = Store::query()->where('code', $storeCode)->first();

        if ($store === null) {
            $this->components->error("Loja {$storeCode} não encontrada.");

            return self::FAILURE;
        }

        $query = WhatsappChat::query()
            ->whereHas('account', fn ($account) => $account
                ->where('store_id', $store->id)
                ->where('active', true))
            ->where('ignored', false);

        if (! $this->option('force')) {
            $query->where(fn ($q) => $q->whereNull('avatar_path')->orWhere('avatar_path', ''));
        }

        $chats = $query->orderBy('id')->get(['id', 'display_name']);

        if ($chats->isEmpty()) {
            $this->components->info('Todas as conversas já têm foto.');

            return self::SUCCESS;
        }

        foreach ($chats as $chat) {
            SyncWahaChatAvatar::dispatch($chat->id, true);
        }

        $this->components->info("{$chats->count()} fotos enfileiradas para {$storeCode}. A fila baixa em segundo plano.");

        return self::SUCCESS;
    }
}
