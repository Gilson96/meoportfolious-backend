<?php

namespace App\Jobs;

use App\Handlers\Shopify\OrderCreated;
use App\Models\ShopifyInstall;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class ProcessShopifyWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public ShopifyInstall $install,
        public string $topic,
        public array $payload,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ($this->install->shop_id === null) {
            throw new RuntimeException("Shopify install {$this->install->shop_domain} is null");
        }

        $handleWebhookbyTopic = match ($this->topic) {
            'orders/create' => OrderCreated::class,
            default => throw new RuntimeException("No topic associated: {$this->topic}"),
        };

        app()->make($handleWebhookbyTopic)->handle($this->install, $this->payload);
    }
}
