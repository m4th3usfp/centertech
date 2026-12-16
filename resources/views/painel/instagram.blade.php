@extends('layouts.app')

@section('title', 'Instagram')

@section('header-actions')
    <a href="{{ route('painel.index') }}" class="btn btn-ghost btn-sm">&larr; Leads</a>
    <a href="{{ route('painel.ofertas') }}" class="btn btn-ghost btn-sm">🏷️ Ofertas</a>
@endsection

@section('content')
<x-page-header eyebrow="Instagram" title="Interessados"
    subtitle="Quem comentou ou curtiu nos posts das lojas. O sistema só sugere a abordagem: você revisa, aprova, copia e envia pelo Instagram. Nada é enviado sozinho."
    class="mb-7" />

@if (session('status')) <div class="surface mb-4 border-success/40 px-4 py-3 text-sm">{{ session('status') }}</div> @endif
@if (session('error') || $errors->any())
    <div class="surface mb-4 border-danger/40 px-4 py-3 text-sm">{{ session('error') ?? $errors->first() }}</div>
@endif

<div class="surface mb-6 flex flex-wrap items-center justify-between gap-3 p-4">
    <div class="text-sm text-muted">
        @if ($syncStores->isNotEmpty())
            Graph API configurada para: <strong class="text-ink">{{ $syncStores->pluck('code')->implode(', ') }}</strong>.
            A leitura traz comentários, curtidas e métricas agregadas (a API não lista quem apenas visualizou).
        @else
            Leitura automática desligada (Graph API não configurada). Adicione os interessados manualmente abaixo
            ou preencha as credenciais das contas Business/Creator no servidor.
        @endif
    </div>
    <form method="POST" action="{{ route('painel.instagram.sync') }}">@csrf
        <button class="btn btn-ghost btn-sm">Sincronizar Instagram</button>
    </form>
</div>

<details class="surface mb-6 p-4">
    <summary class="cursor-pointer text-sm font-semibold">Adicionar interessado manualmente</summary>
    <form method="POST" action="{{ route('painel.instagram.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @csrf
        <select name="store_id" class="select" required>
            @foreach ($stores as $store) <option value="{{ $store->id }}">{{ $store->code }}</option> @endforeach
        </select>
        <select name="store_offer_id" class="select">
            <option value="">Oferta do post (escolha uma ativa)</option>
            @foreach ($offers as $offer) <option value="{{ $offer->id }}">{{ $offer->store->code }} · {{ $offer->title() }} · {{ \App\Models\StoreOffer::money($offer->price_cents) }}</option> @endforeach
        </select>
        <input name="username" class="input" placeholder="@ de quem comentou" required maxlength="64">
        <input name="comment_text" class="input sm:col-span-2" placeholder="O que a pessoa escreveu" maxlength="1000">
        <input name="post_url" class="input" placeholder="Link do post (opcional)" maxlength="500">
        <button class="btn btn-accent">Adicionar interessado</button>
    </form>
</details>

