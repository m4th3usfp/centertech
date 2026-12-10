<?php

namespace App\Console\Commands;

use App\Models\WhatsappMedia;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Leva as mídias (e as listas de envio do broadcast) de um disco para outro, normalmente do "local"
 * para o armazenamento de objetos da nuvem. Nunca apaga nada na origem. Pode ser repetido: o que já
 * foi enviado não é enviado de novo.
 */
#[Signature('whatsapp:media:upload {--from=local : Disco de origem} {--to=s3 : Disco de destino (o mesmo nome que o app usa na nuvem)} {--apply : Envia de verdade (sem esta opção só mostra o que seria feito)}')]
#[Description('Copia as mídias do WhatsApp para outro disco (ex.: armazenamento de objetos) e atualiza o banco')]
class WhatsappMediaUpload extends Command
{
    public function handle(): int
    {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');
        $apply = (bool) $this->option('apply');

        if ($from === $to || config("filesystems.disks.{$from}") === null || config("filesystems.disks.{$to}") === null) {
            $this->components->error('Origem e destino precisam ser dois discos diferentes de config/filesystems.php.');

            return self::FAILURE;
        }

        $source = Storage::disk($from);
        $target = Storage::disk($to);
        $sent = $missing = $failed = 0;

        WhatsappMedia::query()
            ->where('storage_disk', $from)
            ->whereNotNull('storage_path')
            ->chunkById(100, function ($items) use ($source, $target, $to, $apply, &$sent, &$missing, &$failed) {
                foreach ($items as $media) {
                    if (! $source->exists($media->storage_path)) {
                        $missing++;

                        continue;
                    }

                    if (! $apply) {
                        $sent++;

                        continue;
                    }

                    // Só aponta o banco para o destino depois de conferir que o arquivo chegou inteiro.
                    if ($this->copy($source, $target, $media->storage_path)) {
                        $media->update(['storage_disk' => $to]);
                        $sent++;
                    } else {
                        $failed++;
                    }
                }
            });

        $lists = 0;

        foreach ($source->files('broadcasts') as $path) {
            // Não sobrescreve lista que já existe no destino: ela pode ter envios mais novos.
            if ($target->exists($path)) {
                continue;
            }

            if (! $apply || $this->copy($source, $target, $path)) {
                $lists++;
            } else {
                $failed++;
            }
        }

        $verb = $apply ? 'enviada(s)' : 'seriam enviada(s)';
        $this->components->info("{$sent} mídia(s) e {$lists} lista(s) de envio {$verb}. Sem arquivo na origem: {$missing}. Falhas: {$failed}.");

        if (! $apply) {
            $this->components->info('Simulação: nada foi enviado nem alterado; use --apply.');
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function copy(Filesystem $source, Filesystem $target, string $path): bool
    {
        try {
            $stream = $source->readStream($path);

            if ($stream === null) {
                return false;
            }

            $written = $target->writeStream($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            return $written !== false && $target->exists($path) && $target->size($path) === $source->size($path);
        } catch (Throwable $e) {
            $this->components->warn("Falha ao enviar um arquivo: {$e->getMessage()}");

            return false;
        }
    }
}
