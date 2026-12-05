<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopInfo extends Model
{
    public $timestamps = false;

    protected $fillable = ['sprite_key', 'title', 'tagline', 'pitch', 'built', 'skills'];

    /**
     * @return array{built: 'array', skills: 'array'}
     */
    protected function casts(): array
    {
        return [
            'built' => 'array',
            'skills' => 'array',
        ];
    }
}
