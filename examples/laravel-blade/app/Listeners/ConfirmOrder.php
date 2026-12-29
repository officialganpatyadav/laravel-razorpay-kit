<?php

namespace App\Listeners;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RazorpayKit\Events\PaymentPaid;

/** Laravel finds this by itself. It runs once per payment. */
class ConfirmOrder
{
    public function handle(PaymentPaid $event): void
    {
        $order = $event->payment->payable;

        if (! $order instanceof Order) {
            return;
        }

        $order->forceFill(['confirmed_at' => now()])->save();

        // The invoice link goes to storage/logs/laravel.log. After the commit, because it asks
        // Razorpay, and rescue() because a missing link must not undo the payment.
        DB::afterCommit(fn () => rescue(fn () => Log::info("Razorpay invoice for order #{$order->id}: ".($event->payment->invoiceUrl() ?? 'none'))));

        // YOUR NOTIFICATION CODE GOES HERE: email, SMS, WhatsApp and so on.
        // Queue it with afterCommit(), so a mail problem cannot undo the payment:
        //
        // Notification::route('mail', $order->email)
        //     ->notify((new OrderConfirmed($order))->afterCommit());
    }
}
