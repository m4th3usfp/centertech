<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreOffer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(StoreOfferPriceHistory::class);
    }

    /** Oferta que pode ser usada em mensagem: confirmada por uma pessoa e dentro da validade. */
    public function isUsable(): bool
    {
        return $this->status === 'active'
            && $this->confirmed_by !== null
            && $this->price_cents > 0
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public static function money(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    /** Ex.: "iPhone 16 Pro Max 256 GB". */
    public function title(): string
    {
        return trim($this->product_name.' '.($this->storage ?? ''));
    }
}
