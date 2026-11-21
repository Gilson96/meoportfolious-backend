<?php

namespace App\Models;

use Database\Factories\BigCommerceInstallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BigCommerceInstall extends Model
{
    /** @use HasFactory<BigCommerceInstallFactory> */
    use HasFactory;

    protected $table = 'bigcommerce_installs';

    protected $fillable = ['store_hash', 'access_token', 'scopes'];

    protected $hidden = ['access_token'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
        ];
    }

    // bigcommerce doesn't give store domain
    // only ID
    public function storeUrl(): string
    {
        return 'https://store-'.$this->store_hash.'.mybigcommerce.com/';
    }
}
