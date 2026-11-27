# mockcard-laravel-demo

A Laravel 12 app with a **deliberately broken Stripe webhook handler**, and the tests that show how
MockCard catches the bug: **two orders created for one payment** when the same webhook arrives twice
at the same moment.

Author: Arixeva Labs <hello@arixevalabs.com> · [mockcard.io](https://www.mockcard.io) · MIT

## The bug

[`BrokenStripeWebhookController`](app/Http/Controllers/Webhooks/BrokenStripeWebhookController.php)
verifies the signature with Stripe's library and looks idempotent. The shared
[`OrderUpdater`](app/Payments/OrderUpdater.php) checks for an existing order before creating one:

```php
$order = Order::firstWhere('payment_intent_id', $intent->id);
usleep(...);                 // a call to the gateway, a stock reservation, a customer lookup
if ($order) { $order->update(['status' => 'paid']); return; }
Order::create([... 'status' => 'paid']);
```

One delivery at a time, that's correct: a second delivery finds the order and only updates it. But
gateways do send the same event twice, and sometimes concurrently (retries after a slow answer,
at-least-once delivery during incidents). Two copies arriving together both find no order, and both
create one. Both answer `200`, so logs and uptime checks look perfect. The customer gets two
shipments, two emails, or two credits.

## The fix

[`FixedStripeWebhookController`](app/Http/Controllers/Webhooks/FixedStripeWebhookController.php)
records the event ID in `processed_webhook_events` (primary key) inside a transaction before doing any
work. Only one copy can insert the row; the other is acknowledged and skipped. If processing fails, the
row rolls back so the gateway's retry is processed normally. On MySQL or Postgres, also make
`orders.payment_intent_id` unique.

## Run it

Requires **PHP 8.2 to 8.5**. Laravel 12 doesn't support PHP 8.6 yet; Laravel 13 support is coming in the
next release of `mockcard/laravel`.

```sh
composer install
cp .env.example .env && php artisan key:generate
php artisan test
```

| Test | What it shows |
|---|---|
| `SequentialDuplicateTest` | The test most teams write: send the webhook twice, one after the other. It **passes** against the broken handler. This is why the bug ships. |
| `ConcurrentDuplicateTest` | MockCard's `duplicate` scenario replayed offline: the same signed event twice, **sent concurrently** by the SDK's runner. Both copies get `200`, and the broken handler creates **two orders**. The fixed handler creates one, every time. |
| `MockCardChaosTest` | A real MockCard chaos run (skipped until configured, see below). |

Races are intermittent, so `ConcurrentDuplicateTest` delivers the pair up to 10 times, each time for a
new payment. PHP's built-in server sometimes queues both copies on the same worker; a production server
(nginx + php-fpm) runs them truly in parallel. That is also why the check belongs in CI on every push.

## Run it with MockCard

1. In the [MockCard dashboard](https://www.mockcard.io/dashboard) (Pro or Agency), create a project
   with the **Stripe** format, and store `whsec_mockcard_demo_test_secret` as its test-mode webhook
   secret (or use your own and set `STRIPE_WEBHOOK_SECRET` to match). MockCard then signs every event
   with a real `Stripe-Signature`, so the app's unchanged signature check runs too.
2. Create a **CI key**, and set `MOCKCARD_API_KEY` and `MOCKCARD_PROJECT_ID` in `.env`.
3. Run the tests:

```sh
php artisan test --filter=MockCardChaosTest                         # fixed handler: passes
MOCKCARD_DEMO_ROUTE=broken php artisan test --filter=MockCardChaosTest  # broken handler: fails
```

MockCard plans the run and signs the events, the SDK delivers them to the app on localhost, runs the
outcome assertion (`one order for one payment`) against this database, and reports back. The run is
scored and stored in your MockCard run history. Against the broken handler it fails with:

```
MockCard run run_… failed (score …/100)
  ✗ duplicate · one order for one payment: Found 2 orders for payment pi_mock_…
```

Status codes alone (the GitHub Action, or `php artisan mockcard:chaos`) can't see this bug: both copies
answer `200`. Catching it takes the outcome assertion, which needs your database, so it runs in your
test suite.

The workflow in [`.github/workflows/payment-chaos.yml`](.github/workflows/payment-chaos.yml) runs all
of this on every push.

## Production

Both routes use the `mockcard.probe` middleware: a MockCard production monitor sends a signed probe
that the middleware answers with `MockCard-Probe-Ack: skipped`, so your controller never processes it.
Set `MOCKCARD_PROBE_SECRET` to the project's probe secret.

## Files

| File | Purpose |
|---|---|
| `app/Http/Controllers/Webhooks/BrokenStripeWebhookController.php` | The broken handler |
| `app/Http/Controllers/Webhooks/FixedStripeWebhookController.php` | The fixed handler |
| `app/Payments/OrderUpdater.php` | Applies payment events to orders (shared) |
| `app/Payments/StripeEvents.php` | Signature verification with Stripe's library |
| `database/migrations/2026_11_10_000001_create_orders_table.php` | `orders` and `processed_webhook_events` |
| `tests/Support/StripeEventFactory.php` | Stripe-signed events and the `duplicate` delivery plan |
| `tests/Support/ServesApp.php` | Serves the app with several workers for real concurrency |

Using Node or Express? See [mockcard-node-demo](https://github.com/arixevalabs/mockcard-node-demo).
Next.js? See [mockcard-nextjs-demo](https://github.com/arixevalabs/mockcard-nextjs-demo).
