<x-layouts.super-admin :title="$business->business_name ?: $business->name">
    <div>
        <x-text-link :href="route('super-admin.businesses.index')">Businesses</x-text-link>
        <h1 class="mt-3 break-words text-3xl font-semibold tracking-tight">{{ $business->business_name ?: $business->name }}</h1>
    </div>

    <dl class="grid gap-4 rounded-2xl border bg-white p-5 sm:grid-cols-2 lg:grid-cols-3 dark:bg-[#10291e]">
        @foreach ([
            'Owner' => $business->name,
            'Account email' => $business->email,
            'Plan' => $business->planName(),
            'Account status' => $business->accountStatus(),
            'Base currency' => $business->baseCurrency(),
            'Target currency' => $business->targetCurrency(),
            'Default currencies' => implode(', ', $business->preferredCurrencies()),
            'Joined' => $business->created_at?->copy()->setTimezone('Africa/Johannesburg')->format('d M Y') ?? '—',
            'Last activity' => $lastActivity?->setTimezone('Africa/Johannesburg')->format('d M Y, H:i') ?? '—',
            'Invoices' => $business->invoices_count,
            'Quotations' => $business->quotations_count,
            'Open failures' => $failureCount,
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                <dd class="mt-1 break-words font-medium">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="flex flex-wrap gap-3">
        <flux:button :href="route('super-admin.health.index', ['business_id' => $business->id])">View failures</flux:button>
        <flux:button :href="route('super-admin.audit.index', ['business_id' => $business->id])">View audit history</flux:button>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
    <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
        <h2 class="text-lg font-semibold">Lifetime access</h2>
        @if ($business->lifetime_access_granted_at)
            <p class="mt-3 text-sm">Granted {{ $business->lifetime_access_granted_at->copy()->setTimezone('Africa/Johannesburg')->format('d M Y') }}</p>
        @else
            <form method="POST" action="{{ route('super-admin.businesses.lifetime', $business) }}" class="mt-4 flex flex-col gap-3">
                @csrf
                <flux:textarea name="reason" label="Reason for Lifetime access" maxlength="500" rows="3" required />
                <div><flux:button type="submit" variant="primary">Grant Lifetime access</flux:button></div>
            </form>
        @endif
    </section>

    <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
        <h2 class="text-lg font-semibold">{{ $business->suspended_at ? 'Reactivate account' : 'Suspend account' }}</h2>
        <form method="POST" action="{{ route('super-admin.businesses.update', $business) }}" class="mt-4 flex flex-col gap-3">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ $business->suspended_at ? 'active' : 'suspended' }}" />
            <flux:textarea name="reason" label="Reason" maxlength="500" rows="3" required>{{ old('reason') }}</flux:textarea>
            <div><flux:button type="submit" :variant="$business->suspended_at ? 'primary' : 'danger'">{{ $business->suspended_at ? 'Reactivate account' : 'Suspend account' }}</flux:button></div>
        </form>
    </section>
    </div>

    <div class="grid gap-4 xl:grid-cols-2">
        @foreach (['Invoices' => [$invoices, 'invoice_number'], 'Quotations' => [$quotations, 'quotation_number']] as $heading => [$documents, $numberField])
            <section class="min-w-0 rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
                <h2 class="text-lg font-semibold">Recent {{ strtolower($heading) }}</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-zinc-600 dark:text-zinc-400">
                            <tr><th scope="col" class="py-2 pr-3">Number</th><th scope="col" class="py-2 pr-3">Issued</th><th scope="col" class="py-2 text-right">Total</th></tr>
                        </thead>
                        <tbody class="divide-y border-t">
                            @forelse ($documents as $document)
                                <tr>
                                    <td class="py-3 pr-3">
                                        {{ $document->{$numberField} }}
                                        @if ($heading === 'Invoices')
                                            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ ucfirst($document->status) }}</p>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-3 whitespace-nowrap">{{ $document->issue_date->format('d M Y') }}</td>
                                    <td class="py-3 text-right whitespace-nowrap">{{ $document->currency }} {{ number_format($document->total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-4 text-zinc-600 dark:text-zinc-400">No {{ strtolower($heading) }} recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.super-admin>
