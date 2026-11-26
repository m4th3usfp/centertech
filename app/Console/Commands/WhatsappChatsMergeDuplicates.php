<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\WhatsappChat;
use App\Services\Whatsapp\ChatMerger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:chats:merge-duplicates {--apply : Grava a união (sem esta opção só mostra o que seria feito)}')]
#[Description('Une as conversas duplicadas do mesmo contato (@c.us e @lid com o mesmo telefone) em uma só')]
class WhatsappChatsMergeDuplicates extends Command
{
    public function handle(ChatMerger $merger): int
    {
        $apply = (bool) $this->option('apply');

        $groups = WhatsappChat::query()
            ->where('kind', 'individual')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->select('whatsapp_account_id', 'phone')
            ->groupBy('whatsapp_account_id', 'phone')
            ->havingRaw('count(*) > 1')
            ->get();

        if ($groups->isEmpty()) {
            $this->components->info('Nenhuma conversa duplicada.');

            return self::SUCCESS;
        }

        $merged = 0;

        foreach ($groups as $group) {
            $chats = WhatsappChat::query()
                ->where('whatsapp_account_id', $group->whatsapp_account_id)
                ->where('kind', 'individual')
                ->where('phone', $group->phone)
                ->withCount('messages')
                ->orderBy('id')
                ->get();

            $keep = $merger->keeperFor($chats);

            foreach ($chats->where('id', '!=', $keep->id) as $drop) {
                $leads = Lead::withTrashed()->where('whatsapp_chat_id', $drop->id)->count();

                $this->line(sprintf(
                    '%s #%d (%s, %d msgs, %d leads) -> #%d (%s) · telefone %s',
                    $apply ? 'Unindo' : 'Uniria',
                    $drop->id, $drop->jid, $drop->messages_count, $leads,
                    $keep->id, $keep->jid, $group->phone,
                ));

                if ($apply) {
                    $merger->merge($keep, $drop);
                }

                $merged++;
            }
        }

        $this->components->info($apply
            ? "{$merged} conversa(s) duplicada(s) unida(s)."
            : "Simulação: {$merged} conversa(s) seriam unidas. Nada foi gravado; use --apply para unir.");

        return self::SUCCESS;
    }
}
