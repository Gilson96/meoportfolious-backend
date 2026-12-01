<?php

namespace App\Http\Controllers\Concerns;

use App\Models\WooCommerceInstall;
use Illuminate\Http\Request;

trait VerifiesWooCommerceWebhooks
{
    protected function hasValidWebhookSignature(Request $request, WooCommerceInstall $install): bool
    {
        $expected = base64_encode(hash_hmac('sha256', $request->getContent(), (string) $install->webhook_secret, true));

        return hash_equals($expected, (string) $request->header('X-WC-Webhook-Signature', ''));
    }
}
