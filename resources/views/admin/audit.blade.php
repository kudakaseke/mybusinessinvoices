<x-layouts.super-admin title="Audit Logs">
    <h1 class="text-3xl font-semibold tracking-tight">Audit Logs</h1>

    <form method="GET" action="{{ route('super-admin.audit.index') }}" class="flex flex-wrap items-end gap-3">
        <flux:input type="number" name="business_id" label="Business ID" min="1" :value="$filters['business_id'] ?? null" />
        <flux:input type="email" name="actor" label="Admin email" :value="$filters['actor'] ?? null" />
        <flux:select name="action" label="Action">
            <option value="">All actions</option>
            @foreach ($actions as $value => $label)
                <option value="{{ $value }}" @selected(($filters['action'] ?? null) === $value)>{{ $label }}</option>
            @endforeach
        </flux:select>
        <flux:input type="date" name="from" label="From" :value="$filters['from'] ?? null" />
        <flux:input type="date" name="to" label="To" :value="$filters['to'] ?? null" />
        <flux:button type="submit">Filter</flux:button>
    </form>

    <section class="rounded-2xl border bg-white p-5 dark:bg-[#10291e]">
        <ul class="divide-y">
            @forelse ($events as $event)
                <li class="py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-medium">{{ $actions[$event->action] ?? $event->action }}</p>
                            <p class="mt-1 break-words text-sm text-zinc-600 dark:text-zinc-400">{{ $event->actor_email }} · {{ $event->created_at->copy()->setTimezone('Africa/Johannesburg')->format('d M Y, H:i') }}</p>
                        </div>
                        @if ($event->business)
                            <x-text-link :href="route('super-admin.businesses.show', $event->business)">{{ $event->business->business_name ?: $event->business->name }}</x-text-link>
                        @endif
                    </div>
                    <p class="mt-3 break-words text-sm">{{ $event->reason }}</p>
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer font-medium">View changes</summary>
                        <pre class="mt-2 overflow-x-auto rounded-lg bg-zinc-100 p-3 text-xs dark:bg-zinc-900">{{ json_encode($event->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </details>
                </li>
            @empty
                <li class="py-5 text-sm text-zinc-600 dark:text-zinc-400">No administrative actions match these filters.</li>
            @endforelse
        </ul>
        @if ($events->hasPages())
            <div class="mt-4">{{ $events->links() }}</div>
        @endif
    </section>
</x-layouts.super-admin>
