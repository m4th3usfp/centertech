<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $guarded = [];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isSeller(): bool
    {
        return $this->role === 'seller';
    }

    /**
     * Dono/master sempre pode decidir (aprovar, separar, marcar vendido/perdido),
     * independente do toggle por pessoa. O toggle continua valendo pros demais papéis.
     */
    public function canDecide(): bool
    {
        return $this->role === 'owner' || (bool) $this->can_decide;
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'owner_slot' => 'integer',
            'can_decide' => 'boolean',
        ];
    }
}
