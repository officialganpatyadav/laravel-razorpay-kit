<x-layout title="All orders">
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead><tr class="border-b border-stone-400"><th class="py-2 pr-4">Order</th><th class="pr-4">Name</th><th class="pr-4">Amount</th><th class="pr-4">Payment</th><th></th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    @php($payment = $order->razorpayPayments->sortByDesc('id')->first())
                    <tr class="border-b border-stone-300">
                        <td class="py-3 pr-4"><a class="underline underline-offset-4" href="{{ route('orders.show', $order) }}">#{{ $order->id }}</a></td>
                        <td class="pr-4">{{ $order->name }}</td>
                        <td class="pr-4">₹{{ number_format($order->total / 100) }}</td>
                        <td class="pr-4">{{ $payment ? str_replace('_', ' ', $payment->status->value) : 'not started' }}@if ($payment?->amount_refunded)<span class="block text-sm">₹{{ number_format($payment->amount_refunded / 100, 2) }} sent back</span>@endif</td>
                        <td class="text-right">
                            @if ($order->hasPaidWithRazorpay())
                                <form method="POST" action="{{ route('orders.refund', $order) }}" class="flex items-center justify-end gap-3">@csrf<input name="amount" type="number" min="1" step="0.01" placeholder="All" aria-label="Rupees to refund for order {{ $order->id }}, empty for all" class="w-20 rounded border border-stone-400 bg-white px-2 py-1"><button class="cursor-pointer font-semibold text-red-700 underline underline-offset-4">Refund</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6">No orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layout>
