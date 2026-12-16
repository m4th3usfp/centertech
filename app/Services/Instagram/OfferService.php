<?php

namespace App\Services\Instagram;

use App\Models\StoreOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Único lugar que cria, confirma e pausa ofertas. O preço de uma oferta nunca muda em silêncio:
 * toda alteração vai para store_offer_price_history com quem fez.
 */
class OfferService
{
    /** @param  array<string, mixed>  $data */
    public function create(User $user, array $data): StoreOffer
    {
        $offer = StoreOffer::create([...$data, 'status' => 'draft']);

        $offer->history()->create(['old_price_cents' => null, 'new_price_cents' => $offer->price_cents, 'changed_by' => $user->id]);

        return $offer;
    }

    /** Muda o preço de uma oferta: ela volta para rascunho e precisa ser confirmada de novo. */
    public function changePrice(User $user, StoreOffer $offer, int $newPriceCents): void
    {
        if ($newPriceCents === $offer->price_cents) {
            return;
        }

        $offer->history()->create(['old_price_cents' => $offer->price_cents, 'new_price_cents' => $newPriceCents, 'changed_by' => $user->id]);
        $offer->update(['price_cents' => $newPriceCents, 'status' => 'draft', 'confirmed_by' => null, 'confirmed_at' => null]);
    }

    /** Só quem pode decidir confirma o preço. */
    public function confirm(User $user, StoreOffer $offer): void
    {
        if (! $user->canDecide()) {
            throw new InvalidArgumentException('Você não tem permissão para confirmar preços.');
        }

        if ($offer->price_cents <= 0) {
            throw new InvalidArgumentException('A oferta precisa de um preço.');
        }

        $offer->update(['status' => 'active', 'confirmed_by' => $user->id, 'confirmed_at' => CarbonImmutable::now()]);
    }

    public function pause(StoreOffer $offer): void
    {
        $offer->update(['status' => 'paused']);
    }

    /** A oferta só entra em mensagem se estiver ativa, confirmada e dentro da validade. */
    public function usable(?StoreOffer $offer): ?StoreOffer
    {
        return $offer !== null && $offer->isUsable() ? $offer : null;
    }
}
