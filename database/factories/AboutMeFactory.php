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
     * @return array{name: string, role: string, about: array<int, string>, skills: array<int, array{name: string, icon: string}>, cv_url: null}
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => fake()->jobTitle(),
            'about' => [fake()->paragraph()],
            'skills' => [['name' => 'React', 'icon' => 'react']],
            'cv_url' => null,
        ];
    }
}
