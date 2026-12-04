<?php

namespace App\Models;

use Database\Factories\ShopifyInstallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopifyInstall extends Model
{
    /** @use HasFactory<ShopifyInstallFactory> */
    use HasFactory;

    protected $fillable = [
        'shop_domain',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'scopes',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    public function accessTokenNeedsRefresh(): bool
    {
        return $this->refresh_token !== null
            && $this->access_token_expires_at !== null
            && $this->access_token_expires_at->subMinutes(5)->isPast();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
        ];
    }
}
