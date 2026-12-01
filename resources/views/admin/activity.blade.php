<x-layouts.super-admin :title="$title">
    <div>
        <x-text-link :href="route('super-admin.panel', ['period' => 'custom', 'from' => $from->toDateString(), 'to' => $to->toDateString()])">Overview</x-text-link>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight">{{ $title }}</h1>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</p>
    </div>

    <section class="min-w-0 rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-zinc-600 dark:text-zinc-400">
                    <tr><th class="py-3 pr-4" scope="col">Business</th><th class="py-3 pr-4" scope="col">Reference</th><th class="py-3 pr-4" scope="col">Date</th><th class="py-3" scope="col">Amount</th></tr>
                </thead>
                <tbody class="divide-y border-t">
                    @forelse ($records as $record)
                        <tr>
                            <td class="py-3 pr-4">{{ $record->business_name ?: $record->name }}</td>
                            <td class="py-3 pr-4">{{ $measure === 'receipts' ? 'RCT-' : '' }}{{ $record->reference }}</td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $measure === 'payments' ? \Carbon\CarbonImmutable::parse($record->occurred_at)->format('d M Y') : \Carbon\CarbonImmutable::parse($record->occurred_at, 'UTC')->setTimezone($timezone)->format('d M Y, H:i') }}</td>
                            <td class="py-3 whitespace-nowrap">{{ $record->amount === null ? '—' : $record->currency.' '.number_format($record->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-zinc-600 dark:text-zinc-400">No records in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($records->hasPages())
            <div class="mt-4">{{ $records->links() }}</div>
        @endif
    </section>
</x-layouts.super-admin>
