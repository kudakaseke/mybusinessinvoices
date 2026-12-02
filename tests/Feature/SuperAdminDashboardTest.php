<?php

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Quotation;
use App\Models\SuperAdmin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $admin = SuperAdmin::factory()->create();
    $this->actingAs($admin, 'super-admin')->withSession([
        'password_hash_super-admin' => Auth::guard('super-admin')->hashPasswordForCookie($admin->password),
    ]);
    Auth::shouldUse('web');

    $this->travelTo(CarbonImmutable::parse('2026-12-01 13:00', 'Africa/Johannesburg'));
    Storage::fake('backups');
    config(['business-backups.path' => Storage::disk('backups')->path('')]);
});

test('every sidebar item opens its own admin page and highlights the current item', function () {
    $pages = [
        'super-admin.panel' => 'auth.super-admin-panel',
        'super-admin.businesses.index' => 'admin.businesses',
        'super-admin.billing.index' => 'admin.billing',
        'super-admin.health.index' => 'admin.health',
        'super-admin.audit.index' => 'admin.audit',
    ];

    $links = array_map(fn (string $name): string => 'href="'.route($name).'"', array_keys($pages));
    foreach ($pages as $name => $view) {
        $response = $this->get(route($name))->assertOk()->assertViewIs($view)->assertSeeInOrder($links, false);

        expect($response->getContent())->toMatch('/href="'.preg_quote(route($name), '/').'"\s+aria-current="page"/');
    }

    $this->get(route('super-admin.billing.index'))
        ->assertSeeText('Subscriptions & Billing')
        ->assertSee('Subscription billing setup pending.')
        ->assertDontSee('Business invoiced volume');
});

test('subscriptions counts Free and Lifetime businesses including suspended accounts', function () {
    $url = route('super-admin.billing.index');
    $this->get($url)->assertOk()->assertViewHas('freeCount', 0)->assertViewHas('lifetimeCount', 0);

    User::factory()->count(3)->create();
    User::factory()->create(['lifetime_access_granted_at' => now()]);
    User::factory()->create(['lifetime_access_granted_at' => now(), 'suspended_at' => now()]);

    $this->get($url)->assertOk()->assertSee('Businesses by plan')
        ->assertViewHas('freeCount', 3)->assertViewHas('lifetimeCount', 2);
});

test('admin sees a business currency pair and separates invoice and quotation amounts by their actual currency', function () {
    $business = User::factory()->create(['base_currency' => 'EUR', 'target_currency' => 'GBP', 'default_currencies' => ['CAD']]);
    Invoice::factory()->for($business)->create(['currency' => 'EUR', 'total' => '501.15']);
    Quotation::factory()->for($business)->create(['currency' => 'GBP', 'total' => '310.20']);
    Quotation::factory()->for($business)->create(['currency' => 'CAD', 'total' => '120.45']);

    $this->get(route('super-admin.businesses.show', $business))->assertOk()
        ->assertSeeInOrder(['Base currency', 'EUR', 'Target currency', 'GBP', 'Default currencies', 'CAD'])
        ->assertSee('EUR 501.15')->assertSee('GBP 310.20');

    $this->get(route('super-admin.panel'))->assertOk()
        ->assertSeeInOrder(['Business invoiced volume', '501.15', 'Business quoted volume', '120.45', '310.20'])
        ->assertViewHas('quotedVolume', fn ($volume): bool => $volume->pluck('currency')->all() === ['CAD', 'GBP']);
});

