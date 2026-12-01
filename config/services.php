<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'shopify' => [
        'client_id' => env('SHOPIFY_CLIENT_ID'),
        'secret' => env('SHOPIFY_OLD_SECRET'),
        'scopes' => 'read_products,write_products,read_customers,read_orders,read_fulfillments,read_script_tags,write_script_tags,read_shipping,read_themes,write_themes,read_price_rules,write_price_rules,read_metaobjects',
    ],

    'bigcommerce' => [
        'client_id' => env('BIGCOMMERCE_CLIENT_ID'),
        'secret' => env('BIGCOMMERCE_SECRET'),
        'redirect_uri' => env('BIGCOMMERCE_REDIRECT_URI'),
        'webhook_secret' => env('BIGCOMMERCE_WEBHOOK_SECRET'),
    ],

    'woocommerce' => [
        'app_name' => env('WOOCOMMERCE_APP_NAME', 'MeoPortolious'),
    ],
];
