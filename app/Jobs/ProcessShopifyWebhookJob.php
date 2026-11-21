<?php

namespace App\Jobs;

use App\Handlers\Shopify\OrderCreated;
use App\Models\ShopifyInstall;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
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
        $logContext = [
            'shop_domain' => $this->install->shop_domain,
            'topic' => $this->topic,
            'external_order_id' => $this->payload['external_order_id'] ?? null,
            'attempt' => $this->attempts(),
        ];

        Log::info('Shopify webhook job: started', $logContext);

        if ($this->install->shop_id === null) {
            Log::error('Shopify webhook job: the Shopify install is not linked to a game shop', $logContext);

            throw new RuntimeException("Shopify install {$this->install->shop_domain} is null");
        }

        $handleWebhookbyTopic = match ($this->topic) {
            'orders/create' => OrderCreated::class,
            default => throw new RuntimeException("No topic associated: {$this->topic}"),
        };

        app()->make($handleWebhookbyTopic)->handle($this->install, $this->payload);

        Log::info('Shopify webhook job: finished', $logContext);
    }
}
