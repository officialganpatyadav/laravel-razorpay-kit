<?php

namespace RazorpayKit\View;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use RazorpayKit\Http\ScriptController;
use RazorpayKit\Models\Payment;
use RazorpayKit\Razorpay;

class Button extends Component
{
    /** @var array<string, mixed> */
    public array $settings;

    /**
     * @param  bool  $closeOnFailure  Leave Checkout on the first failed attempt instead of letting the customer retry in it.
     * @param  bool  $redirect  Full-page Checkout. Use it for in-app browsers that block popups.
     * @param  array<string, mixed>  $options  Extra Checkout options.
     */
    public function __construct(
        public Payment $payment,
        Razorpay $razorpay,
        public bool $closeOnFailure = false,
        public bool $redirect = false,
        array $options = [],
    ) {
        $callback = route('razorpay.callback', $payment);

        $this->settings = [
            'src' => $razorpay->simulating() ? ScriptController::url('simulator') : 'https://checkout.razorpay.com/v1/checkout.js',
            'callback' => $callback,
            'status' => route('razorpay.status', $payment),
            'closeOnFailure' => $closeOnFailure,
            'simulator' => $razorpay->simulating() ? route('razorpay.simulator') : null,
            'options' => array_replace(
                ['theme' => ['color' => config('razorpay.checkout.theme_color')]],
                config('razorpay.checkout.options', []),
                $options,
                array_filter([
                    'key' => $razorpay->keyId(),
                    'order_id' => $payment->order_id,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'name' => config('razorpay.checkout.name'),
                    'image' => config('razorpay.checkout.image'),
                    'description' => $payment->description,
                    'prefill' => $payment->prefill,
                ]),
                $redirect ? ['redirect' => true, 'callback_url' => $callback] : [],
            ),
        ];
    }

    public function scriptUrl(): string
    {
        return ScriptController::url('button');
    }

    public function render(): View
    {
        return view('razorpay::components.button');
    }
}
