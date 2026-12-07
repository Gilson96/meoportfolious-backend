<?php

namespace Database\Factories;

use App\Models\AboutMe;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AboutMe>
 */
class AboutMeFactory extends Factory
{
    /**
     * @return array{name: string, role: string, about: array<int, string>, skills: array<int, array{name: string, icon: string}>, about_the_game: array{intro: string, sections: array, outro: string}}
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => fake()->jobTitle(),
            'about' => [fake()->paragraph()],
            'skills' => [['name' => 'React', 'icon' => 'react']],
            'about_the_game' => [
                'intro' => fake()->sentence(),
                'sections' => [],
                'outro' => fake()->sentence(),
            ],
        ];
    }
}
