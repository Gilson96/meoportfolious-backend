<?php

namespace App\Handlers\WooCommerce;

use App\Models\WooCommerceInstall;

interface WooCommerceWebhookHandlerInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(WooCommerceInstall $install, array $payload): void;
}
