<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('instagram:sync {--store= : Código da loja (CENTER ou GENIUS); vazio = todas as configuradas}')]
#[Description('Lê posts, comentários, curtidas e métricas do Instagram das lojas (Graph API). Só sugere depois; nunca envia mensagem')]
class InstagramSync extends Command
{
    public function handle(InstagramSyncService $sync): int
    {
        $code = strtoupper(trim((string) $this->option('store')));

        $stores = Store::query()
            ->whereIn('code', ['CENTER', 'GENIUS'])
            ->when($code !== '', fn ($query) => $query->where('code', $code))
            ->orderBy('name')
            ->get();

        if ($stores->isEmpty()) {
            $this->components->error('Nenhuma loja CENTER/GENIUS encontrada.');

            return self::FAILURE;
        }

        $configured = 0;

        foreach ($stores as $store) {
            $result = $sync->syncStore($store);

            if (! $result['configured']) {
                $this->components->warn("{$store->code}: Instagram Graph API não configurado (INSTAGRAM_{$store->code}_IG_USER_ID / _ACCESS_TOKEN).");

                continue;
            }

            $configured++;
            $this->components->info("{$store->code}: {$result['posts']} posts lidos, {$result['new_comments']} comentários novos, {$result['new_likes']} curtidas novas.");
        }

        return $configured > 0 ? self::SUCCESS : self::FAILURE;
    }
}
