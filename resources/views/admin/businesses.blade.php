<x-layouts.super-admin title="Businesses">
    <h1 class="text-3xl font-semibold tracking-tight">Businesses</h1>

    <form method="GET" action="{{ route('super-admin.businesses.index') }}" class="flex flex-wrap items-end gap-3">
        @foreach (['from', 'to'] as $date)
            @if (isset($filters[$date]))
                <input type="hidden" name="{{ $date }}" value="{{ $filters[$date] }}" />
            @endif
        @endforeach
        <flux:input type="search" name="search" label="Business, owner or email" :value="$search" maxlength="255" />
        <flux:select name="businesses" label="Accounts">
            @foreach (['all' => 'All businesses', 'new' => 'New sign-ups', 'verified' => 'Verified accounts', 'active' => 'With recorded activity', 'suspended' => 'Suspended'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </flux:select>
        <flux:button type="submit">Filter</flux:button>
    </form>

    <section class="min-w-0 rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-zinc-600 dark:text-zinc-400">
                    <tr>
                        @foreach (['Business', 'Owner', 'Plan', 'Status', 'Last activity', 'Invoices', 'Quotations'] as $heading)
                            <th scope="col" class="py-3 pr-4 whitespace-nowrap">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y border-t">
                    @forelse ($businesses as $business)
                        <tr>
                            <td class="py-3 pr-4"><x-text-link :href="route('super-admin.businesses.show', $business)">{{ $business->business_name ?: $business->name }}</x-text-link></td>
                            <td class="py-3 pr-4">{{ $business->name }}</td>
                            <td class="py-3 pr-4">{{ $business->planName() }}</td>
                            <td class="py-3 pr-4 whitespace-nowrap"><flux:badge size="sm" :color="$business->suspended_at ? 'amber' : 'zinc'">{{ $business->accountStatus() }}</flux:badge></td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $business->last_activity_at?->setTimezone('Africa/Johannesburg')->format('d M Y, H:i') ?? '—' }}</td>
                            <td class="py-3 pr-4 tabular-nums">{{ $business->invoices_count }}</td>
                            <td class="py-3 tabular-nums">{{ $business->quotations_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-zinc-600 dark:text-zinc-400">No businesses match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($businesses->hasPages())
            <div class="mt-4">{{ $businesses->links() }}</div>
        @endif
    </section>
</x-layouts.super-admin>