<div class="space-y-3">
    @forelse ($interests as $interest)
        <div class="surface p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge badge-accent">{{ $interest->store->code }}</span>
                    @if ($interest->kind === 'like')
                        <span class="badge badge-info">curtiu</span>
                    @else
                        <span class="badge badge-info">comentou</span>
                    @endif
                    <span class="font-display text-lg font-semibold">&#64;{{ $interest->username }}</span>
                    <span class="badge badge-info">{{ ['new' => 'novo', 'draft_ready' => 'sugestão pronta', 'approved' => 'aprovada', 'sent_manual' => 'enviada', 'contacted' => 'chamou no WhatsApp'][$interest->status] ?? $interest->status }}</span>
                    @if ($interest->offer) <span class="text-xs text-muted">{{ $interest->offer->title() }}</span> @endif
                </div>
                <span class="text-xs text-muted">{{ ($interest->occurred_at ?? $interest->created_at)->format('d/m H:i') }}</span>
            </div>

            @if ($interest->post)
                <div class="mt-3 rounded-xl border border-line bg-surface-2 px-3 py-2 text-xs text-muted">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span>Post: {{ $interest->post->media_type ?: 'Instagram' }}</span>
                        @if ($interest->post->posted_at) <span>{{ $interest->post->posted_at->format('d/m/Y H:i') }}</span> @endif
                        <span>{{ number_format($interest->post->like_count, 0, ',', '.') }} curtidas · {{ number_format($interest->post->comments_count, 0, ',', '.') }} comentários</span>
                        @if (! is_null($interest->post->reach)) <span>{{ number_format($interest->post->reach, 0, ',', '.') }} de alcance</span> @endif
                        @if (! is_null($interest->post->views)) <span>{{ number_format($interest->post->views, 0, ',', '.') }} visualizações</span> @endif
                        @if ($interest->post->permalink)
                            <a href="{{ $interest->post->permalink }}" target="_blank" rel="noopener" class="text-accent underline">Ver post</a>
                        @endif
                    </div>
                    @if ($interest->post->caption)
                        <p class="mt-1 line-clamp-2 text-ink/70">“{{ \Illuminate\Support\Str::limit($interest->post->caption, 180) }}”</p>
                    @endif
                </div>
            @elseif ($interest->post_url)
                <a href="{{ $interest->post_url }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs text-accent underline">Ver post</a>
            @endif

            @if ($interest->comment_text)
                <p class="mt-3 break-words rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm">“{{ $interest->comment_text }}”</p>
            @endif

            @if ($interest->profile_note)
                <p class="mt-2 text-xs text-muted">Observação: {{ $interest->profile_note }}</p>
            @endif

            @if ($interest->suggested_message)
                <pre class="mt-3 whitespace-pre-wrap break-words rounded-xl border border-accent/30 bg-accent-soft px-3 py-2.5 text-sm font-sans" id="msg-{{ $interest->id }}">{{ $interest->suggested_message }}</pre>
                <p class="mt-1 text-xs text-muted">Sugestão por {{ str_starts_with((string) $interest->suggested_by, 'rules') ? 'modelo' : 'IA' }} — revise antes de enviar.</p>
            @endif

            @if (! in_array($interest->status, ['sent_manual', 'contacted'], true))
                <details class="mt-3">
                    <summary class="cursor-pointer text-xs text-muted">Oferta e observação da pessoa</summary>
                    <form method="POST" action="{{ route('painel.instagram.update', $interest) }}" class="mt-2 grid gap-2 sm:grid-cols-2">
                        @csrf
                        <select name="store_offer_id" class="select">
                            <option value="">Sem oferta definida</option>
                            @foreach ($offers->where('store_id', $interest->store_id) as $offer)
                                <option value="{{ $offer->id }}" @selected($interest->store_offer_id === $offer->id)>{{ $offer->title() }} · {{ \App\Models\StoreOffer::money($offer->price_cents) }}</option>
                            @endforeach
                        </select>
                        <input name="profile_note" class="input" maxlength="300" value="{{ $interest->profile_note }}"
                            placeholder="Frase curta (ex.: Vi que você curte fotografia)">
                        <button class="btn btn-ghost btn-sm sm:col-span-2 sm:justify-self-start">Salvar</button>
                    </form>
                </details>
            @endif

            <div class="mt-3 flex flex-wrap gap-2">
                @if (in_array($interest->status, ['new', 'draft_ready'], true))
                    <form method="POST" action="{{ route('painel.instagram.suggest', $interest) }}">@csrf
                        <button class="btn btn-ghost btn-sm">{{ $interest->suggested_message ? 'Trocar sugestão' : 'Gerar sugestão' }}</button></form>
                @endif
                @if ($interest->status === 'draft_ready' && $canDecide)
                    <form method="POST" action="{{ route('painel.instagram.approve', $interest) }}">@csrf
                        <button class="btn btn-sm border-info/40 bg-info/10 text-info">Aprovar</button></form>
                @endif
                @if ($interest->status === 'approved')
                    <button type="button" class="btn btn-sm border-success/40 bg-success/10 text-success"
                        onclick="navigator.clipboard.writeText(document.getElementById('msg-{{ $interest->id }}').innerText).then(() => { this.textContent = 'Copiado!'; })">Copiar texto</button>
                    <form method="POST" action="{{ route('painel.instagram.sent', $interest) }}">@csrf
                        <button class="btn btn-ghost btn-sm">Já enviei</button></form>
                @endif
                @if ($interest->status !== 'contacted')
                    <form method="POST" action="{{ route('painel.instagram.dismiss', $interest) }}">@csrf
                        <button class="btn btn-ghost btn-sm">Descartar</button></form>
                @endif
            </div>
        </div>
    @empty
        <div class="surface border-dashed px-6 py-12 text-center text-sm text-muted">Ninguém na fila. Sincronize o Instagram ou adicione quem comentou acima.</div>
    @endforelse
</div>
@endsection
