<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadLinkCode extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(StoreOffer::class, 'store_offer_id');
    }

    public function interest(): BelongsTo
    {
        return $this->belongsTo(InstagramInterest::class, 'instagram_interest_id');
    }
}
