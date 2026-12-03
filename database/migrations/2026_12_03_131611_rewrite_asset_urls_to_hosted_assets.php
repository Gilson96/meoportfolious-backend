<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Files that live in the hosted assets repository, grouped by folder.
     *
     * @var array<string, list<string>>
     */
    private const HOSTED_FILES = [
        'Shop' => [
            'my_house.png', 'my_house.atlas.json',
            'clothes_shop.png', 'clothes_shop_atlas.json',
            'arcade_shop.png', 'arcade_shop_atlas.json',
            'pet_shop.png', 'pet_shop_atlas.json',
            'pizza_shop.png', 'pizza_shop_atlas.json',
        ],
        'Pet' => ['golden_retriever.png', 'golden_retriever_atlas.json'],
        'Player' => [
            'player.png', 'player_atlas.json',
            'blue_outfit.png', 'blue_outfit_atlas.json',
            'casual_hoodie_set.png', 'casual_hoodie_set_atlas.json',
            'summer_dress_set.png', 'summer_dress_set_atlas.json',
            'winter_coat_set.png', 'winter_coat_set_atlas.json',
            'sporty_tracksuit_set.png', 'sporty_tracksuit_set_atlas.json',
            'formal_suit_set.png', 'formal_suit_set_atlas.json',
            'denim_set.png', 'denim_set_atlas.json',
            'rain_gear_set.png', 'rain_gear_set_atlas.json',
            'festival_set.png', 'festival_set_atlas.json',
        ],
    ];

    /**
     * Rewrite the stored relative asset paths to absolute URLs on the assets host.
     * Paths that are not hosted there (for example images synced from Shopify) are left untouched.
     */
    public function up(): void
    {
        DB::table('items')->orderBy('id')->each(function (object $item): void {
            $updates = array_filter([
                'textureURL' => $this->hostedUrl($item->textureURL),
                'atlasURL' => $this->hostedUrl($item->atlasURL),
            ]);

            if ($updates !== []) {
                DB::table('items')->where('id', $item->id)->update($updates);
            }
        });

        DB::table('shops')->orderBy('id')->each(function (object $shop): void {
            $config = json_decode((string) $shop->config, true);

            if (! is_array($config)) {
                return;
            }

            $changed = false;

            foreach (['textureURL', 'atlasURL'] as $key) {
                $url = $this->hostedUrl($config[$key] ?? null);

                if ($url !== null) {
                    $config[$key] = $url;
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('shops')->where('id', $shop->id)->update(['config' => json_encode($config)]);
            }
        });
    }

    /**
     * The previous relative paths are not restored: the files no longer exist locally.
     */
    public function down(): void
    {
        //
    }

    private function hostedUrl(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        if (preg_match('#^/meoportfolious-assets/assets/player/outfits/(.+)\.json$#', $path, $matches)) {
            $fileName = $matches[1].'_atlas.json';
        } elseif (preg_match('#^/meoportfolious-assets/(?:Items|assets/player/outfits)/([^/]+)$#', $path, $matches)) {
            $fileName = $matches[1];
        } else {
            return null;
        }

        foreach (self::HOSTED_FILES as $folder => $files) {
            if (in_array($fileName, $files, true)) {
                return config('app.assets_url')."/{$folder}/{$fileName}";
            }
        }

        return null;
    }
};
