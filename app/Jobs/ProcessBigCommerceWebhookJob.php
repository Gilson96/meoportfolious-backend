<?php

namespace App\Jobs;

use App\Handlers\BigCommerce\OrderPaid as BigCommerceOrderPaid;
use App\Models\BigCommerceInstall;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ProcessBigCommerceWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public BigCommerceInstall $install,
        public string $scope,
        public int $order_id
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $logContext = [
            'store_hash' => $this->install->store_hash,
            'scope' => $this->scope,
            'order_id' => $this->order_id,
            'attempt' => $this->attempts(),
        ];

        Log::info('BigCommerce webhook job: started', $logContext);

        if ($this->install->shop_id === null) {
            Log::error('BigCommerce webhook job: the BigCommerce install is not linked to game shop', $logContext);

            throw new RuntimeException("BigCommerce install {$this->install->store_hash} has no shop");
        }

        $handleWebhookByScope = match ($this->scope) {
            'store/order/created', 'store/order/statusUpdated' => BigCommerceOrderPaid::class,
            default => throw new RuntimeException("No handler for scope: {$this->scope}")
        };

        app()->make($handleWebhookByScope)->handle($this->install, $this->order_id);

        Log::info('BigCommerce webhook job: finished', $logContext);
    }
}
