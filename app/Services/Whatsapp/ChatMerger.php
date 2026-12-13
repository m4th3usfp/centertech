<?php

namespace App\Services\Whatsapp;

use App\Models\Lead;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * O WhatsApp identifica o mesmo contato de dois jeitos ("telefone@c.us" e "numero@lid"), e o
 * sistema guardava cada um como uma conversa. Aqui as duas viram uma só: mensagens e leads vão
 * para a conversa que fica e a vazia é apagada. Nada além dessas duas tabelas aponta para a
 * conversa, e o external_id da mensagem é único por conta, então não há mensagem repetida.
 */
class ChatMerger
{
    /** Das conversas do mesmo contato, a que fica: a "@lid" (é a que continua recebendo mensagens); senão a mais antiga. */
    public function keeperFor(Collection $chats): WhatsappChat
    {
        return $chats->sortBy(fn (WhatsappChat $chat) => [str_ends_with((string) $chat->jid, '@lid') ? 0 : 1, $chat->id])->first();
    }

    /** Conversas individuais da mesma conta com o mesmo telefone da conversa dada (inclui ela). */
    public function sameContact(WhatsappChat $chat): Collection
    {
        if ($chat->kind !== 'individual' || blank($chat->phone)) {
            return $chat->newCollection([$chat]);
        }

        return WhatsappChat::query()
            ->where('whatsapp_account_id', $chat->whatsapp_account_id)
            ->where('kind', 'individual')
            ->where('phone', $chat->phone)
            ->orderBy('id')
            ->get();
    }

    /**
     * Une todas as conversas do mesmo contato na que deve ficar.
     *
     * @return int quantas conversas duplicadas foram unidas
     */
    public function mergeDuplicatesOf(WhatsappChat $chat): int
    {
        $chats = $this->sameContact($chat);

        if ($chats->count() < 2) {
            return 0;
        }

        // Dois lead abertos são duas decisões pendentes: unir as conversas esconderia uma delas
        // (vira só um lead no painel). Melhor deixar as duas e avisar do que perder uma.
        $openLeads = Lead::query()
            ->whereIn('whatsapp_chat_id', $chats->pluck('id'))
            ->where('status', 'open')
            ->whereNull('deleted_at')
            ->pluck('whatsapp_chat_id')
            ->unique();

        if ($openLeads->count() > 1) {
            Log::warning('ChatMerger: não mesclei as conversas '.$chats->pluck('id')->implode(', ').' porque mais de uma tem lead aberto.');

            return 0;
        }

        $keep = $this->keeperFor($chats);

        foreach ($chats->where('id', '!=', $keep->id) as $drop) {
            $this->merge($keep, $drop);
        }

        return $chats->count() - 1;
    }

    /** @return array{messages: int, leads: int} */
    public function merge(WhatsappChat $keep, WhatsappChat $drop): array
    {
        return DB::transaction(function () use ($keep, $drop): array {
            $messages = WhatsappMessage::query()->where('whatsapp_chat_id', $drop->id)->update(['whatsapp_chat_id' => $keep->id]);
            $leads = Lead::withTrashed()->where('whatsapp_chat_id', $drop->id)->update(['whatsapp_chat_id' => $keep->id]);

            $changes = [];

            if ($drop->last_message_at !== null && ($keep->last_message_at === null || $drop->last_message_at->greaterThan($keep->last_message_at))) {
                $changes['last_message_at'] = $drop->last_message_at;
            }

            // "Deletar/Ignorar" é decisão do usuário: se uma das duas estava ignorada, a união continua ignorada.
            if ($drop->ignored && ! $keep->ignored) {
                $changes['ignored'] = true;
            }

            if (blank($keep->display_name) && filled($drop->display_name)) {
                $changes['display_name'] = $drop->display_name;
            }

            if (blank($keep->avatar_path) && filled($drop->avatar_path)) {
                $changes['avatar_disk'] = $drop->avatar_disk;
                $changes['avatar_path'] = $drop->avatar_path;
                $changes['avatar_updated_at'] = $drop->avatar_updated_at;
            }

            if (blank($keep->phone) && filled($drop->phone)) {
                $changes['phone'] = $drop->phone;
            }

            if ($changes !== []) {
                $keep->update($changes);
            }

            $drop->delete();

            return ['messages' => $messages, 'leads' => $leads];
        });
    }
}
