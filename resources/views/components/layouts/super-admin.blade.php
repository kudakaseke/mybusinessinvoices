@props(['title' => 'Super admin'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title.' | My Invoice Tracker'])
</head>
<body class="min-h-screen bg-[#f2f5ee] text-[#142b20] antialiased dark:bg-[#0b1f16] dark:text-zinc-100">
    <div class="min-h-screen lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]">
        <aside class="bg-[#0b2117] px-5 py-4 text-white lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col lg:gap-8 lg:px-5 lg:py-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('super-admin.panel') }}" class="flex items-center gap-3 text-sm font-semibold">
                    <img src="{{ asset('myit-app-icon.png') }}" alt="" class="size-9 rounded-xl" width="36" height="36" />
                    My Invoice Tracker
                </a>
                <form method="POST" action="{{ route('super-admin.logout') }}" class="lg:hidden">
                    @csrf
                    <button type="submit" class="rounded-lg border border-white/25 px-3 py-2 text-sm hover:bg-white/10">Sign out</button>
                </form>
            </div>

            <nav aria-label="Super admin" class="mt-4 flex flex-wrap gap-2 text-sm lg:mt-0 lg:grid">
                @foreach ([
                    ['Overview', route('super-admin.panel'), 'super-admin.panel', 'super-admin.activity'],
                    ['Businesses', route('super-admin.businesses.index'), 'super-admin.businesses.*'],
                    ['Subscriptions & Billing', route('super-admin.billing.index'), 'super-admin.billing.*'],
                    ['System Health', route('super-admin.health.index'), 'super-admin.health.*'],
                    ['Audit Logs', route('super-admin.audit.index'), 'super-admin.audit.index'],
                ] as $item)
                    @php
                        [$label, $href, $match] = $item;
                        $current = request()->routeIs($match, $item[3] ?? $match);
                    @endphp
                    <a href="{{ $href }}" @if ($current) aria-current="page" @endif
                       @class(['rounded-lg px-3 py-2 font-medium', 'bg-[#cce4ba] text-[#10271c]' => $current, 'text-emerald-50 hover:bg-white/10' => !$current])>{{ $label }}</a>
                @endforeach
            </nav>

            <form method="POST" action="{{ route('super-admin.logout') }}" class="mt-auto hidden lg:block">
                @csrf
                <button type="submit" class="w-full rounded-lg border border-white/25 px-3 py-2 text-sm hover:bg-white/10">Sign out</button>
            </form>
        </aside>

        <main class="mx-auto flex w-full min-w-0 max-w-7xl flex-col gap-7 px-5 py-8 sm:px-8 lg:py-12">
            <x-auth-session-status :status="session('status')" />
            @if ($errors->any())
                <x-save-errors />
            @endif
            {{ $slot }}
        </main>
    </div>
    @fluxScripts
</body>
</html>
