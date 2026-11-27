<?php

/**
 * The fixed Stripe webhook handler. Before doing any work it records the event ID in
 * processed_webhook_events (primary key) inside a transaction. Only one copy of an event can insert
 * that row; every other copy is acknowledged and skipped. If processing fails, the transaction rolls
 * the row back so the gateway's retry is processed normally.
 *
 * On MySQL or Postgres, also make orders.payment_intent_id unique as a second line of defence.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Payments\OrderUpdater;
use App\Payments\StripeEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FixedStripeWebhookController extends Controller
{
    /**
     * Handles a Stripe webhook exactly once per event.
     *
     * @param  Request  $request  The webhook request.
     * @param  StripeEvents  $events  Signature verification.
     * @param  OrderUpdater  $orders  Applies the event to orders.
     * @return JsonResponse 200 when processed or already processed, 400 for an invalid signature.
     */
    public function __invoke(Request $request, StripeEvents $events, OrderUpdater $orders): JsonResponse
    {
        $event = $events->verify($request);
        if (! $event) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $processed = DB::transaction(function () use ($event, $orders) {
            $first = DB::table('processed_webhook_events')->insertOrIgnore(['event_id' => $event->id]);
            if ($first === 0) {
                return false; // another copy of this event already claimed it
            }
            $orders->apply($event);

            return true;
        });

        return response()->json(['received' => true, 'duplicate' => ! $processed]);
    }
}
