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
                'tagline' => 'Time for a new outfit',
                'pitch' => 'Use the button below to enter the shop. Walk up to the counter on the right and press 𝐎 to start checkout. Once your purchase is confirmed, your credits will update and the game will reload with your character wearing the new outfit.',
                'built' => [
                    ['name' => 'Shopify', 'icon' => 'shopify'],
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                ],
                'skills' => ['E-commerce integration', 'Custom Shopify theme', 'Real-time updates', 'API design'],
            ],
            'pet_shop' => [
                'title' => 'Pet Shop',
                'tagline' => 'Find your new companion',
                'pitch' => "Use the button below to enter the shop. Walk up to the counter on the right and press 𝐎 to start checkout.\n\nOnce your purchase is confirmed, your credits will update and your new pet will appear beside you, following you around the village.\n\nNeed a break? Head to My House and press 𝐋 to let your pet rest at home. Press 𝐋 again whenever you want your companion back by your side.",
                'built' => [
                    ['name' => 'Shopify', 'icon' => 'shopify'],
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'React', 'icon' => 'react'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'Tailwind CSS', 'icon' => 'tailwindcss'],
                ],
                'skills' => ['E-commerce integration', 'Custom Shopify theme', 'Real-time updates', 'API design'],
            ],
            'arcade_shop' => [
                'title' => 'Arcade',
                'tagline' => 'Step into the arcade',
                'pitch' => "Use the button below to enter the arcade. Walk up to a machine and press 𝐏 to play one of the mini-games, such as Snake, Tic-Tac-Toe or Memory.\n\nPress 𝐄𝐬𝐜 to close a game and return to the arcade.",
                'built' => [
                    ['name' => 'JavaScript', 'icon' => 'javascript'],
                    ['name' => 'TypeScript', 'icon' => 'typescript'],
                    ['name' => 'HTML5', 'icon' => 'html5'],
                ],
                'skills' => null,
            ],
        ];

        foreach ($shopInfos as $spriteKey => $shopInfo) {
            ShopInfo::query()->updateOrCreate(['sprite_key' => $spriteKey], $shopInfo);
        }
    }
}
