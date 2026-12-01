<x-layouts.super-admin title="Subscriptions & Billing">
    <h1 class="text-3xl font-semibold tracking-tight">Subscriptions &amp; Billing</h1>

    <div class="grid gap-4 sm:grid-cols-2">
        <section class="rounded-2xl border bg-white p-5 sm:p-6 dark:bg-[#10291e]">
            <h2 class="text-lg font-semibold">Businesses by plan</h2>
            <dl class="mt-4 grid grid-cols-2 gap-4 border-t pt-4">
                <div>
                    <dt class="text-sm font-medium">Free</dt>
                    <dd class="mt-2 text-3xl font-semibold tabular-nums">{{ number_format($freeCount) }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium">Lifetime</dt>
                    <dd class="mt-2 text-3xl font-semibold tabular-nums">{{ number_format($lifetimeCount) }}</dd>
                </div>
            </dl>
            <x-text-link :href="route('super-admin.businesses.index')" class="mt-4 inline-block text-sm">Manage businesses</x-text-link>
        </section>

        <section class="rounded-2xl border bg-white p-5 sm:p-6 dark:bg-[#10291e]">
            <h2 class="text-lg font-semibold">Platform revenue</h2>
            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">Subscription billing setup pending.</p>
        </section>
    </div>
</x-layouts.super-admin>
