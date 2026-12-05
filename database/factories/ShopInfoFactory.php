<?php

namespace Database\Factories;

use App\Models\ShopInfo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopInfo>
 */
class ShopInfoFactory extends Factory
{
    /**
     * @return array{sprite_key: string, title: string, tagline: string, pitch: string, built: array<int, array{name: string, icon: string}>, skills: null}
     */
    public function definition(): array
    {
        return [
            'sprite_key' => fake()->unique()->slug(2),
            'title' => fake()->words(2, true),
            'tagline' => fake()->sentence(),
            'pitch' => fake()->paragraph(),
            'built' => [['name' => 'Laravel', 'icon' => 'laravel']],
            'skills' => null,
        ];
    }
}
