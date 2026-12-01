<?php

use App\DocumentPdf;
use App\Mail\BusinessDocumentMail;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PlatformFailure;
use App\Models\Quotation;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Symfony\Component\Mailer\Exception\TransportException;

function useOperationsAdmin($test, SuperAdmin $admin): void
{
    $test->actingAs($admin, 'super-admin')->withSession([
        'password_hash_super-admin' => Auth::guard('super-admin')->hashPasswordForCookie($admin->password),
    ]);
    Auth::shouldUse('web');
}

test('business users cannot access admin operations or changes', function () {
    $owner = User::factory()->create();
    $failure = PlatformFailure::factory()->create(['business_id' => $owner->id]);
    $this->actingAs($owner);

    foreach ([
        route('super-admin.businesses.index'),
        route('super-admin.businesses.show', $owner),
        route('super-admin.billing.index'),
        route('super-admin.health.index'),
        route('super-admin.audit.index'),
        route('super-admin.activity', ['measure' => 'invoices', 'from' => today()->toDateString(), 'to' => today()->toDateString()]),
    ] as $url) {
        $this->get($url)->assertForbidden();
    }

    $this->patch(route('super-admin.businesses.update', $owner), ['status' => 'suspended', 'reason' => 'Test'])->assertForbidden();
    $this->post(route('super-admin.businesses.lifetime', $owner), ['reason' => 'Test'])->assertForbidden();
    $this->post(route('super-admin.health.retry', $failure), ['reason' => 'Test'])->assertForbidden();
    $this->post(route('super-admin.health.resolve', $failure), ['reason' => 'Test'])->assertForbidden();
    $this->assertDatabaseEmpty('admin_audit_logs');
});

test('admins can grant Lifetime access once and see only the selected business documents', function () {
    $owner = User::factory()->create(['suspended_at' => now()]);
    Invoice::factory()->for($owner)->create(['invoice_number' => 'INV-SELECTED', 'customer_name' => 'Private customer']);
    Quotation::factory()->for($owner)->create(['quotation_number' => 'QUO-SELECTED']);
    Invoice::factory()->create(['invoice_number' => 'INV-OTHER-BUSINESS']);
    Quotation::factory()->create(['quotation_number' => 'QUO-OTHER-BUSINESS']);
    useOperationsAdmin($this, SuperAdmin::factory()->create());

    $profile = route('super-admin.businesses.show', $owner);
    $this->get($profile)->assertOk()
        ->assertSee('Grant Lifetime access')
        ->assertSee('Reactivate account')
        ->assertSee('INV-SELECTED')->assertSee('QUO-SELECTED')
        ->assertDontSee('INV-OTHER-BUSINESS')->assertDontSee('QUO-OTHER-BUSINESS')
        ->assertDontSee('Private customer')
        ->assertSee(route('super-admin.health.index', ['business_id' => $owner->id]))
        ->assertSee(route('super-admin.audit.index', ['business_id' => $owner->id]));

    $grant = route('super-admin.businesses.lifetime', $owner);
    $this->post($grant)->assertSessionHasErrors('reason');
    $this->post($grant, ['reason' => 'Approved lifetime access'])->assertRedirect($profile);
    $this->post($grant, ['reason' => 'Duplicate submission'])->assertRedirect($profile);
    expect($owner->fresh()->planName())->toBe('Lifetime')
        ->and($owner->fresh()->suspended_at)->not->toBeNull();
    $this->assertDatabaseCount('admin_audit_logs', 1);
    $this->get(route('super-admin.audit.index', ['business_id' => $owner->id, 'action' => 'business.lifetime_granted']))
        ->assertOk()->assertSee('Approved lifetime access');

    $this->get($profile)->assertOk()->assertSee('Granted')->assertDontSee('Grant Lifetime access');
    $this->patch(route('super-admin.businesses.update', $owner), ['status' => 'active', 'reason' => 'Review complete'])->assertRedirect($profile);
    expect($owner->fresh()->planName())->toBe('Lifetime');
    $this->get(route('super-admin.businesses.index', ['search' => $owner->email]))->assertOk()->assertSee('Lifetime');
});

test('the business directory shows counts and status changes require a reason and record one audit event', function () {
    $admin = SuperAdmin::factory()->create();
    $owner = User::factory()->create(['business_name' => 'Maple Studio', 'business_profile_completed_at' => now()]);
    Invoice::factory()->for($owner)->count(2)->create();
    Quotation::factory()->for($owner)->create();
    useOperationsAdmin($this, $admin);

    $this->get(route('super-admin.businesses.index', ['search' => $owner->email]))
        ->assertOk()->assertSee('Maple Studio')
        ->assertViewHas('businesses', fn ($list) => $list->total() === 1 && $list->first()->invoices_count === 2 && $list->first()->quotations_count === 1);
    $this->get(route('super-admin.businesses.show', $owner))->assertOk()->assertSee('Suspend account');
    $statusUrl = route('super-admin.businesses.update', $owner);
    $this->patch($statusUrl, ['status' => 'suspended'])->assertSessionHasErrors('reason');
    $this->assertDatabaseEmpty('admin_audit_logs');

    $suspend = ['status' => 'suspended', 'reason' => 'Confirmed account review'];
    $this->patch($statusUrl, $suspend)->assertRedirect(route('super-admin.businesses.show', $owner));
    $this->patch($statusUrl, $suspend)->assertRedirect();
    expect($owner->fresh()->suspended_at)->not->toBeNull();
    $this->assertDatabaseCount('admin_audit_logs', 1);

    $this->actingAs($owner->fresh(), 'web')->get(route('dashboard'))->assertForbidden();
    useOperationsAdmin($this, $admin);
    $this->patch($statusUrl, ['status' => 'active', 'reason' => 'Review complete'])->assertRedirect();
    expect($owner->fresh()->suspended_at)->toBeNull();
    $this->actingAs($owner->fresh(), 'web')->get(route('dashboard'))->assertOk();

    useOperationsAdmin($this, $admin);
    $this->get(route('super-admin.audit.index', [
        'business_id' => $owner->id, 'actor' => $admin->email, 'action' => 'business.suspended',
        'from' => today('Africa/Johannesburg')->toDateString(), 'to' => today('Africa/Johannesburg')->toDateString(),
    ]))->assertOk()->assertSee('Confirmed account review')->assertDontSee('Review complete');
    $this->assertDatabaseHas('admin_audit_logs', ['action' => 'business.reactivated', 'business_id' => $owner->id, 'reason' => 'Review complete']);
});

