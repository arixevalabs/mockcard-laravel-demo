<?php

/**
 * Routes: the demo's two Stripe webhook endpoints. A real app has one; the demo keeps the broken and
 * fixed versions side by side. Both skip verified MockCard production probes (mockcard.probe).
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

use App\Http\Controllers\Webhooks\BrokenStripeWebhookController;
use App\Http\Controllers\Webhooks\FixedStripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/webhooks/stripe/broken', BrokenStripeWebhookController::class)->middleware('mockcard.probe');
Route::post('/webhooks/stripe/fixed', FixedStripeWebhookController::class)->middleware('mockcard.probe');
