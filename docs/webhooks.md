# Webhooks

A webhook is Razorpay telling your site "this was paid", even if the customer closed the tab. You need it on a live site. You do not need it for your first tests.

The route is already there: `/razorpay/webhook`.

## 1. Test your side

No Razorpay account or tunnel needed. Keep the site running, then in a second terminal:

```bash
php artisan razorpay:webhook-test
```

![Output of razorpay:webhook-test](images/11-webhook-test.png)

## 2. Get a public address

- **Live site:** you have one.
- **Your own computer:** Razorpay cannot reach `localhost`, so you need a tunnel. Razorpay's docs suggest [zrok](https://netfoundry.io/docs/zrok/get-started/) and block `ngrok.io` addresses. In our test on 28 December 2026 no webhook arrived through a free `trycloudflare.com` address, although Razorpay accepted it.

Check the public address:

```bash
php artisan razorpay:webhook-test --url=https://your-address
```

## 3. Add it in Razorpay

Dashboard > Account & Settings > Webhooks > Add New Webhook.

| Field | Value |
|---|---|
| URL | `https://your-address/razorpay/webhook` |
| Secret | The same text as `RAZORPAY_WEBHOOK_SECRET` in `.env` |
| Events | `payment.captured`, `payment.authorized`, `payment.failed`, `order.paid`, `refund.processed` |

Test Mode and Live Mode have separate webhooks. If your tunnel address changes, edit it here.

## What each webhook changes

| Event | Order becomes |
|---|---|
| `payment.captured`, `order.paid` | `paid`, and `PaymentPaid` runs once |
| `payment.authorized` | Captured, then `paid` |
| `payment.failed` | `failed`, with the reason |
| `refund.processed` | `refunded` or `partially_refunded` |

Repeats are ignored, and a late or out-of-order event never undoes a payment.

## 4. On the live site

Keep a worker running:

```bash
php artisan queue:work
```

Add a safety net in `routes/console.php`:

```php
Schedule::command('razorpay:reconcile')->everyFifteenMinutes()->withoutOverlapping();
```
