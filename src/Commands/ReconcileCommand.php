<?php

namespace RazorpayKit\Commands;

use Illuminate\Console\Command;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Models\Payment;
use RazorpayKit\Razorpay;
use Throwable;

class ReconcileCommand extends Command
{
    protected $signature = 'razorpay:reconcile {--hours=48 : How far back to look}';

    protected $description = 'Ask Razorpay about unpaid payments and fix any that were missed';

    public function handle(Razorpay $razorpay): int
    {
        $checked = $fixed = $errors = 0;

        Payment::query()
            ->whereIn('status', PaymentStatus::open())
            ->where('key_id', $razorpay->keyId())
            ->where('created_at', '>=', now()->subHours((int) $this->option('hours')))
            ->lazyById()
            ->each(function (Payment $payment) use ($razorpay, &$checked, &$fixed, &$errors) {
                $checked++;
                try {
                    if ($razorpay->sync($payment)->isPaid()) {
                        $fixed++;
                        $this->line("  {$payment->order_id} is paid ({$payment->formattedAmount()})");
                    }
                } catch (Throwable $e) {
                    $errors++;
                    report($e);
                    $this->components->error("{$payment->order_id}: {$e->getMessage()}");
                }
            });

        $this->components->info("Checked {$checked}, found {$fixed} paid, {$errors} errors.");

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
