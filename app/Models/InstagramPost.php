<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstagramPost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'insights_checked_at' => 'datetime',
            'synced_at' => 'datetime',
            'like_count' => 'integer',
            'comments_count' => 'integer',
            'reach' => 'integer',
            'views' => 'integer',
            'saved' => 'integer',
            'shares' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function interests(): HasMany
    {
        return $this->hasMany(InstagramInterest::class);
    }
}
