<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\WahaChatSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('whatsapp:waha:sync {store : Código da loja (CENTER, GENIUS ou MIXCELL)} {--limit=200 : Quantas mensagens recentes importar por conversa} {--media : Baixar também a mídia do histórico} {--no-avatars : Não atualizar as fotos de perfil}')]
#[Description('Importa do WAHA todas as conversas (individuais e grupos), nomes, fotos e histórico recente para a inbox')]
class WhatsappWahaSync extends Command
{
    public function handle(WahaChatSync $sync): int
    {
        $store = strtoupper((string) $this->argument('store'));
        $limit = max(1, (int) $this->option('limit'));

        $this->components->info("Sincronizando {$store} com o WAHA (até {$limit} mensagens por conversa)...");

        try {
            $result = $sync->sync(
                $store,
                $limit,
                (bool) $this->option('media'),
                ! $this->option('no-avatars'),
            );
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Conversas individuais', (string) $result['chats']);
        $this->components->twoColumnDetail('Grupos', (string) $result['groups']);
        $this->components->twoColumnDetail('Mensagens novas', (string) $result['messages']);

        if ($result['merged'] > 0) {
            $this->components->twoColumnDetail('Conversas duplicadas mescladas', (string) $result['merged']);
        }

        if ($result['skipped'] > 0) {
            $this->components->twoColumnDetail('Ignorados (status/canais)', (string) $result['skipped']);
        }

        $this->components->info('Sync concluído. As fotos de perfil são baixadas pela fila.');

        return self::SUCCESS;
    }
}
