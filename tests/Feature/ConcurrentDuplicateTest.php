<?php

/**
 * Replays MockCard's `duplicate` scenario without an account: the same signed event twice, sent
 * concurrently by the SDK's runner (ChaosRunner::deliverAll, the code a real run uses). Both copies
 * get 200, so status codes look perfect, but the broken handler creates two orders for one payment.
 * The outcome check catches it; the fixed handler creates exactly one, every time.
 *
 * Races are intermittent (PHP's built-in server sometimes queues both copies on one worker), so each
 * test delivers the pair several times, each for a new payment. That is also why a chaos run belongs
 * in CI on every push rather than in a one-off manual test.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace Tests\Feature;

use App\Models\Order;
use MockCard\ChaosRunner;
use MockCard\Client;
use Tests\Support\ServesApp;
use Tests\Support\StripeEventFactory;
use Tests\TestCase;

class ConcurrentDuplicateTest extends TestCase
{
    use ServesApp;

    private const ATTEMPTS = 10;

    /**
     * Delivers the duplicate scenario to a route several times, one new payment per attempt.
     *
     * @param  string  $route  The webhook route.
     * @param  bool  $stopOnDuplicate  Stop at the first attempt that created a duplicate order.
     * @return array<int, array{statuses: array<int|null>, orders: int}> One outcome per attempt.
     */
    private function deliverDuplicates(string $route, bool $stopOnDuplicate): array
    {
        $url = $this->serveApp();
        // deliverAll() makes no API calls, so a placeholder key is enough here.
        $runner = new ChaosRunner(new Client('mc_offline_replay'));
        $outcomes = [];

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $paymentIntentId = "pi_mock_duplicate_{$attempt}";
            $body = StripeEventFactory::succeeded($paymentIntentId);
            $results = $runner->deliverAll(StripeEventFactory::duplicateDeliveries($body, config('services.stripe.webhook_secret')), $url.$route);

            $outcome = [
                'statuses' => array_column($results, 'status_code'),
                'orders' => Order::where('payment_intent_id', $paymentIntentId)->count(),
            ];
            $outcomes[] = $outcome;
            if ($stopOnDuplicate && $outcome['orders'] > 1) {
                break;
            }
        }

        return $outcomes;
    }

    /**
     * The bug: every copy answered 200, and at least one payment got two orders.
     *
     * @return void
     */
    public function test_broken_handler_creates_two_orders_for_one_payment(): void
    {
        $outcomes = $this->deliverDuplicates('/webhooks/stripe/broken', stopOnDuplicate: true);

        foreach ($outcomes as $outcome) {
            $this->assertSame([200, 200], $outcome['statuses'], 'Status codes alone say everything is fine.');
        }
        $this->assertContains(2, array_column($outcomes, 'orders'), 'Expected the broken handler to create a duplicate order.');
    }

    /**
     * The fix: every copy answered 200, and every payment has exactly one order.
     *
     * @return void
     */
    public function test_fixed_handler_creates_one_order(): void
    {
        $outcomes = $this->deliverDuplicates('/webhooks/stripe/fixed', stopOnDuplicate: false);

        foreach ($outcomes as $outcome) {
            $this->assertSame([200, 200], $outcome['statuses']);
            $this->assertSame(1, $outcome['orders']);
        }
    }
}
