<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappAccount;
use App\Models\WhatsappMedia;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSticker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Biblioteca de figurinhas da conta (por loja/WhatsApp). O WAHA não lista os pacotes salvos
 * no celular, então tudo que passa pela conta (recebido, enviado ou importado) é guardado
 * aqui em WebP para poder ser reenviado pelo CRM pelo endpoint sendSticker.
 */
class StickerLibrary
{
    public const MAX_DIMENSION = 512;

    public function rememberFromMedia(WhatsappMedia $media): ?WhatsappSticker
    {
        if ($media->kind !== 'sticker' || $media->download_status !== 'done') {
            return null;
        }

        if ($media->storage_path === null || $media->storage_path === '') {
            return null;
        }

        $message = WhatsappMessage::query()->find($media->whatsapp_message_id);

        if ($message === null) {
            return null;
        }

        $disk = $media->storage_disk ?: config('filesystems.default');

        try {
            $filesystem = Storage::disk($disk);
        } catch (\Throwable) {
            return null;
        }

        if (! $filesystem->exists($media->storage_path)) {
            return null;
        }

        $contents = null;
        $sha = $media->sha256;

        if ($sha === null || $sha === '') {
            $contents = (string) $filesystem->get($media->storage_path);
            $sha = hash('sha256', $contents);
        }

        $size = $media->size_bytes ?: $filesystem->size($media->storage_path);

        return WhatsappSticker::query()->updateOrCreate(
            [
                'whatsapp_account_id' => $message->whatsapp_account_id,
                'sha256' => $sha,
            ],
            [
                'storage_disk' => $disk,
                'storage_path' => $media->storage_path,
                'mime_type' => $media->mime_type ?: 'image/webp',
                'filename' => $media->filename ?: basename($media->storage_path),
                'size_bytes' => $size,
                'source' => 'history',
            ],
        );
    }

    /** Varre as figurinhas já baixadas da conta e completa a biblioteca. */
    public function rememberExisting(WhatsappAccount $account): int
    {
        $media = WhatsappMedia::query()
            ->where('kind', 'sticker')
            ->where('download_status', 'done')
            ->whereNotNull('storage_path')
            ->whereHas('message', fn ($query) => $query->where('whatsapp_account_id', $account->id))
            ->with('message')
            ->get();

        $count = 0;

        foreach ($media as $item) {
            if ($this->rememberFromMedia($item) !== null) {
                $count++;
            }
        }

        return $count;
    }

    public function importImage(WhatsappAccount $account, UploadedFile $file): WhatsappSticker
    {
        $mime = strtolower((string) ($file->getMimeType() ?: ''));

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            throw ValidationException::withMessages([
                'image' => 'Use uma imagem JPG, PNG, GIF ou WebP para criar a figurinha.',
            ]);
        }

        $contents = @file_get_contents($file->getRealPath());
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if ($source === false) {
            throw ValidationException::withMessages([
                'image' => 'Não consegui ler essa imagem. Tente outro arquivo.',
            ]);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(self::MAX_DIMENSION / $width, self::MAX_DIMENSION / $height, 1);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor(self::MAX_DIMENSION, self::MAX_DIMENSION);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

        $offsetX = (int) floor((self::MAX_DIMENSION - $targetWidth) / 2);
        $offsetY = (int) floor((self::MAX_DIMENSION - $targetHeight) / 2);

        imagecopyresampled(
            $canvas,
            $source,
            $offsetX,
            $offsetY,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        ob_start();
        imagewebp($canvas, null, 90);
        $webp = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        $sha = hash('sha256', $webp);
        $disk = config('filesystems.default');
        $path = "whatsapp-stickers/{$account->id}/{$sha}.webp";

        Storage::disk($disk)->put($path, $webp);

        return WhatsappSticker::query()->updateOrCreate(
            [
                'whatsapp_account_id' => $account->id,
                'sha256' => $sha,
            ],
            [
                'storage_disk' => $disk,
                'storage_path' => $path,
                'mime_type' => 'image/webp',
                'filename' => 'figurinha.webp',
                'size_bytes' => strlen($webp),
                'source' => 'import',
            ],
        );
    }
}
