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
                'I built this game in two months, in my free time outside work. One of the biggest challenges was getting familiar with Phaser and implementing game mechanics, such as making the pet follow the player or freezing character movement during checkout. Along the way, I learned about animations, sprites, collisions and plenty of other things.',
                'It was exciting to bring everything together and use different technologies to build something fun and visually interesting. I wanted to create something different from a conventional portfolio or yet another CRUD project. Something that gives people a more interesting way to explore my skills and see what I can build.',
                'The Shopify integration comes from my commercial experience working with e-commerce platforms. Rather than building another React SPA with basic CRUD operations, I wanted to experiment with something closer to a real application, combining store integrations, events and real-time updates.',
            ],
            'skills' => [
                ['name' => 'React', 'icon' => 'react'],
                ['name' => 'TypeScript', 'icon' => 'typescript'],
                ['name' => 'JavaScript', 'icon' => 'javascript'],
                ['name' => 'Next.js', 'icon' => 'nextdotjs'],
                ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                ['name' => 'Laravel', 'icon' => 'laravel'],
                ['name' => 'MySQL', 'icon' => 'mysql'],
                ['name' => 'E-commerce integration', 'icon' => 'shopify'],
                ['name' => 'GitHub', 'icon' => 'github'],
            ],
            'about_the_game' => [
                'intro' => "Meoportfolious is a little town you can walk around and explore. The shops aren't just decorative: what you do in them changes things in the game.",
                'sections' => [
                    [
                        'title' => 'How the world was created',
                        'items' => [
                            ['name' => 'PixelLab', 'icon' => 'pixellab', 'url' => 'https://www.pixellab.ai', 'description' => 'Characters, buildings, pets and scenery were generated one by one with this AI pixel art tool.'],
                            ['name' => 'Tiled', 'icon' => 'tiled', 'url' => 'https://www.mapeditor.org', 'description' => 'The town layout and maps are built in Tiled.'],
                            ['name' => 'Phaser', 'icon' => 'phaser', 'url' => 'https://phaser.io', 'description' => 'Runs the game world, including movement, collisions and animations.'],
                        ],
                    ],
                    [
                        'title' => 'How it works behind the scenes',
                        'items' => [
                            ['name' => 'Laravel', 'icon' => 'laravel', 'url' => 'https://github.com/Gilson96/meoportfolious-backend', 'description' => 'Stores the shop catalogue and the game and shop sessions. It verifies Shopify order webhooks, processes them in a queued job, and pushes the purchase to the game over Laravel Reverb WebSockets.'],
                            ['name' => 'React', 'icon' => 'react', 'url' => 'https://github.com/Gilson96/meoportfolious-game', 'description' => 'Hosts the Phaser game and owns the app state and browser sessions, including the game session ID it sends to the API. It also handles the UI around the game and listens for the purchase updates.'],
                            ['name' => 'Shopify', 'icon' => 'shopify', 'url' => 'https://www.shopify.com', 'description' => 'A real store. Buying an item there sends an order webhook to the API, and the item appears in the game.'],
                            ['name' => 'Laravel Reverb', 'icon' => 'reverb', 'url' => null, 'description' => 'The WebSocket server that delivers the purchase update to the open game.'],
                        ],
                    ],
                ],
                'outro' => 'It works on a phone too, with an on-screen joystick.',
            ],
        ]);
    }
}
