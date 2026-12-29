<x-layout title="Pottery workshop">
    <p class="mb-8 max-w-prose">A two-hour class on the wheel. Clay, tools and firing are included. ₹{{ $price / 100 }} per seat.</p>
    <form method="POST" action="{{ route('orders.store') }}" class="grid max-w-sm gap-5">
        @csrf
        <label class="grid gap-1 font-medium">Name
            <input name="name" value="{{ old('name') }}" required autocomplete="name" class="rounded-lg border border-stone-400 bg-white px-3 py-2 font-normal">
        </label>
        <label class="grid gap-1 font-medium">Email
            <input name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="rounded-lg border border-stone-400 bg-white px-3 py-2 font-normal">
        </label>
        <label class="grid gap-1 font-medium">Seats
            <input name="seats" type="number" min="1" max="6" value="{{ old('seats', 1) }}" required class="w-24 rounded-lg border border-stone-400 bg-white px-3 py-2 font-normal">
        </label>
        <button class="cursor-pointer rounded-lg bg-stone-900 px-5 py-3 font-semibold text-white hover:bg-stone-700">Continue to payment</button>
    </form>
</x-layout>
