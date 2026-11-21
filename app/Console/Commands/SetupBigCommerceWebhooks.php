<?php

namespace App\Console\Commands;

use App\Http\Controllers\BigCommerceActionsController;
use App\Models\BigCommerceInstall;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:setup-big-commerce-webhooks {store_hash}')]
#[Description('Re-register the BigCommerce webhooks, e.g. after the tunnel URL changed')]
class SetupBigCommerceWebhooks extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BigCommerceActionsController $bigCommerceActions): int
    {
        $install = BigCommerceInstall::query()->where('store_hash', $this->argument('store_hash'))->first();

        if ($install === null) {
            $this->error('No BigCommerce install found.');

            return self::FAILURE;
        }

        $bigCommerceActions->setupWebhooks($install, deleteFirst: true);

        $this->info('Webhooks registered for store {$install->store_hash}.');

        return self::SUCCESS;
    }
}
