<?php

namespace App\Handlers\Shopify;

use App\Models\ShopifyInstall;

interface ShopifyWebhookHandlerInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(ShopifyInstall $install, array $payload): void;
}
