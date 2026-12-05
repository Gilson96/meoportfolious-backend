<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameSession extends Model
{
    use HasUuids;

    public const INITIAL_CREDITS = 1000;

    protected $fillable = ['credits', 'expires_at', 'equipped_item_id', 'equipped_pet_id'];

    public function shopSessions(): HasMany
    {
        return $this->hasMany(ShopSession::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function inventory(): BelongsToMany
    {
        // Oldest first, so the newest purchase is always last: the game equips the last inventory entry.
        return $this->belongsToMany(Item::class, 'game_session_items')
            ->withTimestamps()
            ->orderBy('game_session_items.created_at')
            ->orderBy('items.id');
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function hasExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function deductCredits(int $credits): void
    {
        $this->decrement('credits', $credits);
    }
}
