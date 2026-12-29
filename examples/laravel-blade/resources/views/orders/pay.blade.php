<x-layout title="Payment">
    @if ($payment->error_description)
        <div role="alert" class="mb-6 rounded-lg bg-red-50 px-4 py-3 text-red-800">
            <p>Last attempt failed: {{ Str::finish($payment->error_description, '.') }} You can try again.</p>
            <p class="mt-2">If money left your account, do not pay again. Your order is updated by itself when the bank confirms.</p>
        </div>
    @endif
    <dl class="mb-8 grid max-w-sm grid-cols-2 gap-y-2">
        <dt>Order</dt><dd class="text-right">#{{ $order->id }}</dd>
        <dt>Seats</dt><dd class="text-right">{{ $order->seats }}</dd>
        <dt class="font-semibold">Total</dt><dd class="text-right font-semibold">{{ $payment->formattedAmount() }}</dd>
    </dl>

    <x-razorpay-button :payment="$payment" />
</x-layout>
