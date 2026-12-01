<?php

namespace App\Jobs;

use App\Handlers\WooCommerce\OrderPaid;
use App\Models\WooCommerceInstall;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ProcessWooCommerceWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public WooCommerceInstall $install,
        public string $topic,
        public array $payload,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $logContext = [
            'store_url' => $this->install->store_url,
            'topic' => $this->topic,
            'order_id' => $this->payload['id'] ?? null,
            'attempt' => $this->attempts(),
        ];

        Log::info('WooCommerce webhook job: started', $logContext);

        if ($this->install->shop_id === null) {
            Log::error('WooCommerce webhook job: the WooCommerce install is not linked to a game shop', $logContext);

            throw new RuntimeException("WooCommerce install {$this->install->store_url} has no shop");
        }

        $handleWebhookByTopic = match ($this->topic) {
            'order.created', 'order.updated' => OrderPaid::class,
            default => throw new RuntimeException("No handler for topic: {$this->topic}"),
        };

        app()->make($handleWebhookByTopic)->handle($this->install, $this->payload);

        Log::info('WooCommerce webhook job: finished', $logContext);
    }
}
