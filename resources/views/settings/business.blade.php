@php
    $currencies = \App\Currencies::options();
    $preferredCurrencies = $user->preferredCurrencies();
    $selectedCurrencies = array_values(array_unique(array_filter(
        (array) old('default_currencies', $preferredCurrencies),
        fn ($code) => is_string($code) && isset($currencies[$code]),
    )));
@endphp

<x-layouts.app title="Settings"><div class="mx-auto max-w-4xl">@include('partials.settings-heading')<x-save-errors /><form method="POST" enctype="multipart/form-data" action="{{ route('settings.update') }}" class="space-y-6 rounded-2xl border border-zinc-200 bg-white p-8 dark:border-zinc-700 dark:bg-[#10261c]">@csrf @method('PUT')
<fieldset id="features-to-show" class="space-y-4 border-b border-zinc-200 pb-6 dark:border-zinc-700">
    <legend class="text-xl font-light">Features to show</legend>
    <p class="text-sm text-zinc-500">Choose the features your business uses. Hidden features can be shown again anytime. Existing records are kept.</p>
    <div class="grid gap-4 md:grid-cols-3">
        @foreach(\App\Models\User::featureGroups() as $group => $features)
            <fieldset class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <legend class="px-1 text-sm font-semibold">{{ $group }}</legend>
                @foreach($features as $feature => $label)
                    @php($fieldName = $feature === 'quotations' ? 'quotations_enabled' : 'feature_preferences['.$feature.']')
                    @php($oldKey = $feature === 'quotations' ? 'quotations_enabled' : 'feature_preferences.'.$feature)
                    <input type="hidden" name="{{ $fieldName }}" value="0" />
                    <flux:checkbox :name="$fieldName" value="1" :label="$label" :checked="(bool) old($oldKey, $user->showsFeature($feature))" />
                @endforeach
            </fieldset>
        @endforeach
    </div>
    <flux:button type="submit" variant="primary">Save settings</flux:button>
</fieldset><h2 class="text-xl font-light">Business details</h2><div class="grid gap-5 md:grid-cols-2">@foreach(['business_name'=>'Business name','business_email'=>'Business email','business_phone'=>'Business phone','whatsapp_number'=>'WhatsApp number','website'=>'Website (optional)'] as $field=>$label)<flux:input :name="$field" :label="$label" :type="$field==='business_email'?'email':($field==='website'?'url':'text')" :readonly="$field === 'business_email'" :value="$field === 'business_email' ? ($user->business_email ?? $user->email) : old($field,$user->$field)" />@endforeach</div><flux:input name="business_logo" label="Business logo (optional, JPEG, max 2 MB)" type="file" accept="image/jpeg" />@if($user->business_logo_path)<p class="text-sm text-zinc-500">A logo is saved. Upload another to replace it.</p><flux:checkbox name="remove_business_logo" value="1" label="Remove business logo" />@endif<flux:textarea name="business_address" label="Business address">{{ old('business_address',$user->business_address) }}</flux:textarea>
<h2 class="pt-5 text-xl font-light">Invoice defaults</h2>
<p class="text-sm text-zinc-500">New invoices and quotations start in the base currency. Enter the amount of target currency equal to 1 unit of the base currency for the review estimate.</p>
<div class="grid gap-5 md:grid-cols-2">
    @foreach(['base_currency' => ['Base currency', $user->baseCurrency()], 'target_currency' => ['Target currency', $user->targetCurrency()]] as $field => [$label, $default])
        <flux:select :name="$field" :label="$label">
            @foreach(\App\Currencies::options($preferredCurrencies) as $code => $name)
                <option value="{{ $code }}" @selected(old($field, $user->$field ?? $default) === $code)>{{ $code }} — {{ $name }}</option>
            @endforeach
        </flux:select>
    @endforeach
    <flux:input type="number" name="exchange_rate" label="Exchange rate (1 base = target)" min="0.000001" step="0.000001" :value="old('exchange_rate', $user->exchangeRateForCurrencyPair())" required />
    <flux:input type="number" name="default_tax_rate" label="Default VAT (%)" min="0" max="100" step="0.01" :value="old('default_tax_rate', $user->default_tax_rate)" required />
</div>

<fieldset class="space-y-3" x-data="{ selectedCurrencies: @js($selectedCurrencies), currencyNames: @js($currencies) }">
    <legend class="text-sm font-semibold">Default currencies</legend>
    <p class="text-sm text-zinc-500">Keep at least one currency. These choices appear after the base and target currencies in currency menus.</p>
    <div class="max-w-md">
        <flux:select label="Add currency" x-ref="currencyPicker"
            x-on:change="if ($el.value && !selectedCurrencies.includes($el.value)) selectedCurrencies.push($el.value); $el.value = ''">
            <option value="">Choose a currency</option>
            @foreach($currencies as $code => $name)
                <option value="{{ $code }}" x-bind:disabled="selectedCurrencies.includes(@js($code))">{{ $code }} — {{ $name }}</option>
            @endforeach
        </flux:select>
    </div>
    <ul class="flex flex-wrap gap-2" aria-label="Selected currencies" aria-live="polite">
        <template x-for="code in selectedCurrencies" :key="code">
            <li class="inline-flex items-center gap-2 rounded-lg border border-zinc-200 py-1 pr-1 pl-3 text-sm dark:border-zinc-700">
                <input type="hidden" name="default_currencies[]" x-bind:value="code" />
                <span x-text="code + ' — ' + currencyNames[code]"></span>
                <button type="button" class="rounded-md px-2 py-1 text-zinc-500 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800"
                    x-bind:aria-label="'Remove ' + code"
                    x-on:click="selectedCurrencies = selectedCurrencies.filter(currency => currency !== code); $refs.currencyPicker.focus()">&times;</button>
            </li>
        </template>
    </ul>
</fieldset>


<fieldset class="space-y-3"><legend class="text-sm font-semibold">Payment reminders</legend><input type="hidden" name="payment_reminders_enabled" value="0" /><label class="flex items-start gap-3 text-sm"><input type="checkbox" name="payment_reminders_enabled" value="1" @checked(old('payment_reminders_enabled', $user->payment_reminders_enabled)) /><span>Automatically email overdue clients once a week.</span></label></fieldset><flux:button type="submit" variant="primary">Save settings</flux:button></form></div></x-layouts.app>