test('a suspended owner cannot sign in with a valid password', function () {
    $owner = User::factory()->create(['suspended_at' => now()]);

    Volt::test('auth.login')->set('email', $owner->email)->set('password', 'password')->call('login')->assertHasErrors('email');
    $this->assertGuest('web');
});

test('pdf failures are attributed to the business and a successful retry never sends mail', function () {
    $owner = User::factory()->create();
    $invoice = Invoice::factory()->for($owner)->create();
    $this->mock(DocumentPdf::class)->shouldReceive('render')->once()->andThrow(new RuntimeException('Private error detail'));

    $this->actingAs($owner)->get(route('documents.download', ['invoices', $invoice->id]))->assertServerError();
    $failure = PlatformFailure::sole();
    expect($failure->business_id)->toBe($owner->id)
        ->and($failure->subject_id)->toBe($invoice->id)
        ->and($failure->error_type)->toBe('RuntimeException');

    $admin = SuperAdmin::factory()->create();
    useOperationsAdmin($this, $admin);
    $this->get(route('super-admin.health.index', ['business_id' => $owner->id]))
        ->assertOk()->assertSee('RuntimeException')->assertSee('Retry PDF')->assertDontSee('Private error detail');
    Mail::fake();
    $this->mock(DocumentPdf::class)->shouldReceive('render')->once()->andReturn('%PDF-preview');
    $retryUrl = route('super-admin.health.retry', $failure);
    $this->post($retryUrl, ['reason' => 'Renderer checked'])->assertRedirect();
    expect($failure->fresh()->resolved_at)->not->toBeNull();
    $this->post($retryUrl, ['reason' => 'Accidental second click'])->assertConflict();
    $this->assertDatabaseCount('admin_audit_logs', 1);
    $this->assertDatabaseHas('admin_audit_logs', ['action' => 'failure.retried', 'reason' => 'Renderer checked', 'business_id' => $owner->id]);
    Mail::assertNothingSent();
});

test('receipt sends are tracked separately and failed email deliveries cannot be replayed by an admin', function () {
    $owner = User::factory()->create();
    $invoice = Invoice::factory()->for($owner)->create([
        'customer_email' => 'private-customer@example.test', 'currency' => 'USD', 'total' => '500.00',
    ]);
    $payment = InvoicePayment::factory()->for($invoice)->create(['amount' => '25.00', 'paid_on' => today('Africa/Johannesburg')]);
    $receipt = route('receipts.show', $payment);
    $send = route('receipts.email', $payment);

    Mail::fake();
    $this->actingAs($owner)->from($receipt)->post($send)->assertRedirect($receipt);
    Mail::assertSent(BusinessDocumentMail::class);
    Mail::shouldReceive('to')->once()->andThrow(new TransportException('Private SMTP details'));
    $this->from($receipt)->post($send)->assertSessionHasErrors('email');
    $failure = PlatformFailure::sole();
    expect($failure->channel)->toBe('email');

    useOperationsAdmin($this, SuperAdmin::factory()->create());
    $dates = ['from' => today('Africa/Johannesburg')->toDateString(), 'to' => today('Africa/Johannesburg')->toDateString()];
    $this->get(route('super-admin.panel', ['period' => 'today']))
        ->assertOk()->assertViewHas('receiptSentCount', 1)->assertViewHas('openFailureCount', 1)
        ->assertViewHas('paymentTotals', fn ($totals) => (float) $totals->sole()->amount === 25.0)
        ->assertSee('500.00');
    $this->get(route('super-admin.activity', ['measure' => 'receipts'] + $dates))
        ->assertOk()->assertSee('RCT-'.$payment->id)->assertDontSee($invoice->customer_email);
    $this->get(route('super-admin.activity', ['measure' => 'payments'] + $dates))
        ->assertOk()->assertSee('USD 25.00')->assertDontSee($invoice->customer_email);
    $this->post(route('super-admin.health.retry', $failure), ['reason' => 'Check delivery'])->assertConflict();
    $this->post(route('super-admin.health.resolve', $failure), ['reason' => 'SMTP status checked'])->assertRedirect();
    $this->assertDatabaseHas('admin_audit_logs', ['action' => 'failure.resolved', 'reason' => 'SMTP status checked']);
});

test('system health lists queue failure types while protecting payload and exception details', function () {
    config(['queue.failed.driver' => 'database-uuids']);
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'mail',
        'payload' => 'Secret job payload', 'exception' => 'RuntimeException: Private SMTP details', 'failed_at' => now(),
    ]);
    useOperationsAdmin($this, SuperAdmin::factory()->create());

    $this->get(route('super-admin.health.index', ['channel' => 'queue']))
        ->assertOk()->assertSee('RuntimeException')->assertDontSee('Private SMTP details')->assertDontSee('Secret job payload');
});
