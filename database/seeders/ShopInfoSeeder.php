<?php

namespace Database\Seeders;

use App\Models\ShopInfo;
use Illuminate\Database\Seeder;

class ShopInfoSeeder extends Seeder
{
    /**
     * Seed what each guidepost says, keyed by the shop's sprite_key.
     */
    public function run(): void
    {
        $shopInfos = [
            'my_house' => [
                'title' => 'My House',
                'tagline' => 'Meet the developer',
                'pitch' => 'Step inside to find out who built this world, and what I can build for you.',
                'built' => [
                    ['name' => 'React', 'icon' => 'react'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'MySQL', 'icon' => 'mysql'],
                    ['name' => 'Git', 'icon' => 'git'],
                ],
                'skills' => null,
            ],
            'clothes_shop' => [
                'title' => 'Clothes Store',
                'tagline' => 'Where the game meets real e-commerce',
                'pitch' => 'Use the button below to step inside, then approach the counter on the right and press O to begin checkout. Once the purchase is confirmed, your credits update and the game reloads with your character wearing the new outfit.',
                'built' => [
                    ['name' => 'Shopify', 'icon' => 'shopify'],
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'React', 'icon' => 'react'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                ],
                'skills' => ['E-commerce integration', 'Custom Shopify theme', 'Real-time updates', 'API design'],
            ],
            'pet_shop' => [
                'title' => 'Pet Shop',
                'tagline' => 'Adopt a friend, live',
                'pitch' => 'Use the button below to step inside, then approach the counter on the right and press O to begin checkout. Once the purchase is confirmed, your credits update and your new pet appears beside you, following you around the village and staying with you when you return. If it ever gets in the way, step into My House and press L to leave it resting at home, then press L again to call it back.',
                'built' => [
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'PHP', 'icon' => 'php'],
                    ['name' => 'MySQL', 'icon' => 'mysql'],
                    ['name' => 'Pusher', 'icon' => 'pusher'],
                    ['name' => 'React', 'icon' => 'react'],
                ],
                'skills' => null,
            ],
            'arcade_shop' => [
                'title' => 'Arcade',
                'tagline' => "Play, don't just read",
                'pitch' => 'Use the button below to step inside, then walk up to a machine and press P to play Snake, Tic-Tac-Toe or Memory. Press Esc to close a game and return to the arcade.',
                'built' => [
                    ['name' => 'JavaScript', 'icon' => 'javascript'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'HTML5', 'icon' => 'html5'],
                    ['name' => 'React', 'icon' => 'react'],
                ],
                'skills' => null,
            ],
        ];

        foreach ($shopInfos as $spriteKey => $shopInfo) {
            ShopInfo::query()->updateOrCreate(['sprite_key' => $spriteKey], $shopInfo);
        }
    }
}
