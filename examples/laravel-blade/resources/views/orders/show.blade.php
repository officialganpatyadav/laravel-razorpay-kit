@php($status = $payment?->status)
<x-layout :title="match (true) {
    $status === RazorpayKit\Enums\PaymentStatus::Refunded => 'Order refunded',
    $order->confirmed_at !== null => 'Your seat is booked',
    (bool) $status?->inProgress() => 'Your payment is in progress',
    default => 'Order not paid',
}" :refresh="$status?->inProgress() ? 5 : null">
    @if ($status?->inProgress())
        <p role="status" class="mb-6 rounded-lg bg-amber-50 px-4 py-3 text-amber-900">We are waiting for your bank. This page updates by itself, so you can also close it.</p>
    @endif
    <dl class="grid max-w-md grid-cols-[auto_1fr] gap-x-8 gap-y-2">
        <dt>Order</dt><dd>#{{ $order->id }}, {{ $order->seats }} seat(s)</dd>
        <dt>Name</dt><dd>{{ $order->name }}</dd>
        @if ($payment)
            <dt>Amount</dt><dd>{{ $payment->formattedAmount() }}</dd>
            <dt>Payment</dt><dd>{{ str_replace('_', ' ', $status->value) }}</dd>
            <dt>Payment ID</dt><dd class="break-all">{{ $payment->payment_id ?? 'None yet' }}</dd>
        @endif
    </dl>
    @if ($payment?->isPaid())
        <a href="{{ $payment->receiptUrl() }}" class="mt-8 inline-block font-semibold underline underline-offset-4">Receipt</a>
    @endif
    @if ($status === RazorpayKit\Enums\PaymentStatus::Pending)
        <p class="mt-8">Did not finish paying? <a href="{{ route('orders.pay', $order) }}" class="font-semibold underline underline-offset-4">Try again</a></p>
    @elseif (! $payment?->isPaid() && ! $status?->inProgress())
        <a href="{{ route('orders.pay', $order) }}" class="mt-8 inline-block font-semibold underline underline-offset-4">Go to payment</a>
    @endif
</x-layout>
