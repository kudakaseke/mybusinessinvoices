<x-layouts.super-admin title="Super admin overview">
        <section id="overview" aria-labelledby="overview-title" class="flex scroll-mt-6 flex-col gap-5">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 id="overview-title" class="text-3xl font-semibold tracking-tight sm:text-4xl">Super admin overview</h1>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $from->format('d M Y') }}@if (!$from->isSameDay($to)) – {{ $to->format('d M Y') }}@endif
                    </p>
                </div>
                <nav aria-label="Reporting period" class="flex flex-wrap gap-2">
                    @foreach (['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days'] as $value => $label)
                        <flux:button :href="route('super-admin.panel', ['period' => $value])" size="sm" :variant="$period === $value ? 'primary' : 'outline'" :aria-current="$period === $value ? 'true' : null">{{ $label }}</flux:button>
                    @endforeach
                </nav>
            </div>

            <form method="GET" action="{{ route('super-admin.panel') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="period" value="custom" />
                <flux:input name="from" type="date" label="From" :value="$from->toDateString()" required />
                <flux:input name="to" type="date" label="To" :value="$to->toDateString()" required />
                <flux:button type="submit">Apply dates</flux:button>
            </form>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($businessFilters as $filter => $label)
                    <a href="{{ route('super-admin.businesses.index', $dateQuery + ['businesses' => $filter]) }}"
                       @class(['min-w-0 rounded-2xl border bg-white p-4 hover:border-emerald-700 sm:p-5 dark:bg-[#10291e]', 'ring-1 ring-emerald-700' => $businessFilter === $filter])>
                        <p class="text-sm font-medium">{{ $label }}</p>
                        <p class="mt-3 text-3xl font-semibold tracking-tight tabular-nums">{{ number_format($businessCounts[$filter]) }}</p>
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ in_array($filter, ['all', 'verified'], true) ? 'All time' : 'Selected period' }}</p>
                    </a>
                @endforeach
            </div>
        </section>

        <section id="businesses" aria-labelledby="businesses-title" class="scroll-mt-6 rounded-2xl border bg-white p-5 sm:p-6 dark:bg-[#10291e]">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="businesses-title" class="text-xl font-semibold">Businesses</h2>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $businessFilters[$businessFilter] }} · {{ number_format($businesses->total()) }}</p>
                </div>
                <form method="GET" action="{{ route('super-admin.panel') }}#businesses" class="flex w-full items-end gap-2 sm:w-auto">
                    @foreach ($periodQuery + ['businesses' => $businessFilter] as $field => $value)
                        <input type="hidden" name="{{ $field }}" value="{{ $value }}" />
                    @endforeach
                    <flux:input name="search" type="search" label="Business or owner" :value="$search" maxlength="255" class="min-w-0" />
                    <flux:button type="submit">Search</flux:button>
                </form>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-zinc-600 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="py-3 pr-4">Business</th>
                            <th scope="col" class="py-3 pr-4">Status</th>
                            <th scope="col" class="py-3 whitespace-nowrap">Joined</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y border-t">
                        @forelse ($businesses as $business)
                            <tr>
                                <td class="max-w-sm py-3 pr-4 break-words">
                                    <x-text-link :href="route('super-admin.businesses.show', $business)">{{ $business->business_name ?: $business->name }}</x-text-link>
                                    @if ($business->business_name && $business->name !== $business->business_name)
                                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $business->name }}</p>
                                    @endif
                                </td>
                                <td class="py-3 pr-4">
                                    @if ($business->suspended_at)
                                        <flux:badge size="sm" color="amber">Suspended</flux:badge>
                                    @elseif (!$business->email_verified_at)
                                        <flux:badge size="sm" color="amber">Email pending</flux:badge>
                                    @elseif (!$business->business_profile_completed_at)
                                        <flux:badge size="sm" color="zinc">Setup pending</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="green">Setup complete</flux:badge>
                                    @endif
                                </td>
                                <td class="py-3 whitespace-nowrap">{{ $business->created_at?->copy()->setTimezone($timezone)->format('d M Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-zinc-600 dark:text-zinc-400">No businesses match this view.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($businesses->hasPages())
                <div class="mt-4">{{ $businesses->links() }}</div>
            @endif
        </section>

        <section id="billing" aria-labelledby="billing-title" class="flex scroll-mt-6 flex-col gap-4">
            <h2 id="billing-title" class="text-xl font-semibold">Billing and document activity</h2>
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ([
                    ['Business invoiced volume', $invoicedVolume, 'No invoices in this period.'],
                    ['Business quoted volume', $quotedVolume, 'No quotations in this period.'],
                ] as [$heading, $volumes, $emptyMessage])
                <div class="rounded-2xl bg-[#123622] p-5 text-white sm:p-6">
                    <h3 class="font-semibold">{{ $heading }}</h3>
                    @if ($volumes->isEmpty())
                        <p class="mt-4 text-sm text-emerald-50">{{ $emptyMessage }}</p>
                    @else
                        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($volumes as $volume)
                                <div class="min-w-0 rounded-xl border border-white/20 p-4">
                                    <dt class="text-sm font-medium text-emerald-100">{{ $volume->currency }}</dt>
                                    <dd class="mt-2 break-words text-2xl font-semibold tabular-nums">{{ number_format($volume->amount, 2) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </div>
                @endforeach
                <div class="rounded-2xl border bg-white p-5 sm:p-6 lg:col-span-2 dark:bg-[#10291e]">
                    <h3 class="font-semibold">Platform revenue</h3>
                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Subscription billing setup pending.</p>
                    <x-text-link :href="route('super-admin.billing.index')" class="mt-3 inline-block text-sm">View subscription billing</x-text-link>
                </div>
            </div>
            <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold">Payments received by businesses</h3>
                    <x-text-link :href="route('super-admin.activity', ['measure' => 'payments'] + $dateQuery)">View payments</x-text-link>
                </div>
                @if ($paymentTotals->isEmpty())
                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">No dated payments in this period.</p>
                @else
                    <dl class="mt-3 flex flex-wrap gap-x-8 gap-y-3">
                        @foreach ($paymentTotals as $payment)
                            <div><dt class="text-sm">{{ $payment->currency }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($payment->amount, 2) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Payment receipts recorded · {{ number_format($receiptCount) }}</p>
            </section>
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                @foreach (['invoices' => ['Invoices created', $invoiceCount], 'quotations' => ['Quotations created', $quotationCount], 'receipts' => ['Receipt emails sent', $receiptSentCount], 'failures' => ['Unresolved failures', $openFailureCount]] as $measure => [$label, $count])
                    <a href="{{ $measure === 'failures' ? route('super-admin.health.index', $dateQuery) : route('super-admin.activity', ['measure' => $measure] + $dateQuery) }}"
                       class="rounded-xl border bg-white p-4 hover:border-emerald-700 dark:bg-[#10291e]">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</p>
                        <p class="mt-2 text-2xl font-semibold tabular-nums">{{ number_format($count) }}</p>
                    </a>
                @endforeach
            </div>
        </section>

        <section id="system-health" aria-labelledby="system-health-title" class="scroll-mt-6 rounded-2xl border bg-white p-5 sm:p-6 dark:bg-[#10291e]">
            <h2 id="system-health-title" class="text-xl font-semibold">System health</h2>
            <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                <div class="border-t pt-3">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">Jobs in queue</dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums">{{ $waitingJobs === null ? 'Unavailable' : number_format($waitingJobs) }}</dd>
                </div>
                <div class="border-t pt-3">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">Failed jobs</dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums">{{ $failedJobCount === null ? 'Unavailable' : number_format($failedJobCount) }}</dd>
                </div>
                <div class="border-t pt-3">
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">Latest local backup</dt>
                    <dd class="mt-1 text-lg font-semibold">{{ $latestBackup?->format('d M Y, H:i') ?? 'No backup recorded' }}</dd>
                </div>
            </dl>
            @if ($failedJobCount !== null)
                <h3 class="mt-6 text-sm font-semibold">Recent failed jobs</h3>
                <ul class="mt-2 divide-y border-t text-sm">
                    @forelse ($recentFailures as $failure)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                            <span class="break-all">{{ $failure->queue }} <span class="text-zinc-600 dark:text-zinc-400">· {{ $failure->connection }}</span></span>
                            <time datetime="{{ $failure->failed_at->toIso8601String() }}" class="text-zinc-600 dark:text-zinc-400">{{ $failure->failed_at->format('d M Y, H:i') }}</time>
                        </li>
                    @empty
                        <li class="py-3 text-zinc-600 dark:text-zinc-400">No failed jobs recorded.</li>
                    @endforelse
                </ul>
            @endif
        </section>
</x-layouts.super-admin>
