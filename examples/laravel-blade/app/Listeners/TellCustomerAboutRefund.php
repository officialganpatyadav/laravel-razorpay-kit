<?php

namespace App\Listeners;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RazorpayKit\Events\PaymentRefunded;

/** Laravel finds this by itself. It runs for every full or part refund. */
class TellCustomerAboutRefund
{
    public function handle(PaymentRefunded $event): void
    {
        $order = $event->payment->payable;

        if (! $order instanceof Order) {
            return;
        }

        $receipt = $event->payment->receiptUrl();
        DB::afterCommit(fn () => Log::info("Receipt with refund for order #{$order->id}: {$receipt}"));

        // YOUR REFUND NOTIFICATION CODE GOES HERE: email, SMS, WhatsApp and so on.
        //
        // Notification::route('mail', $order->email)
        //     ->notify((new OrderRefunded($order))->afterCommit());
    }
}
