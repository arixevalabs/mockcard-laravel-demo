<?php

/**
 * The real thing: a MockCard chaos run from the test suite. MockCard plans and signs the events, the
 * SDK delivers them to this app on localhost, runs the outcome assertion against this database, and
 * reports back; the run is scored and stored in your MockCard run history.
 *
 * Needs MOCKCARD_API_KEY (a CI key) and MOCKCARD_PROJECT_ID, and the project must store the same
 * test-mode secret as STRIPE_WEBHOOK_SECRET. Skipped otherwise. Targets the fixed handler; set
 * MOCKCARD_DEMO_ROUTE=broken to watch MockCard fail the run.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace Tests\Feature;

use App\Models\Order;
use MockCard\ChaosRunner;
use MockCard\Testing\AssertsChaosRun;
use Tests\Support\ServesApp;
use Tests\TestCase;

class MockCardChaosTest extends TestCase
{
    use AssertsChaosRun;
    use ServesApp;

    /**
     * Runs the duplicate scenario (plus a normal payment) through MockCard.
     *
     * @return void
     */
    public function test_webhook_handler_survives_mockcard_chaos(): void
    {
        if (! config('mockcard.api_key') || ! config('mockcard.project_id')) {
            $this->markTestSkipped('Set MOCKCARD_API_KEY and MOCKCARD_PROJECT_ID to run a real MockCard chaos run.');
        }

        $route = env('MOCKCARD_DEMO_ROUTE', 'fixed');
        $url = $this->serveApp();

        $run = app(ChaosRunner::class)->run(
            config('mockcard.project_id'),
            "{$url}/webhooks/stripe/{$route}",
            scenarios: ['success', 'duplicate'],
            assertions: [
                'duplicate' => [
                    'one order for one payment' => function (array $ctx) {
                        $paymentIntentId = $ctx['events'][0]['data']['object']['id'];
                        $orders = Order::where('payment_intent_id', $paymentIntentId)->count();

                        return $orders === 1 ?: "Found {$orders} orders for payment {$paymentIntentId}";
                    },
                ],
            ],
        );

        $this->assertChaosRunPassed($run);
    }
}