test('the dashboard shows business activity and keeps invoiced totals separate by currency', function () {
    $this->travel(-8)->days();
    $previousBusiness = User::factory()->create(['business_name' => 'Previous Business']);
    Invoice::factory()->for($previousBusiness)->create(['currency' => 'USD', 'total' => '999.00']);
    $this->travel(8)->days();

    $firstBusiness = User::factory()->create(['business_name' => 'Maple Studio']);
    $secondBusiness = User::factory()->unverified()->create(['business_name' => 'Acacia Supply']);
    $firstInvoice = Invoice::factory()->for($firstBusiness)->create(['currency' => 'USD', 'total' => '100.10']);
    Invoice::factory()->for($firstBusiness)->create(['currency' => 'USD', 'total' => '50.25']);
    Invoice::factory()->for($secondBusiness)->create(['currency' => 'ZWG', 'total' => '80.75']);
    Quotation::factory()->for($firstBusiness)->create();
    InvoicePayment::factory()->for($firstInvoice)->create();
    InvoicePayment::factory()->for($firstInvoice)->create()->delete();

    $response = $this->get(route('super-admin.panel', ['period' => '7d']))
        ->assertOk()
        ->assertSee('Maple Studio')
        ->assertSee('Acacia Supply')
        ->assertSee('Business invoiced volume')
        ->assertSee('150.35')
        ->assertSee('80.75')
        ->assertSee('Subscription billing setup pending.')
        ->assertDontSee('999.00')
        ->assertDontSee('231.10')
        ->assertViewHas('businessCounts', ['all' => 3, 'new' => 2, 'verified' => 2, 'active' => 2])
        ->assertViewHas('invoiceCount', 3)
        ->assertViewHas('quotationCount', 1)
        ->assertViewHas('receiptCount', 1);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->viewData('invoicedVolume')->pluck('currency')->all())->toBe(['USD', 'ZWG']);
});

test('the directory can filter by recorded activity and search by business name', function () {
    $matchingBusiness = User::factory()->create(['business_name' => 'Maple Studio']);
    $inactiveBusiness = User::factory()->create(['business_name' => 'Maple Holdings']);
    $unrelatedBusiness = User::factory()->create(['business_name' => 'Acacia Supply']);
    Invoice::factory()->for($matchingBusiness)->create();
    Invoice::factory()->for($unrelatedBusiness)->create();

    $this->get(route('super-admin.panel', ['period' => 'today', 'businesses' => 'active', 'search' => 'maple']))
        ->assertOk()
        ->assertSee($matchingBusiness->business_name)
        ->assertDontSee($inactiveBusiness->business_name)
        ->assertDontSee($unrelatedBusiness->business_name)
        ->assertViewHas('businesses', fn ($businesses) => $businesses->total() === 1);
});

test('custom date filters follow the Johannesburg calendar and reject reversed date ranges', function () {
    User::factory()->create(['business_name' => 'Day Before', 'created_at' => '2026-11-30 21:59:59']);
    User::factory()->create(['business_name' => 'Start of Day', 'created_at' => '2026-11-30 22:00:00']);

    $this->get(route('super-admin.panel', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-01', 'businesses' => 'new']))
        ->assertOk()
        ->assertSee('Start of Day')
        ->assertDontSee('Day Before')
        ->assertViewHas('businessCounts', fn (array $counts) => $counts['new'] === 1);

    $this->from(route('super-admin.panel'))->get(route('super-admin.panel', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-11-30']))
        ->assertRedirect(route('super-admin.panel'))
        ->assertSessionHasErrors('to');
});

test('system health shows queue counts and the latest completed backup without exposing job payloads', function () {
    config(['queue.default' => 'database', 'queue.failed.driver' => 'database-uuids']);
    $queueJob = [
        'queue' => 'invoice-mail', 'payload' => '{"private":"Customer payload"}', 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
    ];
    DB::table('jobs')->insert([$queueJob, array_replace($queueJob, ['reserved_at' => now()->timestamp])]);
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'invoice-mail',
        'payload' => '{"private":"Customer payload"}', 'exception' => 'Private exception details',
        'failed_at' => '2026-12-01 07:13:00',
    ]);
    Storage::disk('backups')->put('20261130-020000-abcddcba/manifest.json', '{}');
    Storage::disk('backups')->put('20261201-020000-11111111/database.sql', 'partial backup');

    $this->get(route('super-admin.panel'))
        ->assertOk()
        ->assertViewHas('waitingJobs', 1)
        ->assertViewHas('failedJobCount', 1)
        ->assertSee('invoice-mail')
        ->assertSee('30 Nov 2026, 04:00')
        ->assertDontSee('Customer payload')
        ->assertDontSee('Private exception details');
});
