<?php

/**
 * Applies a payment event to the orders table. Shared by both webhook controllers: the difference
 * between broken and fixed is only whether duplicate deliveries are filtered out first.
 *
 * markPaid() reads, then calls the gateway, then writes. One delivery at a time it is correct (a second
 * delivery finds the order and just updates it), which is why ordinary tests pass. Two copies arriving
 * at the same moment both read "no order" and both create one.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace App\Payments;

use App\Models\Order;
use Stripe\Event;

class OrderUpdater
{
    /**
     * Applies the event.
     *
     * @param  Event  $event  A verified Stripe event.
     * @return void
     */
    public function apply(Event $event): void
    {
        $intent = $event->data->object;
        match ($event->type) {
            'payment_intent.succeeded' => $this->markPaid($intent),
            'payment_intent.payment_failed' => $this->setStatus($intent, 'failed'),
            'payment_intent.requires_action' => $this->setStatus($intent, 'pending'),
            'payment_intent.canceled' => $this->setStatus($intent, 'cancelled'),
            default => null, // acknowledge event types we don't use
        };
    }

    /**
     * Marks the order paid, creating it if this is the first event for the payment.
     *
     * @param  object  $intent  The payment intent from the event.
     * @return void
     */
    private function markPaid(object $intent): void
    {
        $order = Order::firstWhere('payment_intent_id', $intent->id);

        // Real handlers often call out here (receipt details, customer lookup, stock reservation).
        // The pause is the window in which a concurrent duplicate also finds no order.
        usleep((int) config('services.stripe.demo_gateway_latency_ms') * 1000);

        if ($order) {
            $order->update(['status' => 'paid']);

            return;
        }
        Order::create([
            'payment_intent_id' => $intent->id,
            'amount' => $intent->amount,
            'currency' => $intent->currency,
            'status' => 'paid',
        ]);
    }

    /**
     * Sets the status of the payment's order, creating it when needed.
     *
     * @param  object  $intent  The payment intent from the event.
     * @param  string  $status  The new status.
     * @return void
     */
    private function setStatus(object $intent, string $status): void
    {
        Order::updateOrCreate(
            ['payment_intent_id' => $intent->id],
            ['amount' => $intent->amount, 'currency' => $intent->currency, 'status' => $status],
        );
    }
}
