# Reference

## Refund

```php
$payment->refund();      // all of it
$payment->refund(10000); // ₹100
```

## GST and receipt

Set it once in `.env`. Leave the rate empty if you do not charge GST.

```ini
RAZORPAY_GST_RATE=18
RAZORPAY_GST_CODE=999293
RAZORPAY_GSTIN=27AAAAA0000A1Z5
RAZORPAY_LEGAL_NAME="Clay Studio"
RAZORPAY_ADDRESS="12 Potter Lane, Pune 411001"
```

```php
$payment->receiptUrl(); // signed link: payment, GST and refunds
```

![Receipt](images/13-receipt.png)

Different rate, or a business customer? Pass it with the payment:

```php
$order->payWithRazorpay(paise: 49900, tax: [
    'rate' => 5,
    'code' => '4901',                      // HSN or SAC
    'customer_gstin' => '29AAAAA0000A1Z5', // or 'customer_state' => '29'
]);
```

- Same state as your GSTIN: CGST and SGST. Another state: IGST. No state given: CGST and SGST.
- Prices include GST. To add it on top, set `'inclusive' => false` under `tax` in `config/razorpay.php`.
- Check a customer's number first with `RazorpayKit\Tax::validGstin($gstin)`. It checks the format only.
- The details are saved with each payment, so later config changes do not alter old receipts.
- To change the page: `php artisan vendor:publish --tag=razorpay-views`.

The receipt has no invoice serial number, so it does not replace your GST tax invoice or credit note.

## Invoice link

```php
$order->payWithRazorpay(paise: 49900, description: 'Workshop', prefill: ['name' => 'Asha'], invoice: true);

$payment->invoiceUrl(); // after the payment: https://rzp.io/...
```

Razorpay's API does not accept GST rates or HSN/SAC codes, and the invoice does not show refunds. Use the receipt for those.

Razorpay sends no email or SMS for it. Send or log the link in your `PaymentPaid` listener. The invoice is made before the payment on purpose: one made afterwards would ask the customer to pay again.

## Button options

| Attribute | What it does |
|---|---|
| `close-on-failure` | Closes Checkout when a payment fails. Otherwise the customer can retry in it. |
| `redirect` | Full-page Checkout, for in-app browsers that block popups. |
| `:options="[...]"` | Any extra Checkout option. |

## Statuses

| Status | Meaning | Tell the customer |
|---|---|---|
| `created` | Not started | Pay |
| `pending` | Bank has not answered yet | Your payment is in progress |
| `authorized` | Paid, being confirmed | Your payment is in progress |
| `failed` | Last attempt failed. A late success still updates it. | The reason, and try again |
| `paid` | Money received | Done |
| `partially_refunded`, `refunded` | Money sent back | Refunded |

`$payment->status->inProgress()` covers `pending` and `authorized`. If the customer closes Checkout while a payment is in progress, the button sends them to `successUrl`, so show the status there.

## Events

| Laravel | When |
|---|---|
| `PaymentPaid` | Money received. Once per payment. |
| `PaymentFailed` | An attempt failed. The customer may still pay. |
| `PaymentRefunded` | Every refund, full or part. Your code goes in `HandlePaymentRefunded.php`. |
| `WebhookReceived` | Any webhook, such as subscriptions. |

If your `PaymentPaid` listener throws, it runs again on the next webhook or reconcile. Queued listeners should implement `ShouldQueueAfterCommit`.

In the browser: `razorpay:open`, `razorpay:success`, `razorpay:failed`, `razorpay:dismissed`, `razorpay:error`. Call `preventDefault()` on `success`, `failed` or `dismissed` to stop the redirect.

## Commands

| Command | What it does |
|---|---|
| `razorpay:install` | Sets everything up |
| `razorpay:doctor` | Checks the setup |
| `razorpay:webhook-test` | Sends your site a signed test webhook |
| `razorpay:reconcile` | Finds payments that were missed |

## Problems

| Problem | Fix |
|---|---|
| Button has no colours | Run `npm run build`. Check the `@source` line in `app.css`. |
| `.env` change ignored | `php artisan config:clear` |
| Webhook: Invalid signature | The secret in `.env` and in the Dashboard must match. It is not the key secret. |
| Webhook arrives, nothing changes | Start `php artisan queue:work` |
| Payment stays `authorized` | `php artisan razorpay:reconcile` |
| Page has no design, or the payment does not open, through a tunnel or proxy | Links are `http` on an `https` page. In `bootstrap/app.php` add `$middleware->trustProxies(at: ['127.0.0.1', '::1']);` |
| Refund refused | Your Razorpay balance may be lower than the refund. Fees are taken out of each payment. |
| `cURL error 60` on Windows | Set `curl.cainfo` in `php.ini` to a [CA file](https://curl.se/docs/caextract.html). Do not turn SSL checks off. |

Not included: subscriptions, payment links, payouts, GST tax invoices and credit notes.
