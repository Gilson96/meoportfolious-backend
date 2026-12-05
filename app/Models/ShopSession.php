<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopSession extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['game_session_id', 'shop_id', 'created_at', 'closed_at', 'expires_at', 'external_cart_id'];

    public function gameSession(): BelongsTo
    {

        return $this->belongsTo(GameSession::class);
    }

    public function shop(): BelongsTo
    {

        return $this->belongsTo(Shop::class);
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'closed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function hasExpired(): bool
    {
        return $this->closed_at !== null || $this->expires_at?->isPast() === true;
    }

    /**
     * The secret the store page sends with a purchase, so knowing the session id alone is not enough to spend credits.
     */
    public function purchaseToken(): string
    {
        return hash_hmac('sha256', 'shop-session-purchase:'.$this->id, (string) config('app.key'));
    }

    public function hasValidPurchaseToken(mixed $token): bool
    {
        return is_string($token) && hash_equals($this->purchaseToken(), $token);
    }
}
