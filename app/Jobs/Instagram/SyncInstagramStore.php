<?php

namespace App\Jobs\Instagram;

use App\Models\Store;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Busca posts, comentários, curtidas e métricas agregadas do Instagram da loja em segundo
 * plano. Só lê e grava interessados pendentes; não envia nada.
 */
class SyncInstagramStore implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $backoff = 30;

    public function __construct(public readonly int $storeId) {}

    public function handle(InstagramSyncService $sync): void
    {
        $store = Store::query()->find($this->storeId);

        if ($store !== null) {
            $sync->syncStore($store);
        }
    }
}
