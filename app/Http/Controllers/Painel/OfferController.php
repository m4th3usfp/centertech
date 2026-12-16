<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Services\Instagram\OfferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class OfferController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $stores = $this->stores($request);

        return view('painel.ofertas', [
            'stores' => $stores,
            'offers' => StoreOffer::query()->with(['store', 'history'])->whereIn('store_id', $stores->pluck('id'))->latest()->get(),
            'canDecide' => $user->canDecide(),
        ]);
    }

    public function store(Request $request, OfferService $offers): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'in:'.$this->stores($request)->pluck('id')->implode(',')],
            'product_name' => ['required', 'string', 'max:120'],
            'storage' => ['nullable', 'string', 'max:32'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'compare_at' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'installment_count' => ['nullable', 'integer', 'min:2', 'max:24', 'required_with:installment_value'],
            'installment_value' => ['nullable', 'numeric', 'min:1', 'max:100000', 'required_with:installment_count'],
            'stock_status' => ['required', 'in:unknown,in_stock,low,out_of_stock'],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $offers->create($request->user(), [
            'store_id' => $data['store_id'],
            'product_name' => $data['product_name'],
            'storage' => $data['storage'] ?? null,
            'price_cents' => (int) round($data['price'] * 100),
            'compare_at_cents' => isset($data['compare_at']) ? (int) round($data['compare_at'] * 100) : null,
            'installment_count' => $data['installment_count'] ?? null,
            'installment_cents' => isset($data['installment_value']) ? (int) round($data['installment_value'] * 100) : null,
            'stock_status' => $data['stock_status'],
            'ends_at' => $data['ends_at'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('status', 'Oferta criada como rascunho. Quem pode decidir precisa confirmar o preço.');
    }

    public function price(Request $request, StoreOffer $offer, OfferService $offers): RedirectResponse
    {
        $this->authorizeOffer($request, $offer);
        $data = $request->validate(['price' => ['required', 'numeric', 'min:1', 'max:100000']]);

        $offers->changePrice($request->user(), $offer, (int) round($data['price'] * 100));

        return back()->with('status', 'Preço alterado. A oferta voltou para rascunho até ser confirmada de novo.');
    }

    public function confirm(Request $request, StoreOffer $offer, OfferService $offers): RedirectResponse
    {
        $this->authorizeOffer($request, $offer);

        try {
            $offers->confirm($request->user(), $offer);
        } catch (InvalidArgumentException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('status', 'Oferta confirmada: já pode ser usada nas sugestões.');
    }

    public function pause(Request $request, StoreOffer $offer, OfferService $offers): RedirectResponse
    {
        $this->authorizeOffer($request, $offer);
        $offers->pause($offer);

        return back()->with('status', 'Oferta pausada.');
    }

    private function stores(Request $request)
    {
        $user = $request->user();

        return Store::query()
            ->where('code', '!=', 'MIXCELL')
            ->when($user->isSeller(), fn ($q) => $q->where('id', $user->store_id))
            ->orderBy('name')
            ->get();
    }

    private function authorizeOffer(Request $request, StoreOffer $offer): void
    {
        $user = $request->user();

        if (! $user->canDecide() || ($user->isSeller() && $offer->store_id !== $user->store_id)) {
            abort(403, 'Você não pode alterar essa oferta.');
        }
    }
}
