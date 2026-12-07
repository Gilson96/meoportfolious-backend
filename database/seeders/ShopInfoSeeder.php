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
                'pitch' => "**Time for a new outfit**\n\nUse the button below to enter the shop. Walk up to the counter on the right and press **O** to start checkout.\n\nOnce your purchase is confirmed, your credits will update and the game will reload with your character wearing the new outfit.",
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
                'pitch' => "**Find your new companion**\n\nUse the button below to enter the shop. Walk up to the counter on the right and press **O** to start checkout.\n\nOnce your purchase is confirmed, your credits will update and your new pet will appear beside you, following you around the village.\n\nNeed a break? Head to My House and press **L** to let your pet rest at home. Press **L** again whenever you want your companion back by your side.",
                'built' => [
                    ['name' => 'Laravel', 'icon' => 'laravel'],
                    ['name' => 'PHP', 'icon' => 'php'],
                    ['name' => 'MySQL', 'icon' => 'mysql'],
                    ['name' => 'Laravel Reverb', 'icon' => 'reverb'],
                    ['name' => 'React', 'icon' => 'react'],
                ],
                'skills' => null,
            ],
            'arcade_shop' => [
                'title' => 'Arcade',
                'tagline' => "Play, don't just read",
                'pitch' => "Use the button below to enter the arcade. Walk up to a machine and press **P** to play one of the mini-games, such as Snake, Tic-Tac-Toe or Memory.\n\nPress **Esc** to close a game and return to the arcade.",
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
