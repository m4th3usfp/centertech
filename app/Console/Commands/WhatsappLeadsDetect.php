<?php

namespace App\Console\Commands;

use App\Jobs\Ai\DraftFollowup;
use App\Models\LeadFollowup;
use App\Models\Store;
use App\Services\Leads\LostLeadReconnector;
use App\Services\Whatsapp\StalledConversationDetector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:leads:detect {--store= : Código da loja (padrão: todas)}')]
#[Description('Procura conversas de WhatsApp paradas e leads perdidos prontos para reconectar')]
class WhatsappLeadsDetect extends Command
{
    public function handle(StalledConversationDetector $detector, LostLeadReconnector $reconnector): int
    {
        $storeId = null;

        if ($this->option('store')) {
            $store = Store::query()->where('code', strtoupper((string) $this->option('store')))->first();

            if ($store === null) {
                $this->components->error('Loja não encontrada. Códigos: '.Store::query()->pluck('code')->implode(', ').'.');

                return self::FAILURE;
            }

            $storeId = $store->id;
        }

        $result = $detector->detect($storeId);
        $reconnection = $reconnector->reconnect($storeId);

        $this->components->info(sprintf(
            '%d lead(s) novo(s), %d sugestão(ões) de reabordagem criada(s), %d conversa(s) sem novidade, '
            .'%d lead(s) perdido(s) com reconexão sugerida.',
            $result['leads_created'],
            $result['followups_created'],
            $result['chats_skipped'],
            $reconnection['leads_reconnected'],
        ));

        $this->dispatchAiDrafts();

        return self::SUCCESS;
    }

    /** Com a IA ligada, pede o rascunho dos followups candidatos (fila; falha da IA não afeta a detecção). */
    private function dispatchAiDrafts(): void
    {
        if (config('ai.driver') === 'off') {
            return;
        }

        $ids = LeadFollowup::query()
            ->where('status', 'candidate')
            ->whereNull('suggested_message')
            ->oldest('id')
            ->limit((int) config('ai.max_drafts_per_run'))
            ->pluck('id');

        foreach ($ids as $id) {
            DraftFollowup::dispatch($id);
        }

        if ($ids->isNotEmpty()) {
            $this->components->info("{$ids->count()} rascunho(s) de IA enfileirado(s).");
        }
    }
}
