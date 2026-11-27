<?php

/**
 * Builds Stripe-format payment events signed with the test webhook secret, the same bytes and headers
 * MockCard sends when the project stores that secret. Used by the tests that run without a MockCard
 * account.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace Tests\Support;

class StripeEventFactory
{
    /**
     * A payment_intent.succeeded event body.
     *
     * @param  string  $paymentIntentId  The payment intent ID.
     * @param  int  $amount  Amount in the smallest currency unit.
     * @return string The JSON body.
     */
    public static function succeeded(string $paymentIntentId, int $amount = 4999): string
    {
        return json_encode([
            'id' => 'evt_mock_'.bin2hex(random_bytes(8)),
            'object' => 'event',
            'type' => 'payment_intent.succeeded',
            'created' => time(),
            'data' => ['object' => [
                'id' => $paymentIntentId,
                'object' => 'payment_intent',
                'amount' => $amount,
                'currency' => 'usd',
                'status' => 'succeeded',
            ]],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * The Stripe-Signature header for a body.
     *
     * @param  string  $body  The exact JSON body.
     * @param  string  $secret  The webhook secret.
     * @return string "t=<timestamp>,v1=<hmac>".
     */
    public static function signature(string $body, string $secret): string
    {
        $t = time();

        return "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $secret);
    }

    /**
     * What MockCard plans for the `duplicate` scenario: the same signed event twice, due at the same
     * moment, so the runner sends both copies concurrently.
     *
     * @param  string  $body  The event body.
     * @param  string  $secret  The webhook secret.
     * @return array Two planned deliveries in the shape ChaosRunner::deliverAll() takes.
     */
    public static function duplicateDeliveries(string $body, string $secret): array
    {
        $delivery = static fn (string $id) => [
            'id' => $id,
            'scenario' => 'duplicate',
            'at_ms' => 0,
            'group' => 'duplicate',
            'event_type' => 'payment_intent.succeeded',
            'probe' => false,
            'body' => $body,
            'headers' => ['Stripe-Signature' => self::signature($body, $secret)],
        ];

        return [$delivery('dlv_1'), $delivery('dlv_2')];
    }
}
