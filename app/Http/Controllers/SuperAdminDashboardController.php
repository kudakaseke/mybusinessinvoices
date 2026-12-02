<?php

namespace App\Http\Controllers;

use App\BusinessBackups;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PlatformFailure;
use App\Models\Quotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuperAdminDashboardController extends Controller
{
    private const TIMEZONE = 'Africa/Johannesburg';

    private const BUSINESS_FILTERS = [
        'all' => 'Business accounts',
        'new' => 'New sign-ups',
        'verified' => 'Verified accounts',
        'active' => 'Businesses with activity',
    ];

    public function __invoke(Request $request, BusinessBackups $backups): View
    {
        $today = CarbonImmutable::today(self::TIMEZONE);
        $filters = $request->validate([
            'period' => ['sometimes', Rule::in(['today', '7d', '30d', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
            'businesses' => ['sometimes', Rule::in(array_keys(self::BUSINESS_FILTERS))],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $period = $filters['period'] ?? '30d';
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            '7d' => [$today->subDays(6), $today],
            'custom' => [CarbonImmutable::parse($filters['from'], self::TIMEZONE), CarbonImmutable::parse($filters['to'], self::TIMEZONE)],
            default => [$today->subDays(29), $today],
        };
        $range = [$from->utc(), $to->endOfDay()->utc()];
        $periodQuery = ['period' => $period] + ($period === 'custom' ? ['from' => $from->toDateString(), 'to' => $to->toDateString()] : []);

        $accountCounts = User::toBase()->selectRaw(
            'COUNT(*) AS total, COUNT(email_verified_at) AS verified, COUNT(CASE WHEN created_at BETWEEN ? AND ? THEN 1 END) AS signups',
            $range,
        )->first();
        $recordedActivity = ActivityLog::whereBetween('created_at', $range);
        $businessCounts = [
            'all' => (int) $accountCounts->total,
            'new' => (int) $accountCounts->signups,
            'verified' => (int) $accountCounts->verified,
            'active' => $recordedActivity->distinct()->count('user_id'),
        ];

        $businessFilter = $filters['businesses'] ?? 'all';
        $search = $filters['search'] ?? '';
        $directory = User::query();
        match ($businessFilter) {
            'new' => $directory->whereBetween('created_at', $range),
            'verified' => $directory->whereNotNull('email_verified_at'),
            'active' => $directory->whereIn('id', (clone $recordedActivity)->select('user_id')),
            default => $directory,
        };
        $businesses = $directory->when($search !== '', fn ($query) => $query->where(
            fn ($names) => $names->whereLike('business_name', '%'.$search.'%')->orWhereLike('name', '%'.$search.'%'),
        ))->latest()->latest('id')->paginate(10, [
            'id', 'name', 'business_name', 'email_verified_at', 'business_profile_completed_at', 'suspended_at', 'created_at',
        ])->appends($periodQuery + ['businesses' => $businessFilter, 'search' => $search])->fragment('businesses');

        $invoicedVolume = Invoice::whereBetween('created_at', $range)->toBase()
            ->selectRaw('currency, COUNT(*) AS invoice_count, SUM(total) AS amount')
            ->groupBy('currency')->orderBy('currency')->get();
        $invoiceCount = $invoicedVolume->sum('invoice_count');
        $quotedVolume = Quotation::whereBetween('created_at', $range)->toBase()
            ->selectRaw('currency, COUNT(*) AS quotation_count, SUM(total) AS amount')
            ->groupBy('currency')->orderBy('currency')->get();
        $quotationCount = $quotedVolume->sum('quotation_count');
        $receiptCount = InvoicePayment::whereBetween('created_at', $range)->count();
        $receiptSentCount = ActivityLog::where('action', 'receipt_emailed')->whereBetween('created_at', $range)->count();
        $paymentTotals = InvoicePayment::where('paid_on', '>=', $from->toDateString())->where('paid_on', '<', $to->addDay()->toDateString())
            ->join('invoices', 'invoice_payments.invoice_id', '=', 'invoices.id')->toBase()
            ->selectRaw('invoices.currency, SUM(invoice_payments.amount) AS amount')
            ->groupBy('invoices.currency')->orderBy('invoices.currency')->get();
        $openFailureCount = PlatformFailure::whereNull('resolved_at')->whereBetween('created_at', $range)->count();

        $queue = config('queue.connections.'.config('queue.default'));
        $waitingJobs = match ($queue['driver'] ?? null) {
            'database' => DB::connection($queue['connection'])->table($queue['table'])->whereNull('reserved_at')->count(),
            'sync' => 0,
            default => null,
        };
        $failedJobCount = null;
        $recentFailures = collect();
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $failedJobs = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'));
            $failedJobCount = $failedJobs->count();
            $openFailureCount += (clone $failedJobs)->whereBetween('failed_at', $range)->count();
            $recentFailures = $failedJobs->latest('failed_at')->latest('id')->limit(5)->get(['queue', 'connection', 'failed_at'])
                ->each(fn (object $job) => $job->failed_at = CarbonImmutable::parse($job->failed_at, 'UTC')->setTimezone(self::TIMEZONE));
        }
        $latestBackup = $backups->latestCompletedAt()?->setTimezone(self::TIMEZONE);
        $businessFilters = self::BUSINESS_FILTERS;
        $timezone = self::TIMEZONE;
        $dateQuery = ['from' => $from->toDateString(), 'to' => $to->toDateString()];

        return view('auth.super-admin-panel', compact(
            'period', 'periodQuery', 'from', 'to', 'timezone', 'businessFilters', 'businessCounts', 'businessFilter',
            'businesses', 'search', 'invoiceCount', 'quotationCount', 'receiptCount', 'invoicedVolume', 'quotedVolume',
            'receiptSentCount', 'paymentTotals', 'openFailureCount', 'dateQuery', 'waitingJobs', 'failedJobCount', 'recentFailures', 'latestBackup',
        ));
    }

    public function activity(Request $request, string $measure): View
    {
        $dates = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = CarbonImmutable::parse($dates['from'], self::TIMEZONE);
        $to = CarbonImmutable::parse($dates['to'], self::TIMEZONE);

        [$title, $query, $dateColumn] = match ($measure) {
            'invoices' => ['Invoices created', DB::table('invoices as records')->selectRaw('records.invoice_number AS reference, records.currency, records.total AS amount, records.created_at AS occurred_at'), 'records.created_at'],
            'quotations' => ['Quotations created', DB::table('quotations as records')->selectRaw('records.quotation_number AS reference, records.currency, records.total AS amount, records.created_at AS occurred_at'), 'records.created_at'],
            'receipts' => ['Receipt emails sent', DB::table('activity_logs as records')->where('records.action', 'receipt_emailed')->selectRaw('records.record_id AS reference, NULL AS currency, NULL AS amount, records.created_at AS occurred_at'), 'records.created_at'],
            'payments' => ['Payments received by businesses', DB::table('invoice_payments as records')->join('invoices', 'invoices.id', '=', 'records.invoice_id')
                ->whereNull('records.deleted_at')->selectRaw('invoices.invoice_number AS reference, invoices.currency, records.amount, records.paid_on AS occurred_at'), 'records.paid_on'],
        };
        $payments = $measure === 'payments';
        $start = $payments ? $from->toDateString() : $from->utc();
        $until = $payments ? $to->addDay()->toDateString() : $to->addDay()->utc();
        $records = $query->join('users', 'users.id', '=', $payments ? 'invoices.user_id' : 'records.user_id')
            ->addSelect(['users.business_name', 'users.name'])
            ->where($dateColumn, '>=', $start)->where($dateColumn, '<', $until)
            ->orderByDesc($dateColumn)->orderByDesc('records.id')->paginate(20)->withQueryString();
        $timezone = self::TIMEZONE;

        return view('admin.activity', compact('title', 'records', 'from', 'to', 'measure', 'timezone'));
    }
}
