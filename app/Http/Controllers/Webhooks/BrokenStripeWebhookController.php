<?php

/**
 * DELIBERATELY BROKEN Stripe webhook handler. It verifies the signature and looks idempotent (it
 * checks for an existing order before creating one), but nothing stops two copies of the same event
 * that arrive at the same moment from both creating an order. Gateways do deliver duplicates: retries
 * after a slow response, and at-least-once delivery during incidents.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Payments\OrderUpdater;
use App\Payments\StripeEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrokenStripeWebhookController extends Controller
{
    /**
     * Handles a Stripe webhook.
     *
     * @param  Request  $request  The webhook request.
     * @param  StripeEvents  $events  Signature verification.
     * @param  OrderUpdater  $orders  Applies the event to orders.
     * @return JsonResponse 200 when processed, 400 for an invalid signature.
     */
    public function __invoke(Request $request, StripeEvents $events, OrderUpdater $orders): JsonResponse
    {
        $event = $events->verify($request);
        if (! $event) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $orders->apply($event); // BUG: no protection against concurrent duplicates

        return response()->json(['received' => true]);
    }
}
