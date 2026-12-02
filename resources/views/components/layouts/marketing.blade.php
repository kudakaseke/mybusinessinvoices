@props(['title' => 'My Invoice Tracker'])
<!DOCTYPE html>
<html lang="en" class="scroll-smooth motion-reduce:scroll-auto">
<head>
    @include('partials.head')
</head>
<body class="bg-[#f6f8f3] font-sans text-[#10281d]">
    <div class="border-b border-[#d9e1d4] bg-white text-[#0b2117]">
        <header class="mx-auto flex max-w-7xl flex-col items-center gap-2 px-3 pt-2 pb-3 sm:px-6 md:flex-row md:justify-between md:gap-5 md:py-4 lg:px-12">
            <a href="{{ route('home') }}" class="shrink-0" aria-label="My Invoice Tracker home">
                <x-app-logo class="min-h-20" :follow-theme="false" />
            </a>
            <nav class="flex w-full max-w-md items-center justify-between gap-0 text-xs whitespace-nowrap min-[320px]:gap-1 sm:gap-5 sm:text-sm md:w-auto md:max-w-none md:justify-start md:gap-8" aria-label="Main navigation">
                @foreach (['home' => 'Home', 'features' => 'Features', 'pricing' => 'Pricing'] as $page => $label)
                    <a href="{{ $page === 'home' ? route('home') : route('home').'#'.$page }}" @if(request()->routeIs($page)) aria-current="page" @endif class="inline-flex min-h-11 items-center px-0.5 min-[320px]:px-1 md:px-0 {{ request()->routeIs($page) ? 'font-semibold text-[#103b26]' : '' }}">{{ $label }}</a>
                @endforeach
                @auth
                    <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center rounded-full bg-[#103b26] px-2.5 text-white sm:px-6 sm:py-3">Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center px-0.5 min-[320px]:px-1 md:px-0">Sign in</a>
                    <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center rounded-full bg-[#103b26] px-2.5 text-white sm:px-6 sm:py-3">Sign up</a>
                @endauth
            </nav>
        </header>
    </div>
    <main>{{ $slot }}</main>
    <footer class="mx-auto flex max-w-7xl flex-wrap justify-between gap-5 border-t border-[#d9e1d4] px-6 py-8 text-xs text-[#667466] lg:px-12">
        <span>My Invoice Tracker</span>
        <span>Invoices · Payments · Expenses · Reports</span>
    </footer>
</body>
</html>
