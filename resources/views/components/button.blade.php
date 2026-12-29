@if ($payment->isPaid())
    <p {{ $attributes->merge(['class' => 'inline-flex items-center rounded-lg bg-green-50 px-5 py-3 font-semibold text-green-800']) }}>Paid {{ $payment->formattedAmount() }}</p>
@else
    <button type="button" data-razorpay="{{ json_encode($settings) }}" {{ $attributes->merge(['class' => 'inline-flex cursor-pointer items-center justify-center rounded-lg bg-blue-600 px-5 py-3 font-semibold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:cursor-wait disabled:opacity-60']) }}>{{ $slot->isEmpty() ? 'Pay '.$payment->formattedAmount() : $slot }}</button>
    @once
        <script src="{{ $scriptUrl() }}" defer></script>
    @endonce
@endif
