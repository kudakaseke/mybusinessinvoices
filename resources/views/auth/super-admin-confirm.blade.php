<x-layouts.auth.card title="Confirm super admin sign-in | My Invoice Tracker">
    <div class="flex flex-col gap-6">
        <x-auth-header title="Confirm your sign-in" description="Enter the six-digit code sent to your admin email address." />

        <form method="POST" action="{{ route('super-admin.confirm') }}" class="flex flex-col gap-6">
            @csrf
            <flux:input name="code" label="Confirmation code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus />
            <flux:button type="submit" variant="primary">Confirm sign-in</flux:button>
        </form>

        <p class="text-center text-sm"><x-text-link href="{{ route('super-admin.login') }}">Start over</x-text-link></p>
    </div>
</x-layouts.auth.card>
