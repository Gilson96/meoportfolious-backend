<?php

namespace App\Console\Commands;

use App\Http\Controllers\WooCommerceActionsController;
use App\Models\WooCommerceInstall;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('woocommerce:setup-webhooks {store_url}')]
#[Description('Re-register the WooCommerce webhooks, e.g. after the tunnel URL changed')]
class SetupWooCommerceWebhooks extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(WooCommerceActionsController $wooCommerceActions): int
    {
        $install = WooCommerceInstall::query()
            ->where('store_url', WooCommerceInstall::normaliseUrl($this->argument('store_url')))
            ->first();

        if ($install === null) {
            $this->error('No WooCommerce install found.');

            return self::FAILURE;
        }

        $wooCommerceActions->setupWebhooks($install, deleteFirst: true);

        $this->info('Webhooks registered for store '.$install->store_url.'.');

        return self::SUCCESS;
    }
}
