@extends('layouts.app')

@section('title', 'Ofertas')

@section('header-actions')
    <a href="{{ route('painel.index') }}" class="btn btn-ghost btn-sm">&larr; Leads</a>
    <a href="{{ route('painel.instagram') }}" class="btn btn-ghost btn-sm">📸 Instagram</a>
@endsection

@section('content')
<x-page-header eyebrow="Instagram" title="Ofertas"
    subtitle="O preço de uma oferta só vale depois que quem pode decidir confirma. Mensagens e orçamentos usam só ofertas ativas e dentro da validade."
    class="mb-7" />

@if (session('status')) <div class="surface mb-4 border-success/40 px-4 py-3 text-sm">{{ session('status') }}</div> @endif
@if (session('error') || $errors->any())
    <div class="surface mb-4 border-danger/40 px-4 py-3 text-sm">{{ session('error') ?? $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('painel.ofertas.store') }}" class="surface mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
    @csrf
    <select name="store_id" class="select" required>
        @foreach ($stores as $store) <option value="{{ $store->id }}">{{ $store->code }}</option> @endforeach
    </select>
    <input name="product_name" class="input" placeholder="Produto (ex.: iPhone 16 Pro Max)" required maxlength="120">
    <input name="storage" class="input" placeholder="Memória (ex.: 256 GB)" maxlength="32">
    <input name="price" class="input" placeholder="Preço R$ (ex.: 5299)" inputmode="decimal" required>
    <input name="compare_at" class="input" placeholder='"De" R$ (opcional)' inputmode="decimal">
    <input name="installment_count" class="input" placeholder="Parcelas (opcional)" inputmode="numeric">
    <input name="installment_value" class="input" placeholder="Valor da parcela R$ (opcional)" inputmode="decimal">
    <select name="stock_status" class="select">
        <option value="unknown">Estoque não confirmado</option>
        <option value="in_stock">Em estoque</option>
        <option value="low">Poucas unidades</option>
        <option value="out_of_stock">Esgotado</option>
    </select>
    <input name="ends_at" type="datetime-local" class="input" title="Validade (opcional)">
    <input name="notes" class="input sm:col-span-2" placeholder="Observação (opcional)" maxlength="500">
    <button class="btn btn-accent sm:col-span-2 lg:col-span-1">Criar como rascunho</button>
</form>

<div class="space-y-3">
    @forelse ($offers as $offer)
        <div class="surface p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge badge-accent">{{ $offer->store->code }}</span>
                    <span class="font-display text-lg font-semibold">{{ $offer->title() }}</span>
                    <span class="font-semibold">{{ \App\Models\StoreOffer::money($offer->price_cents) }}</span>
                    @if ($offer->compare_at_cents) <span class="text-xs text-muted line-through">{{ \App\Models\StoreOffer::money($offer->compare_at_cents) }}</span> @endif
                    <span class="badge {{ $offer->isUsable() ? 'badge-go' : 'badge-warm' }}">
                        {{ $offer->isUsable() ? 'ativa' : ($offer->status === 'active' ? 'vencida' : ($offer->status === 'paused' ? 'pausada' : 'rascunho')) }}
                    </span>
                </div>
                @if ($canDecide)
                    <div class="flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('painel.ofertas.price', $offer) }}" class="flex gap-1">
                            @csrf
                            <input name="price" class="input w-28 py-1" placeholder="Novo preço" inputmode="decimal">
                            <button class="btn btn-ghost btn-sm">Mudar preço</button>
                        </form>
                        @if (! $offer->isUsable())
                            <form method="POST" action="{{ route('painel.ofertas.confirm', $offer) }}">@csrf
                                <button class="btn btn-sm border-success/40 bg-success/10 text-success">Confirmar preço</button></form>
                        @endif
                        @if ($offer->status !== 'paused')
                            <form method="POST" action="{{ route('painel.ofertas.pause', $offer) }}">@csrf
                                <button class="btn btn-ghost btn-sm">Pausar</button></form>
                        @endif
                    </div>
                @endif
            </div>
            <p class="mt-2 text-xs text-muted">
                @if ($offer->installment_count && $offer->installment_cents) até {{ $offer->installment_count }}x de {{ \App\Models\StoreOffer::money($offer->installment_cents) }} · @endif
                estoque: {{ ['unknown' => 'não confirmado', 'in_stock' => 'em estoque', 'low' => 'poucas unidades', 'out_of_stock' => 'esgotado'][$offer->stock_status] ?? $offer->stock_status }}
                @if ($offer->ends_at) · vale até {{ $offer->ends_at->format('d/m/Y H:i') }} @endif
                @if ($offer->confirmed_at) · confirmada em {{ $offer->confirmed_at->format('d/m H:i') }} @else · ainda não confirmada @endif
                · {{ $offer->history->count() }} {{ $offer->history->count() === 1 ? 'registro' : 'registros' }} de preço
            </p>
        </div>
    @empty
        <div class="surface border-dashed px-6 py-12 text-center text-sm text-muted">Nenhuma oferta ainda. Crie a primeira acima.</div>
    @endforelse
</div>
@endsection
