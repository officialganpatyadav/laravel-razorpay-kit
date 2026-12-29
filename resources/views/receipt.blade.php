@php
    use RazorpayKit\Models\Payment;
    use RazorpayKit\Tax;

    $money = fn (int $paise) => Payment::money($paise, $payment->currency);
    $rows = function (int $paise) use ($tax) {
        $split = Tax::split($paise, $tax);
        $half = $tax['rate'] / 2;

        return ['Taxable value' => $split['taxable']] + ($tax['igst']
            ? ["IGST {$tax['rate']}%" => $split['igst']]
            : ["CGST {$half}%" => $split['cgst'], "SGST/UTGST {$half}%" => $split['sgst']]);
    };
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Receipt {{ $payment->payment_id }}</title>
    <style>
        body { margin: 0; padding: 2rem 1rem; background: #f5f5f4; color: #1c1917; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 40rem; margin: auto; padding: 2rem; background: #fff; border: 1px solid #d6d3d1; border-radius: .5rem; }
        h1 { margin: 0; font-size: 1.5rem; }
        h2 { margin: 2rem 0 .5rem; font-size: 1.125rem; }
        p { margin: .25rem 0; overflow-wrap: anywhere; }
        header, .parties { display: flex; flex-wrap: wrap; gap: 1rem 2rem; justify-content: space-between; }
        .parties { margin-top: 2rem; }
        .parties > div { flex: 1 1 14rem; }
        table { width: 100%; border-collapse: collapse; }
        th { font-weight: 400; text-align: left; overflow-wrap: anywhere; }
        td { text-align: right; white-space: nowrap; vertical-align: top; }
        th, td { padding: .5rem 0; border-bottom: 1px solid #e7e5e4; }
        .total th, .total td { font-weight: 700; }
        small { display: block; color: #57534e; }
        button { padding: .5rem 1rem; border: 1px solid #78716c; border-radius: .375rem; background: #fff; font: inherit; cursor: pointer; }
        @media print { body { padding: 0; background: #fff; } main { padding: 0; border: 0; } button { display: none; } }
    </style>
</head>
<body>
<main>
    <header>
        <div>
            <h1>Receipt</h1>
            <p>{{ $payment->paid_at->format('j F Y') }}</p>
        </div>
        <div><button type="button" onclick="print()">Print</button></div>
    </header>

    <div class="parties">
        <div>
            <p><strong>{{ $tax['name'] ?? config('razorpay.checkout.name') }}</strong></p>
            @if ($tax['address'] ?? null)<p>{{ $tax['address'] }}</p>@endif
            @if ($tax['gstin'] ?? null)<p>GSTIN {{ $tax['gstin'] }}</p>@endif
        </div>
        <div>
            <p><strong>{{ $payment->prefill['name'] ?? 'Customer' }}</strong></p>
            @if ($payment->prefill['email'] ?? null)<p>{{ $payment->prefill['email'] }}</p>@endif
            @if ($tax['customer_gstin'] ?? null)<p>GSTIN {{ $tax['customer_gstin'] }}</p>@endif
            @if ($tax['state'] ?? null)<p>Place of supply: {{ Tax::STATES[$tax['state']] }} ({{ $tax['state'] }})</p>@endif
        </div>
    </div>

    <h2>Payment</h2>
    <table>
        <tr>
            <th>{{ $payment->description ?? 'Payment' }}@if ($tax['code'] ?? null)<small>HSN/SAC {{ $tax['code'] }}</small>@endif</th>
            <td>{{ $payment->formattedAmount() }}</td>
        </tr>
        @if ($tax)
            @foreach ($rows($payment->amount) as $label => $paise)
                <tr><th>{{ $label }}</th><td>{{ $money($paise) }}</td></tr>
            @endforeach
        @endif
        <tr class="total"><th>Paid{{ $tax ? ', including GST' : '' }}</th><td>{{ $payment->formattedAmount() }}</td></tr>
    </table>

    @if ($payment->amount_refunded)
        <h2>Refunds</h2>
        <table>
            @foreach ($refunds as $refund)
                <tr>
                    <th>{{ \Illuminate\Support\Carbon::createFromTimestamp($refund['created_at'], config('app.timezone'))->format('j F Y') }}<small>{{ $refund['id'] }}</small></th>
                    <td>{{ $money($refund['amount']) }}</td>
                </tr>
            @endforeach
            <tr class="total"><th>Total sent back</th><td>{{ $money($payment->amount_refunded) }}</td></tr>
            @if ($tax)
                @foreach ($rows($payment->amount_refunded) as $label => $paise)
                    <tr><th>{{ $label }} in the refund</th><td>{{ $money($paise) }}</td></tr>
                @endforeach
            @endif
            <tr class="total"><th>Paid after refunds</th><td>{{ $money($payment->amount - $payment->amount_refunded) }}</td></tr>
        </table>
    @endif

    <h2>Reference</h2>
    <p>Payment ID {{ $payment->payment_id }}</p>
    <p>Order ID {{ $payment->order_id }}</p>
</main>
</body>
</html>
