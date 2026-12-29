<?php

namespace RazorpayKit\Http;

use Illuminate\Http\Request;
use RazorpayKit\Razorpay;
use Symfony\Component\HttpFoundation\Response;

class ScriptController
{
    public function __invoke(Request $request, Razorpay $razorpay, string $file): Response
    {
        abort_if($file === 'simulator' && ! $razorpay->simulating(), 404);

        $response = response(file_get_contents(self::path($file)), 200, ['Content-Type' => 'text/javascript; charset=utf-8']);
        $response->setPublic()->setMaxAge(31536000);

        return $response;
    }

    public static function url(string $file): string
    {
        return route('razorpay.script', ['file' => $file, 'v' => substr(md5_file(self::path($file)), 0, 8)]);
    }

    private static function path(string $file): string
    {
        return __DIR__."/../../resources/js/{$file}.js";
    }
}
