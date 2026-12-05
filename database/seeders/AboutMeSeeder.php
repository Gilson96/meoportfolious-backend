<?php

namespace Database\Seeders;

use App\Models\AboutMe;
use Illuminate\Database\Seeder;

class AboutMeSeeder extends Seeder
{
    /**
     * Seed the about-me profile shown in My House.
     */
    public function run(): void
    {
        AboutMe::query()->updateOrCreate(['id' => 1], [
            'name' => 'Gilson de Almeida',
            'role' => 'Software Engineer',
            'about' => [
                "I'm a software engineer who loves building things people actually enjoy using. What drives me is curiosity. I like understanding how things work, trying new tools, and turning a rough idea into something polished.",
            ],
            'skills' => [
                ['name' => 'React', 'icon' => 'react'],
                ['name' => 'TypeScript', 'icon' => 'typescript'],
                ['name' => 'JavaScript', 'icon' => 'javascript'],
                ['name' => 'Next.js', 'icon' => 'nextdotjs'],
                ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                ['name' => 'Laravel', 'icon' => 'laravel'],
                ['name' => 'MySQL', 'icon' => 'mysql'],
                ['name' => 'Git', 'icon' => 'git'],
                ['name' => 'GitHub', 'icon' => 'github'],
            ],
            'cv_url' => null,
        ]);
    }
}
