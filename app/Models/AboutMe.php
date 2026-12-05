<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AboutMe extends Model
{
    public $timestamps = false;

    protected $table = 'about_me';

    protected $fillable = ['name', 'role', 'about', 'skills', 'cv_url'];

    /**
     * @return array{about: 'array', skills: 'array'}
     */
    protected function casts(): array
    {
        return [
            'about' => 'array',
            'skills' => 'array',
        ];
    }
}
