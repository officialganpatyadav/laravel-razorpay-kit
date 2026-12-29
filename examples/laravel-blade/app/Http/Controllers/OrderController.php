<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RazorpayKit\Exceptions\RazorpayException;
use RazorpayKit\Facades\Razorpay;

// A demo: a real app also checks that the order belongs to the logged-in user,
// and lets only staff open the list or refund.
class OrderController extends Controller
{
    private const PRICE = 49900; // ₹499 in paise

    public function create(): View
    {
        return view('orders.create', ['price' => self::PRICE]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email'],
            'seats' => ['required', 'integer', 'between:1,6'],
        ]);

        // The server decides the total. Never take it from the form.
        $order = Order::create($data + ['total' => self::PRICE * $data['seats']]);

        return redirect()->route('orders.pay', $order);
    }

    public function pay(Order $order): View|RedirectResponse
    {
        if ($order->hasPaidWithRazorpay()) {
            return redirect()->route('orders.show', $order);
        }

        $payment = $order->payWithRazorpay(
            paise: $order->total,
            description: "Pottery workshop, {$order->seats} seat(s)",
            prefill: ['name' => $order->name, 'email' => $order->email],
            successUrl: route('orders.show', $order),
            failureUrl: route('orders.pay', $order),
            invoice: true,
        );

        return view('orders.pay', compact('order', 'payment'));
    }

    public function show(Order $order): View
    {
        $payment = $order->razorpayPayments()->latest('id')->first();

        // The webhook updates this too. Asking here also works where no webhook can reach.
        if ($payment?->status->inProgress()) {
            rescue(fn () => $payment->sync());
            $order->refresh();
        }

        return view('orders.show', compact('order', 'payment'));
    }

    public function index(): View
    {
        return view('orders.index', ['orders' => Order::with('razorpayPayments')->latest('id')->limit(50)->get()]);
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        // Empty means all that is left.
        $rupees = $request->validate(['amount' => ['nullable', 'decimal:0,2', 'min:1']])['amount'] ?? null;

        try {
            $order->razorpayPayments()->whereNotNull('paid_at')->firstOrFail()
                ->refund($rupees === null ? null : Razorpay::toPaise($rupees));
        } catch (RazorpayException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back();
    }
}
