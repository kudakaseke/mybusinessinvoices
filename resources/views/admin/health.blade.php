<x-layouts.super-admin title="System Health">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="text-3xl font-semibold tracking-tight">System Health</h1>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">Latest local backup · {{ $latestBackup?->format('d M Y, H:i') ?? 'No backup recorded' }}</p>
    </div>

    <form method="GET" action="{{ route('super-admin.health.index') }}" class="flex flex-wrap items-end gap-3">
        <flux:input type="number" name="business_id" label="Business ID" min="1" :value="$filters['business_id'] ?? null" />
        <flux:select name="channel" label="Failure source">
            <option value="">All sources</option>
            @foreach (['pdf' => 'PDF generation', 'email' => 'Email delivery', 'queue' => 'Background jobs'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['channel'] ?? null) === $value)>{{ $label }}</option>
            @endforeach
        </flux:select>
        <flux:select name="status" label="Status">
            @foreach (['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </flux:select>
        <flux:input type="date" name="from" label="From" :value="$filters['from'] ?? null" />
        <flux:input type="date" name="to" label="To" :value="$filters['to'] ?? null" />
        <flux:button type="submit">Filter</flux:button>
    </form>

    @if ($failures)
        <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
            <h2 class="text-lg font-semibold">Document failures</h2>
            <ul class="mt-4 divide-y border-t">
                @forelse ($failures as $failure)
                    <li class="py-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-medium">{{ $failure->channel === 'pdf' ? 'PDF generation' : 'Email delivery' }} · {{ ucfirst($failure->subject) }}{{ $failure->subject_id ? ' #'.$failure->subject_id : '' }}</p>
                                <p class="mt-1 break-all text-sm text-zinc-600 dark:text-zinc-400">{{ $failure->error_type }} · {{ $failure->created_at->copy()->setTimezone('Africa/Johannesburg')->format('d M Y, H:i') }}</p>
                            </div>
                            @if ($failure->business)
                                <x-text-link :href="route('super-admin.businesses.show', $failure->business)">{{ $failure->business->business_name ?: $failure->business->name }}</x-text-link>
                            @else
                                <span class="text-sm">Unassigned</span>
                            @endif
                        </div>
                        @if ($failure->resolved_at)
                            <flux:badge size="sm" color="green" class="mt-3">Resolved</flux:badge>
                        @else
                            <details class="mt-3">
                                <summary class="cursor-pointer text-sm font-medium">Review actions</summary>
                                <form method="POST" action="{{ route('super-admin.health.resolve', $failure) }}" class="mt-3 flex flex-wrap items-end gap-3">
                                    @csrf
                                    <flux:input name="reason" label="Reason" maxlength="500" required />
                                    @if ($failure->canRetry())
                                        <flux:button type="submit" :formaction="route('super-admin.health.retry', $failure)">Retry PDF</flux:button>
                                    @endif
                                    <flux:button type="submit" variant="outline">Mark resolved</flux:button>
                                </form>
                            </details>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-sm text-zinc-600 dark:text-zinc-400">No document failures match these filters.</li>
                @endforelse
            </ul>
            @if ($failures->hasPages())
                <div class="mt-4">{{ $failures->links() }}</div>
            @endif
        </section>
    @endif

    @if ($queueFailures)
        <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
            <h2 class="text-lg font-semibold">Failed background jobs</h2>
            <ul class="mt-4 divide-y border-t">
                @forelse ($queueFailures as $job)
                    <li class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                        <span class="break-all">{{ $job->queue }} · {{ $job->connection }} · {{ $job->error_type }}</span>
                        <span>{{ \Carbon\CarbonImmutable::parse($job->failed_at, 'UTC')->setTimezone('Africa/Johannesburg')->format('d M Y, H:i') }}</span>
                    </li>
                @empty
                    <li class="py-4 text-sm text-zinc-600 dark:text-zinc-400">No failed background jobs match these filters.</li>
                @endforelse
            </ul>
            @if ($queueFailures->hasPages())
                <div class="mt-4">{{ $queueFailures->links() }}</div>
            @endif
        </section>
    @endif

    <dl class="grid gap-3 rounded-2xl border bg-white p-5 text-sm sm:grid-cols-2 dark:bg-[#10291e]">
        <div><dt class="font-medium">WhatsApp</dt><dd class="mt-1 text-zinc-600 dark:text-zinc-400">Browser sharing · Provider delivery tracking pending</dd></div>
        <div><dt class="font-medium">Payment webhooks</dt><dd class="mt-1 text-zinc-600 dark:text-zinc-400">Payment gateway setup pending</dd></div>
    </dl>
</x-layouts.super-admin>
