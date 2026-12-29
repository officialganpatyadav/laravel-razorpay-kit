<?php

use Illuminate\Support\Facades\Route;
use RazorpayKit\Http\CallbackController;
use RazorpayKit\Http\ReceiptController;
use RazorpayKit\Http\ScriptController;
use RazorpayKit\Http\SimulatorController;
use RazorpayKit\Http\StatusController;
use RazorpayKit\Http\WebhookController;

// Outside the "web" group on purpose: no CSRF token is needed, so no 419 errors.
Route::prefix(config('razorpay.path'))->name('razorpay.')->group(function () {
    Route::post('webhook', WebhookController::class)->name('webhook');
    Route::post('callback/{payment}', CallbackController::class)
        ->middleware(\Illuminate\Routing\Middleware\SubstituteBindings::class)->name('callback');
    Route::get('status/{payment}', StatusController::class)
        ->middleware([\Illuminate\Routing\Middleware\SubstituteBindings::class, 'throttle:30,1'])->name('status');
    Route::get('receipt/{payment}', ReceiptController::class)
        ->middleware([\Illuminate\Routing\Middleware\ValidateSignature::relative(), \Illuminate\Routing\Middleware\SubstituteBindings::class, 'throttle:30,1'])->name('receipt');
    Route::post('simulator', SimulatorController::class)->name('simulator');
    Route::get('{file}.js', ScriptController::class)->whereIn('file', ['button', 'simulator'])->name('script');
});
