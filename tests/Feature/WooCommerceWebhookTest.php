<?php

use App\Jobs\ProcessWooCommerceWebhookJob;
use App\Models\WooCommerceInstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('order webhook with a valid signature queues the job with the order payload', function () {
    Queue::fake();

    $install = WooCommerceInstall::create([
        'store_url' => 'https://gilson-store.test',
        'webhook_secret' => 'webhook-secret',
    ]);

    $payload = ['id' => 17, 'status' => 'processing', 'total' => '5.00'];
    $signature = base64_encode(hash_hmac('sha256', json_encode($payload), 'webhook-secret', true));

    $this->withHeaders([
        'X-WC-Webhook-Source' => 'https://gilson-store.test/',
        'X-WC-Webhook-Topic' => 'order.created',
        'X-WC-Webhook-Signature' => $signature,
    ])->postJson(route('woocommerce.order'), $payload)
        ->assertNoContent();

    Queue::assertPushed(ProcessWooCommerceWebhookJob::class, function (ProcessWooCommerceWebhookJob $job) use ($install, $payload) {
        return $job->install->is($install)
            && $job->topic === 'order.created'
            && $job->payload === $payload;
    });
});
