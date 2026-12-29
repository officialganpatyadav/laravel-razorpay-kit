# Manual test cases

Start with a new order each time unless the step says otherwise.

## A. Simulator

| # | Do this | Expect | Result |
|---|---|---|---|
| A1 | Pay, choose **Payment succeeds** | "Your seat is booked", status `paid` | Pass |
| A2 | Choose **Payment fails**, then close | Failure reason on the page, button works | Pass |
| A3 | After A2, pay successfully | Same order becomes `paid` | Pass |
| A4 | Close without paying | Same page, button works again | Pass |
| A5 | Press Escape in Checkout | Same as A4 | Pass |
| A6 | Reload the success page | Nothing changes | Pass |
| A7 | Open `/orders/{id}/pay` for a paid order | Sent to the order page | Pass |
| A8 | Refund from **All orders** | Status `refunded`, button gone | Pass |
| A9 | Repeat A1 at phone width | Nothing cut off, no sideways scroll | Pass |
| A10 | `php artisan razorpay:webhook-test` | Two times OK | Pass |
| A11 | Choose **Payment stays pending** | "Your payment is in progress", then booked by itself | Pass |
| A12 | Refund ₹100 of a paid order, then the rest | `partially_refunded`, then `refunded` | Pass |
| A13 | Refund more than was paid | Refused, nothing changes | Pass |
| A14 | Open **Receipt** after a part refund | GST adds up to the price, refund listed, amount after refunds | Pass |
| A15 | Open the receipt at phone width | Nothing cut off | Pass |
| A16 | Change one letter in the receipt link | 403 | Automated |
| A17 | Set the customer's state to another state with `tax:` | IGST instead of CGST and SGST | Automated |
| A18 | Set `'inclusive' => false` | GST is added to the amount to pay | Automated |
| A19 | Set a wrong `RAZORPAY_GSTIN`, run `razorpay:doctor` | FAIL with an explanation | Automated |
| A20 | Refund, then open `storage/logs/laravel.log` | Receipt link from the refund listener | Pass |

## B. Razorpay Test Mode

Needs your test keys. Set `RAZORPAY_SIMULATE=false` first. To pay, choose **Netbanking** and any bank. A small window opens with **Success** and **Failure**.

| # | Do this | Expect | Result |
|---|---|---|---|
| B1 | `php artisan razorpay:doctor` | Razorpay accepts the keys: OK | |
| B2 | Pay, press **Success** | "Your seat is booked". Payment shows as captured in the Dashboard | Pass |
| B3 | Pay, press **Failure**, then close Checkout | Failure reason on the page | Pass |
| B4 | After B3, pay again and press **Success** | Same order becomes `paid` | Pass |
| B5 | Close Checkout without paying | Same page, button works again | Pass |
| B6 | Add `close-on-failure` to the button in `orders/pay.blade.php`, then repeat B3 | Checkout closes by itself | Pass |
| B7 | Add `redirect` to the button, then repeat B2 | Full-page Checkout, then back to the shop | Pass |
| B8 | Pay, and close the tab before it returns. Then `php artisan razorpay:reconcile` | "found 1 paid" | |
| B9 | Refund a paid order | `refunded` in the shop and in the Dashboard | Pass |
| B9b | Refund ₹100, then ₹50.50, of a ₹499 order | `partially_refunded`, ₹150.50 sent back, both in the Dashboard | Pass |
| B9c | Ask for more than is left | Refused, nothing changes | Pass |
| B9d | Pay with `invoice: true` | Link in `storage/logs/laravel.log`, invoice shows PAID | Pass |
| B9e | Open the receipt of a refunded order | Real refund IDs and amounts | Pass |
| B10 | Put a wrong key secret in `.env`, run doctor | FAIL with an explanation. Put the right one back | |
| B11 | With a tunnel: add the webhook, pay, close the tab early | Order becomes paid without reconcile | |
| B12 | Start paying, leave the bank window open, close Checkout | "Your payment is in progress" | |
| B13 | After B12, press **Success** in the bank window | Page changes to booked by itself | |
| B14 | Refund a payment from the Razorpay Dashboard | Shop shows `refunded` | |

B2 to B7 and B9 were run in Razorpay Test Mode on 28 December 2026, on Windows with PHP 8.4 and Laravel 13.
B2 and B4 used the `redirect` button. For B6, the bank window was blocked, which Razorpay reports as a failure.

Laravel 12.78 and PHP 8.3: all automated tests and the simulator part (A) pass there too.

B9 needs a second payment first: fees leave less than ₹499 from one.
