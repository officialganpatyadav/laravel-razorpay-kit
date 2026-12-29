<?php

return [

    // Dashboard > Account & Settings > API Keys
    'key_id' => env('RAZORPAY_KEY_ID'),
    'key_secret' => env('RAZORPAY_KEY_SECRET'),

    // You choose this when you add the webhook in the Dashboard. It is not the key secret.
    'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),

    // Try the whole flow without API keys. Only works when APP_ENV is local or testing.
    'simulate' => (bool) env('RAZORPAY_SIMULATE', false),

    'currency' => env('RAZORPAY_CURRENCY', 'INR'),

    // Capture payments that Razorpay reports as only authorized.
    // If you turn this off, capture them yourself or Razorpay refunds the customer.
    'capture' => true,

    // First part of every route, such as {path}/webhook
    'path' => 'razorpay',

    // Queue used for webhooks. Null uses the default connection / queue.
    'queue' => [
        'connection' => env('RAZORPAY_QUEUE_CONNECTION'),
        'name' => env('RAZORPAY_QUEUE'),
    ],

    // GST for the receipt page. These are made-up details for the demo.
    'tax' => [
        'rate' => env('RAZORPAY_GST_RATE', 18),      // 18 for 18%
        'inclusive' => true,                    // false adds GST on top of the amount you pass
        'code' => env('RAZORPAY_GST_CODE', '999293'),      // HSN or SAC
        'gstin' => env('RAZORPAY_GSTIN', '27AAAAA0000A1Z5'),        // Its first two digits are your state
        'name' => env('RAZORPAY_LEGAL_NAME', 'Clay Studio'),    // Empty uses checkout.name
        'address' => env('RAZORPAY_ADDRESS', '12 Potter Lane, Pune 411001'),
    ],

    // Shown in the Checkout window. Any Checkout option can go in "options".
    'checkout' => [
        'name' => env('RAZORPAY_BUSINESS_NAME', env('APP_NAME', 'Laravel')),
        'image' => env('RAZORPAY_LOGO_URL'),
        'theme_color' => '#2563eb',
        'options' => [],
    ],

    'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
    'timeout' => 15,

];
