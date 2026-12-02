<!DOCTYPE html><html lang="{{ str_replace('_', '-', app()->getLocale()) }}"><head>@include('partials.head')</head>
<body class="min-h-dvh bg-[#f3f6ef] text-[#13291f] dark:bg-[#0b2117] dark:text-white">
<div class="grid min-h-dvh lg:grid-cols-2">
<section class="hidden flex-col justify-between bg-[#0b2117] p-16 text-white lg:flex"><a href="{{ route('home') }}" class="text-xl" wire:navigate><x-app-logo on-dark /></a><div><p class="mb-6 text-xs tracking-[.2em] text-[#cbe7b4]">YOUR BUSINESS. IN GOOD ORDER.</p><h1 class="text-6xl leading-tight font-light tracking-tight">Make room<br>for your<br><span class="text-[#cbe7b4]">next chapter.</span></h1><p class="mt-8 max-w-sm text-sm leading-7 text-white/60">Invoices, quotations, clients, and expenses.<br>Your business, all together.</p></div><a href="{{ route('home') }}" class="text-xs text-white/60" wire:navigate>← Back to home</a></section>
<main class="flex items-start justify-center px-5 py-8 sm:items-center sm:px-6 sm:py-12">
    <div class="w-full max-w-sm">
        <a href="{{ route('home') }}" class="mx-auto mb-6 flex w-fit lg:hidden" wire:navigate>
            <x-app-logo />
        </a>
        {{ $slot }}
    </div>
</main>
</div>@fluxScripts</body></html>
