<?php

use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\User;

test('businesses can save their preferred currencies and use an international base currency', function () {
    $user = User::factory()->create(['usd_to_zwg_rate' => '27.5']);
    $this->actingAs($user)->get('/settings')->assertOk()
        ->assertSee('Add currency')->assertSee('ZWG — Zimbabwe Gold (ZiG)')->assertDontSee('value="ZWL"', false);

    $this->from('/settings')->put('/settings', [
        'base_currency' => 'EUR', 'target_currency' => 'GBP', 'exchange_rate' => '0.85',
        'default_tax_rate' => '0', 'default_currencies' => ['CAD'],
    ])->assertSessionHasNoErrors()->assertRedirect('/settings');

    $user->refresh();
    expect($user->default_currencies)->toBe(['CAD']);
    expect($user->base_currency)->toBe('EUR');
    expect($user->target_currency)->toBe('GBP');
    expect($user->exchange_rate)->toBe('0.850000');
    expect((float) $user->usd_to_zwg_rate)->toBe(27.5);
    foreach (['invoices', 'quotations'] as $kind) {
        $this->get('/'.$kind.'/create')->assertOk()
            ->assertSee('<option value="EUR" selected>', false)
            ->assertSeeInOrder(['Base · EUR — Euro', 'Target · GBP — Pound Sterling', 'CAD — Canadian Dollar', 'AUD — Australian Dollar'])
            ->assertDontSee('value="ZWL"', false);
    }

    Quotation::factory()->for($user)->create(['currency' => 'GBP', 'total' => '55.25']);
    Quotation::factory()->create(['currency' => 'GBP', 'total' => '9999.01']);
    foreach (['dashboard', 'reports', 'analytics'] as $overview) {
        $this->get('/'.$overview)->assertOk()->assertSeeInOrder(['EUR OVERVIEW', 'GBP OVERVIEW', 'CAD OVERVIEW'])
            ->assertSee('55.25')->assertDontSee('9,999.01');
    }
});

test('business settings reject an invalid preferred currency list', function (array $currencies, string $field) {
    $user = User::factory()->create(['default_currencies' => ['USD', 'ZWG']]);

    $this->actingAs($user)->from('/settings')->put('/settings', [
        'base_currency' => 'USD', 'target_currency' => 'ZWG', 'exchange_rate' => '26',
        'default_tax_rate' => '0', 'default_currencies' => $currencies,
    ])->assertSessionHasErrors($field)->assertRedirect('/settings');

    expect($user->fresh()->default_currencies)->toBe(['USD', 'ZWG']);
})->with([
    'unknown code' => [['USD', 'ZZZ'], 'default_currencies.1'],
    'retired code' => [['USD', 'ZWL'], 'default_currencies.1'],
    'duplicate code' => [['USD', 'USD'], 'default_currencies.1'],
    'no currency' => [[], 'default_currencies'],
]);

test('products expenses and reports use the selected international currency', function () {
    $user = User::factory()->create(['base_currency' => 'EUR', 'default_currencies' => ['EUR', 'GBP']]);
    Invoice::factory()->for($user)->create(['currency' => 'EUR', 'total' => '150.00']);
    Invoice::factory()->for($user)->create(['currency' => 'ZWL', 'total' => '700.00']);
    $this->actingAs($user);

    $this->get('/products/create')->assertOk()->assertSee('<option value="EUR" selected>', false);
    $this->post('/products', ['name' => 'Design', 'currency' => 'EUR', 'unit_price' => '150'])
        ->assertSessionHasNoErrors()->assertRedirect('/products');
    $this->assertDatabaseHas('products', ['user_id' => $user->id, 'name' => 'Design', 'currency' => 'EUR']);

    $this->post('/expenses', [
        'merchant' => 'Studio', 'description' => 'Office supplies', 'category' => 'Office',
        'expense_date' => today()->toDateString(), 'currency' => 'EUR', 'amount' => '12.34',
    ])->assertSessionHasNoErrors()->assertRedirect('/expenses');
    $this->assertDatabaseHas('expenses', ['user_id' => $user->id, 'currency' => 'EUR', 'amount' => '12.34']);

    $this->get('/statements')->assertOk()->assertViewHas('currency', 'EUR')
        ->assertViewHas('charged', 15000)->assertViewHas('expenseTotal', 1234);
    $this->get('/statements?currency=ZWL')->assertOk()->assertViewHas('charged', 70000);
    $this->get('/analytics?currency=EUR')->assertOk()->assertSee('<option value="EUR" selected>', false);
});

test('a stored ZWL setting falls back to the supported pair while historical invoices keep ZWL', function () {
    $user = User::factory()->create(['base_currency' => 'ZWL', 'target_currency' => 'USD', 'default_currencies' => ['ZWL']]);
    Invoice::factory()->for($user)->create(['currency' => 'ZWL', 'total' => '700.00']);
    $this->actingAs($user);

    $this->get('/invoices/create')->assertOk()->assertSee('<option value="ZWG" selected>', false)
        ->assertSeeInOrder(['Base · ZWG', 'Target · USD'])->assertDontSee('value="ZWL"', false);
    $this->get('/dashboard')->assertOk()->assertSee('ZWL OVERVIEW')->assertSee('700.00');
});
