<?php

namespace App\Models;

use Database\Factories\AboutMeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AboutMe extends Model
{
    /** @use HasFactory<AboutMeFactory> */
    use HasFactory;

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
