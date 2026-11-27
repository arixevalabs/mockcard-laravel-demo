<?php

/**
 * The test most teams write: send the same webhook twice and check there is one order. It PASSES
 * against the broken handler, because the copies arrive one after the other and the second one finds
 * the order the first created. This is why the bug ships.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StripeEventFactory;
use Tests\TestCase;

class SequentialDuplicateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sends the same event twice, one after the other.
     *
     * @return void
     */
    public function test_broken_handler_looks_fine_when_duplicates_arrive_one_at_a_time(): void
    {
        config(['services.stripe.demo_gateway_latency_ms' => 0]);
        $body = StripeEventFactory::succeeded('pi_mock_sequential');

        foreach ([1, 2] as $copy) {
            $this->call('POST', '/webhooks/stripe/broken', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => StripeEventFactory::signature($body, config('services.stripe.webhook_secret')),
            ], $body)->assertOk();
        }

        $this->assertSame(1, Order::where('payment_intent_id', 'pi_mock_sequential')->count());
    }
}
