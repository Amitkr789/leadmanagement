<?php

/*
 | Razorpay. Put the real values in .env, never in code:
 |   RAZORPAY_KEY_ID=rzp_test_xxxxxxxxxxxx
 |   RAZORPAY_KEY_SECRET=xxxxxxxxxxxxxxxx
 |   RAZORPAY_WEBHOOK_SECRET=a-long-random-string      (same value you type in the Razorpay dashboard webhook)
 | Test keys start with rzp_test_, live keys with rzp_live_.
 */
return [
    'key_id'         => env('RAZORPAY_KEY_ID'),
    'key_secret'     => env('RAZORPAY_KEY_SECRET'),
    'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    'currency'       => 'INR',
    'base_url'       => 'https://api.razorpay.com/v1',
];