@php
    $isOut = $message->direction === 'out';
    $media = $message->media->first();
    $hasFile = $media !== null && $media->download_status === 'done' && filled($media->storage_path);
    $mediaUrl = $hasFile ? route('atendimento.media', $media) : null;
    $body = trim((string) $message->body);
    $type = $message->type;
    $isImage = in_array($type, ['image', 'sticker'], true);
    $isAudio = in_array($type, ['audio', 'ptt'], true);
    $isVideo = $type === 'video';
    $isDocument = $type === 'document';
    $typeLabel = \App\Support\WhatsappText::typeLabel($type);
    $filename = $media?->filename ?: 'Documento';
    $sender = trim((string) $message->sender_name);
    $showSender = ($chat?->isGroup() ?? false) && ! $isOut && $sender !== '';
@endphp

<div class="inbox-message {{ $isOut ? 'is-out' : 'is-in' }}"
    data-message-id="{{ $message->id }}"
    data-day="{{ $message->sent_at->toDateString() }}">
    <div class="inbox-bubble">
        @if ($showSender)
            <div class="inbox-message-sender">{{ $sender }}</div>
        @endif

        @if ($isImage)
            @if ($hasFile)
                <a href="{{ $mediaUrl }}" target="_blank" rel="noopener noreferrer" class="block">
                    <img src="{{ $mediaUrl }}" alt="Imagem recebida"
                        class="rounded-xl object-cover {{ $type === 'sticker' ? 'max-h-40 max-w-40' : 'max-h-80 w-full max-w-sm' }}"
                        loading="lazy">
                </a>
            @else
                <div class="inbox-media-placeholder">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 4.5-4.5 3 3L14 12l6 6M4 5h16v14H4V5Z" />
                    </svg>
                    <span>{{ $media?->download_status === 'pending' ? 'Imagem sendo baixada' : 'Imagem indisponível' }}</span>
                </div>
            @endif
        @elseif ($isAudio)
            @if ($hasFile)
                <audio controls preload="metadata" class="w-full max-w-xs" src="{{ $mediaUrl }}"></audio>
            @else
                <div class="inbox-media-placeholder">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 18V6l10-2v12M9 18a3 3 0 1 1-3-3h3m10 1a3 3 0 1 1-3-3h3" />
                    </svg>
                    <span>{{ $media?->download_status === 'pending' ? 'Áudio sendo baixado' : 'Áudio indisponível' }}</span>
                </div>
            @endif
        @elseif ($isVideo)
            @if ($hasFile)
                <video controls preload="metadata" class="max-h-80 w-full max-w-sm rounded-xl" src="{{ $mediaUrl }}"></video>
            @else
                <div class="inbox-media-placeholder">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m10 8 6 4-6 4V8ZM4 5h16v14H4V5Z" />
                    </svg>
                    <span>{{ $media?->download_status === 'pending' ? 'Vídeo sendo baixado' : 'Vídeo indisponível' }}</span>
                </div>
            @endif
        @elseif ($isDocument)
            @if ($hasFile)
                <a href="{{ $mediaUrl }}" target="_blank" rel="noopener noreferrer" class="inbox-file">
                    <span class="inbox-file-icon">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7V3Zm7 0v6h5M10 13h6m-6 4h4" />
                        </svg>
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-xs font-semibold">{{ $filename }}</span>
                        <span class="block text-[0.65rem] opacity-70">{{ $typeLabel }}</span>
                    </span>
                </a>
            @else
                <div class="inbox-media-placeholder">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7V3Zm7 0v6h5" />
                    </svg>
                    <span>{{ $media?->download_status === 'pending' ? 'Documento sendo baixado' : 'Documento indisponível' }}</span>
                </div>
            @endif
        @endif

        @if ($body !== '')
            <div class="inbox-message-text {{ $isImage || $isAudio || $isVideo ? 'mt-2' : '' }}">
                {!! \App\Support\WhatsappText::html($message->body) !!}
            </div>
        @elseif (! $isImage && ! $isAudio && ! $isVideo && ! $isDocument)
            <div class="inbox-media-placeholder">
                <span>{{ $typeLabel }}</span>
            </div>
        @endif

        <div class="inbox-message-meta">
            <time datetime="{{ $message->sent_at->toIso8601String() }}">{{ $message->sent_at->format('H:i') }}</time>

            @if ($isOut)
                <span class="inbox-message-check" title="Mensagem registrada" aria-label="Mensagem registrada">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                    </svg>
                </span>
            @endif
        </div>
    </div>
</div>
