<?php

namespace App\Http\Controllers\Atendimento;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\WhatsappChat;
use App\Models\WhatsappMedia;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSticker;
use App\Services\Whatsapp\StickerLibrary;
use App\Services\Whatsapp\WahaSender;
use App\Support\WhatsappText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AtendimentoController extends Controller
{
    private const MESSAGES_PER_PAGE = 300;

    public function index(Request $request): View
    {
        $chats = $this->chatsQuery($request)->get();
        $selectedChat = $this->selectedChat($request) ?? $chats->first();

        $messages = $selectedChat ? $this->messagesFor($selectedChat) : collect();

        return view('atendimento.index', [
            'chats' => $chats,
            'selectedChat' => $selectedChat,
            'messages' => $messages,
            'latestMessageId' => $selectedChat ? $this->latestMessageId($selectedChat) : 0,
            'stores' => $request->user()->isSeller()
                ? collect()
                : Store::query()->where('code', '!=', 'MIXCELL')->orderBy('name')->get(),
            'selectedStore' => $this->storeFilter($request),
            'search' => $this->searchTerm($request),
            'chatIsExplicit' => $request->filled('chat'),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $chats = $this->chatsQuery($request)->get();

        return response()->json([
            'html' => view('atendimento.partials.chat-list', [
                'chats' => $chats,
                'selectedId' => $request->integer('selected') ?: null,
            ])->render(),
            'count' => $chats->count(),
        ]);
    }

    public function show(Request $request, WhatsappChat $chat): JsonResponse
    {
        $this->authorizeChat($request, $chat);
        $this->loadChat($chat);

        $messages = $this->messagesFor($chat);

        return response()->json([
            'chatId' => $chat->id,
            'header' => view('atendimento.partials.chat-header', ['chat' => $chat])->render(),
            'thread' => view('atendimento.partials.chat-thread', [
                'chat' => $chat,
                'messages' => $messages,
            ])->render(),
            'details' => view('atendimento.partials.chat-details', ['chat' => $chat])->render(),
            'latestMessageId' => $this->latestMessageId($chat),
            'lastDay' => $messages->last()?->sent_at?->toDateString() ?? '',
        ]);
    }

    public function messages(Request $request, WhatsappChat $chat): JsonResponse
    {
        $this->authorizeChat($request, $chat);

        $after = max(0, $request->integer('after'));

        $messages = $chat->messages()
            ->with('media')
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(self::MESSAGES_PER_PAGE)
            ->get();

        return response()->json([
            'messages' => $messages->map(fn ($message) => [
                'id' => $message->id,
                'day' => $message->sent_at->toDateString(),
                'day_label' => WhatsappText::dayLabel($message->sent_at),
                'html' => view('atendimento.partials.message', ['message' => $message, 'chat' => $chat])->render(),
            ])->values(),
            'latestMessageId' => (int) ($messages->max('id') ?? $after),
        ]);
    }

    public function storeMessage(Request $request, WhatsappChat $chat, WahaSender $sender): JsonResponse|RedirectResponse
    {
        $this->authorizeChat($request, $chat);
        $chat->loadMissing('account.store');

        $validated = $request->validate([
            'text' => ['nullable', 'string', 'max:4096'],
            'media' => ['nullable', 'file', 'max:16384'],
        ]);

        $text = trim((string) ($validated['text'] ?? ''));
        $file = $request->file('media');

        if ($text === '' && $file === null) {
            throw ValidationException::withMessages([
                'text' => 'Escreva uma mensagem ou anexe um arquivo.',
            ]);
        }

        $mimeType = null;
        $filename = null;
        $type = 'chat';

        if ($file !== null) {
            $mimeType = $file->getMimeType() ?: 'application/octet-stream';
            $filename = str_replace(['"', "\r", "\n", '/', '\\'], '_', $file->getClientOriginalName());
            $type = $this->messageTypeFor($mimeType);

            $result = $sender->sendMedia(
                $chat,
                $mimeType,
                $filename,
                base64_encode((string) file_get_contents($file->getRealPath())),
                $text !== '' ? $text : null,
            );
        } else {
            $result = $sender->sendText($chat, $text);
        }

        if (! $result['ok']) {
            $message = 'Não foi possível enviar a mensagem pelo WhatsApp. Confira a sessão e tente de novo.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], Response::HTTP_BAD_GATEWAY)
                : back()->withErrors(['text' => $message]);
        }

        $message = DB::transaction(function () use ($chat, $file, $filename, $mimeType, $result, $request, $text, $type): WhatsappMessage {
            $accountId = $chat->whatsapp_account_id;
            $externalId = $result['external_id'] ?: 'crm-out-'.Str::uuid();

            $existing = WhatsappMessage::query()
                ->where('whatsapp_account_id', $accountId)
                ->where('external_id', $externalId)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $stored = WhatsappMessage::create([
                'whatsapp_account_id' => $accountId,
                'whatsapp_chat_id' => $chat->id,
                'external_id' => $externalId,
                'direction' => 'out',
                'sender_name' => $request->user()->name,
                'sender_jid' => null,
                'sent_via' => 'crm-inbox',
                'type' => $type,
                'body' => $text,
                'sent_at' => now(),
                'source' => 'crm-inbox',
            ]);

            if ($file !== null) {
                $disk = config('filesystems.default');
                $path = $file->storeAs('whatsapp-media/'.$stored->id, $filename, $disk);

                WhatsappMedia::create([
                    'whatsapp_message_id' => $stored->id,
                    'kind' => $type,
                    'mime_type' => $mimeType,
                    'filename' => $filename,
                    'size_bytes' => $file->getSize(),
                    'storage_disk' => $disk,
                    'storage_path' => $path,
                    'download_status' => 'done',
                ]);
            }

            $chat->update(['last_message_at' => now()]);

            return $stored->loadMissing('media');
        });

        if (! $request->expectsJson()) {
            return redirect()->route('atendimento.index', ['chat' => $chat->id]);
        }

        $html = view('atendimento.partials.message', ['message' => $message, 'chat' => $chat])->render();
        $payload = [
            'id' => $message->id,
            'day' => $message->sent_at->toDateString(),
            'day_label' => WhatsappText::dayLabel($message->sent_at),
            'html' => $html,
        ];

        return response()->json([
            'message' => $payload,
            'messages' => [$payload],
            'latestMessageId' => (int) ($chat->messages()->max('id') ?? $message->id),
        ]);
    }

    public function stickers(Request $request, WhatsappChat $chat): JsonResponse
    {
        $this->authorizeChat($request, $chat);
        $chat->loadMissing('account');

        app(StickerLibrary::class)->rememberExisting($chat->account);

        $stickers = WhatsappSticker::query()
            ->where('whatsapp_account_id', $chat->whatsapp_account_id)
            ->orderByRaw('last_used_at is null')
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->limit(120)
            ->get();

        return response()->json([
            'stickers' => $stickers->map(fn (WhatsappSticker $sticker) => [
                'id' => $sticker->id,
                'url' => route('atendimento.stickers.image', $sticker),
            ])->values(),
        ]);
    }

    public function sendSticker(Request $request, WhatsappChat $chat, WahaSender $sender): JsonResponse
    {
        $this->authorizeChat($request, $chat);
        $chat->loadMissing('account.store');

        $validated = $request->validate([
            'sticker_id' => ['nullable', 'integer', 'required_without:image'],
            'image' => ['nullable', 'file', 'max:8192', 'required_without:sticker_id'],
        ]);

        if ($request->hasFile('image')) {
            $sticker = app(StickerLibrary::class)->importImage($chat->account, $request->file('image'));

            return response()->json([
                'imported' => true,
                'sticker' => [
                    'id' => $sticker->id,
                    'url' => route('atendimento.stickers.image', $sticker),
                ],
            ], Response::HTTP_CREATED);
        }

        $sticker = WhatsappSticker::query()
            ->whereKey((int) $validated['sticker_id'])
            ->where('whatsapp_account_id', $chat->whatsapp_account_id)
            ->first();

        if ($sticker === null) {
            return response()->json(['message' => 'Figurinha não encontrada nesta conta.'], Response::HTTP_NOT_FOUND);
        }

        $disk = $sticker->storage_disk ?: config('filesystems.default');

        try {
            $filesystem = Storage::disk($disk);
        } catch (\Throwable) {
            return response()->json(['message' => 'Não consegui abrir a figurinha no servidor.'], Response::HTTP_NOT_FOUND);
        }

        if (! $filesystem->exists($sticker->storage_path)) {
            return response()->json(['message' => 'O arquivo da figurinha não está mais disponível.'], Response::HTTP_NOT_FOUND);
        }

        $result = $sender->sendSticker(
            $chat,
            base64_encode((string) $filesystem->get($sticker->storage_path)),
            $sticker->filename ?: 'figurinha.webp',
        );

        if (! $result['ok']) {
            return response()->json(
                ['message' => 'Não foi possível enviar a figurinha pelo WhatsApp. Confira a sessão e tente de novo.'],
                Response::HTTP_BAD_GATEWAY,
            );
        }

        $message = DB::transaction(function () use ($chat, $sticker, $result, $request, $disk): WhatsappMessage {
            $accountId = $chat->whatsapp_account_id;
            $externalId = $result['external_id'] ?: 'crm-out-'.Str::uuid();

            $existing = WhatsappMessage::query()
                ->where('whatsapp_account_id', $accountId)
                ->where('external_id', $externalId)
                ->first();

            if ($existing !== null) {
                return $existing->loadMissing('media');
            }

            $stored = WhatsappMessage::create([
                'whatsapp_account_id' => $accountId,
                'whatsapp_chat_id' => $chat->id,
                'external_id' => $externalId,
                'direction' => 'out',
                'sender_name' => $request->user()->name,
                'sender_jid' => null,
                'sent_via' => 'crm-inbox',
                'type' => 'sticker',
                'body' => '',
                'sent_at' => now(),
                'source' => 'crm-inbox',
            ]);

            WhatsappMedia::create([
                'whatsapp_message_id' => $stored->id,
                'kind' => 'sticker',
                'mime_type' => $sticker->mime_type ?: 'image/webp',
                'filename' => $sticker->filename ?: 'figurinha.webp',
                'size_bytes' => $sticker->size_bytes,
                'sha256' => $sticker->sha256,
                'storage_disk' => $disk,
                'storage_path' => $sticker->storage_path,
                'download_status' => 'done',
            ]);

            $sticker->update(['last_used_at' => now()]);
            $chat->update(['last_message_at' => now()]);

            return $stored->loadMissing('media');
        });

        $payload = [
            'id' => $message->id,
            'day' => $message->sent_at->toDateString(),
            'day_label' => WhatsappText::dayLabel($message->sent_at),
            'html' => view('atendimento.partials.message', ['message' => $message, 'chat' => $chat])->render(),
        ];

        return response()->json([
            'message' => $payload,
            'messages' => [$payload],
            'latestMessageId' => (int) ($chat->messages()->max('id') ?? $message->id),
        ]);
    }

    public function stickerImage(Request $request, WhatsappSticker $sticker): StreamedResponse
    {
        $sticker->loadMissing('account');

        $user = $request->user();

        if ($user->isSeller() && ($user->store_id === null || $sticker->account->store_id !== $user->store_id)) {
            abort(Response::HTTP_FORBIDDEN, 'Essa figurinha não é da sua loja.');
        }

        $disk = $sticker->storage_disk ?: config('filesystems.default');

        try {
            $filesystem = Storage::disk($disk);
        } catch (\Throwable) {
            abort(Response::HTTP_NOT_FOUND);
        }

        abort_unless($filesystem->exists($sticker->storage_path), Response::HTTP_NOT_FOUND);

        return $filesystem->response($sticker->storage_path, $sticker->filename ?: 'figurinha.webp', [
            'Content-Type' => $sticker->mime_type ?: 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function messageTypeFor(string $mimeType): string
    {
        $mimeType = strtolower(trim(explode(';', $mimeType)[0]));

        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        if (str_starts_with($mimeType, 'audio/')) {
            return 'audio';
        }

        return 'document';
    }

    public function avatar(Request $request, WhatsappChat $chat): StreamedResponse
    {
        $this->authorizeChat($request, $chat);

        abort_unless($chat->avatar_path !== null && $chat->avatar_path !== '', Response::HTTP_NOT_FOUND);

        $disk = $chat->avatar_disk ?: config('filesystems.default');

        try {
            $filesystem = Storage::disk($disk);
        } catch (\Throwable) {
            abort(Response::HTTP_NOT_FOUND);
        }

        abort_unless($filesystem->exists($chat->avatar_path), Response::HTTP_NOT_FOUND);

        $extension = pathinfo($chat->avatar_path, PATHINFO_EXTENSION) ?: 'jpg';
        $mimeType = $filesystem->mimeType($chat->avatar_path);

        if (! is_string($mimeType) || ! str_starts_with($mimeType, 'image/')) {
            $mimeType = 'image/jpeg';
        }

        return $filesystem->response($chat->avatar_path, 'avatar.'.$extension, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function media(Request $request, WhatsappMedia $media): StreamedResponse
    {
        $media->loadMissing('message.chat.account');

        $chat = $media->message?->chat;

        abort_unless($chat !== null, Response::HTTP_NOT_FOUND);

        $this->authorizeChat($request, $chat);

        abort_unless($media->storage_path !== null && $media->storage_path !== '', Response::HTTP_NOT_FOUND);

        $disk = $media->storage_disk ?: config('filesystems.default');

        try {
            $filesystem = Storage::disk($disk);
        } catch (\Throwable) {
            abort(Response::HTTP_NOT_FOUND);
        }

        abort_unless($filesystem->exists($media->storage_path), Response::HTTP_NOT_FOUND);

        $filename = str_replace(['"', "\r", "\n"], '', $media->filename ?: basename($media->storage_path));

        return $filesystem->response($media->storage_path, $filename, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return Builder<WhatsappChat> */
    private function baseQuery(Request $request): Builder
    {
        $user = $request->user();

        $query = WhatsappChat::query()
            ->where('ignored', false)
            ->with(['account.store', 'latestMessage', 'lead.customer', 'lead.followups']);

        if ($user->isSeller()) {
            if ($user->store_id === null) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereHas('account', fn (Builder $account) => $account->where('store_id', $user->store_id));
        }

        $storeId = $this->storeFilter($request);

        return $query->when($storeId !== null, fn (Builder $query) => $query
            ->whereHas('account', fn (Builder $account) => $account->where('store_id', $storeId)));
    }

    /** @return Builder<WhatsappChat> */
    private function chatsQuery(Request $request): Builder
    {
        $search = $this->searchTerm($request);

        return $this->baseQuery($request)
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $query->whereLike('display_name', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%")
                    ->orWhereHas('messages', fn (Builder $messages) => $messages->whereLike('body', "%{$search}%"));
            }))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(200);
    }

    private function selectedChat(Request $request): ?WhatsappChat
    {
        if (! $request->filled('chat')) {
            return null;
        }

        $chat = $this->baseQuery($request)->whereKey($request->integer('chat'))->first();

        abort_if($chat === null, Response::HTTP_NOT_FOUND);

        return $this->loadChat($chat);
    }

    private function loadChat(WhatsappChat $chat): WhatsappChat
    {
        return $chat->load(['account.store', 'latestMessage', 'lead.customer', 'lead.followups']);
    }

    private function messagesFor(WhatsappChat $chat): Collection
    {
        return $chat->messages()
            ->with('media')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit(self::MESSAGES_PER_PAGE)
            ->get()
            ->reverse()
            ->values();
    }

    private function latestMessageId(WhatsappChat $chat): int
    {
        return (int) $chat->messages()->max('id');
    }

    private function authorizeChat(Request $request, WhatsappChat $chat): void
    {
        $user = $request->user();

        abort_if($chat->ignored, Response::HTTP_NOT_FOUND);

        $chat->loadMissing('account');

        if ($user->isSeller() && ($user->store_id === null || $chat->account->store_id !== $user->store_id)) {
            abort(Response::HTTP_FORBIDDEN, 'Essa conversa não é da sua loja.');
        }
    }

    private function storeFilter(Request $request): ?int
    {
        if ($request->user()->isSeller()) {
            return $request->user()->store_id;
        }

        $storeId = $request->query('store');

        return is_numeric($storeId) ? (int) $storeId : null;
    }

    private function searchTerm(Request $request): string
    {
        return trim((string) $request->query('q'));
    }
}
