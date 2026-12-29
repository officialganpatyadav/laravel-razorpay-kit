# Laravel Razorpay Kit

Take Razorpay payments in Laravel with one Blade tag. No API keys needed to try it.

```bash
composer require officialganpatyadav/laravel-razorpay-kit
php artisan razorpay:install
```

```blade
<x-razorpay-button :payment="$payment" />
```

![The payment page](docs/images/02-pay-button.png)

- Ready button, styled with Tailwind
- Simulator: build and demo without a Razorpay account
- Webhooks: signature checked, repeats ignored, no 419 errors
- Finds missed payments, even if the customer closed the tab
- Full and partial refunds
- Receipt page with GST (CGST/SGST or IGST) and every refund
- Razorpay invoice link
- Ready places for your email, SMS or WhatsApp code
- Setup checker that tells you what to fix

PHP 8.2+, Laravel 12 or 13. Unofficial, not affiliated with Razorpay.

## Common Razorpay problems, already handled

| Problem others hit | Here |
|---|---|
| Webhook signature does not match ([1](https://github.com/razorpay/razorpay-php/issues/48), [2](https://github.com/razorpay/razorpay-node/issues/29)) | Checked on the raw body |
| Reloading the success page counts the payment again ([3](https://github.com/razorpay/razorpay-php/issues/107)) | `PaymentPaid` runs once per payment |
| Which order ID to verify with ([4](https://github.com/razorpay/razorpay-php/issues/122)) | Always the one in your database |
| Error when the callback has missing fields ([5](https://github.com/razorpay/razorpay-php/issues/433)) | Treated as not verified, no crash |
| A button added by AJAX does nothing ([6](https://github.com/razorpay/razorpay-php/issues/14)) | Works, also with Livewire and Turbo |
| "id does not exist" after switching to live keys ([7](https://github.com/razorpay/razorpay-node/issues/65)) | Test and live orders are kept apart |
| Customer closes the tab after paying | Webhook or `razorpay:reconcile` finishes the order |
| Customer pays twice while the bank is slow | "In progress" state instead of a second Pay button |

## Start here

| I want to | Read |
|---|---|
| Add it fast, with one command | [Automatic integration](docs/automatic.md) |
| Do each step myself | [Manual integration](docs/manual.md) |
| See it working first | [Demo with screenshots](docs/demo.md) |
| Set up webhooks | [Webhooks](docs/webhooks.md) |
| GST, receipts, invoices, refunds, events, problems | [Reference](docs/reference.md) |
| Test before going live | [Manual tests](docs/manual-tests.md) |

MIT licence.
