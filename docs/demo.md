# Demo with screenshots

Run the example shop, make a pretend payment, then use your test keys.

**Windows:** double-click `start-demo.bat` in `examples/laravel-blade`. It does step 1 for you.

You need PHP 8.2+ (8.3+ for Laravel 13), Composer and Node.js 20.19+.

## Part 1: run it without keys

### 1. Start the shop

```bash
cd examples/laravel-blade
composer run setup
php artisan serve
```

Open http://localhost:8000.

### 2. Fill in the order form

![Order form](images/01-order-form.png)

### 3. See the button

This is `<x-razorpay-button>`. The amount comes from the server.

![Pay button](images/02-pay-button.png)

### 4. Open Checkout

With the simulator on, you choose what the "customer" does. The page behind is locked, so a double click cannot start two payments.

### 5. Try a failed payment

Press **Payment fails**. The customer can try again right there.

Press **Close without paying**. The shop shows why it failed and offers the button again.

### 6. Pay

Press the button, then **Payment succeeds**. The seat was booked by the `ConfirmOrder` listener.

### 7. A slow bank

Make another order and press **Payment stays pending**. The customer is told to wait, not to pay again. After about 10 seconds the page changes to "Your seat is booked".

### 8. Refund

Open **All orders** and press **Refund**. For a part refund, type the rupees first.

### 9. Receipt with GST

Open a paid order and press **Receipt**. It shows the GST in the price and every refund. The GST details are made up; they are in `config/razorpay.php`.

### On a phone

![Checkout on a phone](images/09-mobile.png)

## Part 2: use your Razorpay test keys

1. In the Razorpay Dashboard switch to **Test Mode**, open **Account & Settings > API Keys** and generate a test key.
2. Open `examples/laravel-blade/.env` and set:

   ```ini
   RAZORPAY_KEY_ID=rzp_test_...
   RAZORPAY_KEY_SECRET=...
   RAZORPAY_SIMULATE=false
   ```

   Never commit `.env` or send the secret to anyone.
3. Check it. Before you add keys it looks like this; afterwards you want **Razorpay accepts the keys: OK**.

   ```bash
   php artisan razorpay:doctor
   ```

   ![Output of razorpay:doctor](images/10-doctor.png)
4. Make a new order and pay. Choose **Netbanking**, pick any bank, then press **Success** or **Failure** in the small window. No money moves.
5. Go through [manual-tests.md](manual-tests.md), part B.

Next: [set up webhooks](webhooks.md).
