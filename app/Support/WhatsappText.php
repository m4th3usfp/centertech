<?php

namespace App\Support;

use Carbon\CarbonInterface;

class WhatsappText
{
    /**
     * Texto de mensagem já escapado, com quebras de linha e links clicáveis.
     * O escape vem antes de qualquer HTML para não abrir espaço para XSS.
     */
    public static function html(?string $body): string
    {
        $escaped = e((string) $body);

        $escaped = preg_replace(
            '~https?://[^\s<]+~i',
            '<a href="$0" target="_blank" rel="noopener noreferrer" class="underline decoration-accent/60 underline-offset-2 hover:text-accent-strong">$0</a>',
            $escaped,
        ) ?? $escaped;

        return nl2br($escaped, false);
    }

    public static function dayLabel(CarbonInterface $date): string
    {
        if ($date->isToday()) {
            return 'Hoje';
        }

        if ($date->isYesterday()) {
            return 'Ontem';
        }

        return $date->format('d/m/Y');
    }

    public static function typeLabel(?string $type): string
    {
        return match ($type) {
            'image' => 'Imagem',
            'sticker' => 'Figurinha',
            'audio', 'ptt' => 'Áudio',
            'video' => 'Vídeo',
            'document' => 'Documento',
            'location' => 'Localização',
            'contact', 'vcard' => 'Contato',
            'poll' => 'Enquete',
            default => 'Mensagem',
        };
    }
}
