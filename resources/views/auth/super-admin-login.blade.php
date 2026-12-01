<x-layouts.auth.card title="Super admin sign-in | My Invoice Tracker">
    <div class="flex flex-col gap-6">
        <x-auth-header title="Super admin sign-in" description="Enter your email and password to receive a confirmation code." />

        <form method="POST" action="{{ route('super-admin.authenticate') }}" class="flex flex-col gap-6">
            @csrf
            <flux:input name="email" label="Email address" type="email" maxlength="255" autocomplete="username" required autofocus />
            <flux:input name="password" label="Password" type="password" maxlength="72" autocomplete="current-password" required />
            <flux:button type="submit" variant="primary">Email me a code</flux:button>
        </form>
    </div>
</x-layouts.auth.card>
