# Automatic integration

One command does the setup. You add three small pieces of code.

## 1. Install

```bash
composer require officialganpatyadav/laravel-razorpay-kit
php artisan razorpay:install
npm run build
```

This adds the config, database tables, `.env` settings, Tailwind styles and two listeners. The simulator is on, so you need no keys yet.

## 2. Add the trait to your model

```php
class Order extends Model
{
    use \RazorpayKit\HasRazorpayPayments;
}
```

## 3. Show the button

Controller:

```php
$payment = $order->payWithRazorpay(
    paise: 49900, // ₹499
    successUrl: route('orders.show', $order),
    failureUrl: route('orders.pay', $order),
);

return view('orders.pay', compact('payment'));
```

View:

```blade
<x-razorpay-button :payment="$payment" />
```

## 4. Confirm the order when it is paid

Open `app/Listeners/HandlePaymentPaid.php`. The install command made it, and it runs once per successful payment.

```php
public function handle(PaymentPaid $event): void
{
    $payment = $event->payment;
    $order = $payment->payable;

    // 1. Mark your order as confirmed here.

    // 2. YOUR NOTIFICATION CODE GOES HERE: email, SMS, WhatsApp and so on.
}
```

Open the page and pay with the simulator. Done.

## 5. Use your keys

In `.env`:

```ini
RAZORPAY_KEY_ID=rzp_test_...
RAZORPAY_KEY_SECRET=...
RAZORPAY_SIMULATE=false
```

Then check it:

```bash
php artisan razorpay:doctor
```

## 6. Optional: GST, receipt and refund messages

Add your GST details to `.env` and send customers `$payment->receiptUrl()`: see [GST and receipt](reference.md#gst-and-receipt). Refund messages go in `app/Listeners/HandlePaymentRefunded.php`.

Before going live, set up [webhooks](webhooks.md).
