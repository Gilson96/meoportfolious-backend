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
                "I'm a software engineer who enjoys trying new things and figuring out how they work. I have commercial experience in full-stack web development, mainly with React and Laravel.",
                "I built this game because I wanted something different from a conventional portfolio or yet another CRUD project. I wanted to give people a more interesting way to explore my skills and see what I can build.",
                "The Shopify integration comes from my commercial experience working with e-commerce platforms. Rather than building another React SPA with basic CRUD operations, I wanted to experiment with something closer to a real application, with store integrations, events and real-time updates.",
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
