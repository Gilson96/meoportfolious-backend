<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WooCommerceInstall extends Model
{
    protected $table = 'woo_commerce_installs';

    protected $fillable = ['store_url', 'connect_nonce', 'consumer_key', 'consumer_secret', 'webhook_secret'];

    protected $hidden = ['consumer_key', 'consumer_secret', 'webhook_secret'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public static function normaliseUrl(string $url): string
    {
        return rtrim(strtolower($url), '/');
    }

    protected function casts(): array
    {
        return [
            'consumer_key' => 'encrypted',
            'consumer_secret' => 'encrypted',
            'webhook_secret' => 'encrypted',
        ];
    }
}
