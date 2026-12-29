<?php

namespace RazorpayKit\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RazorpayKit\Models\Payment;
use RazorpayKit\Razorpay;
use RazorpayKit\Signature;
use RazorpayKit\Simulator;

class SimulatorController
{
    public function __invoke(Request $request, Razorpay $razorpay, Simulator $simulator): JsonResponse
    {
        abort_unless($razorpay->simulating(), 404);

        $payment = Payment::where('order_id', $request->input('order_id'))->firstOrFail();
        $attempt = $simulator->attempt($payment->order_id, in_array($request->input('result'), ['success', 'pending'], true) ? $request->input('result') : 'failed', $request->input('method') === 'card' ? 'card' : 'upi');

        if ($attempt['status'] === 'created') {
            return response()->json(['pending' => true]);
        }

        return response()->json($attempt['captured'] ? [
            'razorpay_payment_id' => $attempt['id'],
            'razorpay_order_id' => $payment->order_id,
            'razorpay_signature' => Signature::sign("{$payment->order_id}|{$attempt['id']}", $razorpay->keySecret()),
        ] : [
            'error' => [
                'code' => $attempt['error_code'],
                'description' => $attempt['error_description'],
                'metadata' => ['payment_id' => $attempt['id'], 'order_id' => $payment->order_id],
            ],
        ]);
    }
}
