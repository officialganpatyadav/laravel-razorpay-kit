@props(['title', 'refresh' => null])
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($refresh)
            <meta http-equiv="refresh" content="{{ $refresh }}">
        @endif
        <title>{{ $title }} | {{ config('app.name') }}</title>
        @vite('resources/css/app.css')
    </head>
    <body class="min-h-screen bg-stone-100 text-stone-900">
        <header class="border-b border-stone-300 bg-white">
            <nav class="mx-auto flex max-w-2xl justify-between px-4 py-4">
                <a href="{{ route('orders.create') }}" class="font-semibold">{{ config('app.name') }}</a>
                <a href="{{ route('orders.index') }}" class="underline underline-offset-4">All orders</a>
            </nav>
        </header>
        <main class="mx-auto max-w-2xl px-4 py-10">
            <h1 class="mb-6 text-3xl font-bold">{{ $title }}</h1>
            @if ($errors->any())
                <p role="alert" class="mb-6 rounded-lg bg-red-50 px-4 py-3 text-red-800">{{ $errors->first() }}</p>
            @endif
            {{ $slot }}
        </main>
    </body>
</html>
