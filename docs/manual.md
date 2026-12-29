# Manual integration

The same setup as [automatic](automatic.md), without the install command. Use it if you want to control every file.

## 1. Install and publish

```bash
composer require officialganpatyadav/laravel-razorpay-kit
php artisan vendor:publish --tag=razorpay-config
php artisan vendor:publish --tag=razorpay-migrations
php artisan migrate
```

## 2. Add to `.env`

```ini
RAZORPAY_KEY_ID=rzp_test_...
RAZORPAY_KEY_SECRET=...
RAZORPAY_WEBHOOK_SECRET=any-long-random-text
RAZORPAY_SIMULATE=false
```

No keys yet? Leave them empty and set `RAZORPAY_SIMULATE=true`.

## 3. Add to `resources/css/app.css`

Below `@import 'tailwindcss';`:

```css
@source '../../vendor/officialganpatyadav/laravel-razorpay-kit/resources/views';
```

Then run `npm run build`.

Not using Tailwind? Run `php artisan vendor:publish --tag=razorpay-views` and edit the button's HTML.

## 4. Start a payment

With a model, follow steps 2 to 4 of [automatic integration](automatic.md). Without one:

```php
use RazorpayKit\Facades\Razorpay;

$payment = Razorpay::charge(
    49900, // ₹499 in paise
    description: 'Donation',
    successUrl: url('/thanks'),
    failureUrl: url('/donate'),
);
```

## 5. Show the button

```blade
<x-razorpay-button :payment="$payment" class="w-full">Donate ₹499</x-razorpay-button>
```

To react in your own JavaScript:

```js
document.addEventListener('razorpay:dismissed', () => console.log('Customer closed it'))
```

## 6. Know when it is paid

Listen for `PaymentPaid`. It runs once per payment, so notifications go here too. On your thank-you page, check the database, not the URL:

```php
$payment->isPaid();
```

For refunds, listen for `PaymentRefunded`. For GST and receipts, see [GST and receipt](reference.md#gst-and-receipt).

## 7. Check it

```bash
php artisan razorpay:doctor
php artisan razorpay:webhook-test
```
