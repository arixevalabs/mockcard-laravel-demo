<?php

/**
 * Verifies Stripe webhook signatures with Stripe's own library. MockCard signs its events exactly like
 * Stripe when the project stores the same test-mode secret, so this code is tested unchanged.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace App\Payments;

use Illuminate\Http\Request;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

class StripeEvents
{
    /**
     * Verifies the request and returns the event.
     *
     * @param  Request  $request  The webhook request (raw body + Stripe-Signature header).
     * @return Event|null The verified event, or null when the signature or payload is invalid.
     */
    public function verify(Request $request): ?Event
    {
        try {
            return Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('services.stripe.webhook_secret'),
            );
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            return null;
        }
    }
}
