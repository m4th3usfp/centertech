<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AfterSaleContact extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'approved_at' => 'datetime',
            'first_sent_at' => 'datetime',
            'followup_sent_at' => 'datetime',
            'replied_at' => 'datetime',
            'sent_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(WhatsappChat::class, 'whatsapp_chat_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
