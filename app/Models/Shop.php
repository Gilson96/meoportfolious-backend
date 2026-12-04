<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Shop extends Model
{
    public $timestamps = false;

    protected $fillable = ['config'];

    public function items(): HasMany
    {

        return $this->hasMany(Item::class);
    }

    public function shopSessions(): HasMany
    {
        return $this->hasMany(ShopSession::class);
    }

    public function shopifyInstall(): HasOne
    {
        return $this->hasOne(ShopifyInstall::class);
    }

    /**
     * The Shopify install this shop sells through: its own, or the one of the store named in
     * `config.shopify_domain` when several game shops share one Shopify store.
     */
    public function resolveShopifyInstall(): ?ShopifyInstall
    {
        $domain = $this->config['shopify_domain'] ?? null;

        return $this->shopifyInstall()->first()
            ?? ($domain === null ? null : ShopifyInstall::query()->where('shop_domain', $domain)->first());
    }

    protected function casts(): array
    {
        return [
            'config' => 'array',
        ];
    }
}
