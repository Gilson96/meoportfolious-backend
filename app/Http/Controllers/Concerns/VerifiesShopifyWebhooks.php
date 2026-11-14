<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait VerifiesShopifyWebhooks
{
    protected function hasValidWebhookSignature(Request $request): bool
    {
        $secret = (string) config('services.shopify.secret');

        if ($secret === '') {
            return false;
        }

        $receivedHmac = (string) $request->header('X-Shopify-Hmac-Sha256', '');
        $calculatedHmac = base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true));

        return hash_equals($calculatedHmac, $receivedHmac);
    }
}
