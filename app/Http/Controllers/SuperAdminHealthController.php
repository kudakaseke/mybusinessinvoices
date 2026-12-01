<?php

namespace App\Http\Controllers;

use App\BusinessBackups;
use App\DocumentPdf;
use App\Models\AdminAuditLog;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PlatformFailure;
use App\Models\Quotation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class SuperAdminHealthController extends Controller
{
    public function index(Request $request, BusinessBackups $backups): View
    {
        $filters = $request->validate([
            'business_id' => ['nullable', 'integer', 'min:1'],
            'channel' => ['nullable', 'in:pdf,email,queue'],
            'status' => ['nullable', 'in:open,resolved,all'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $channel = $filters['channel'] ?? null;
        $status = $filters['status'] ?? 'open';
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'], 'Africa/Johannesburg')->utc() : null;
        $until = isset($filters['to']) ? CarbonImmutable::parse($filters['to'], 'Africa/Johannesburg')->addDay()->utc() : null;
        $failures = $channel === 'queue' ? null : PlatformFailure::with('business:id,name,business_name')
            ->when($channel, fn ($query) => $query->where('channel', $channel))
            ->when($status === 'open', fn ($query) => $query->whereNull('resolved_at'))
            ->when($status === 'resolved', fn ($query) => $query->whereNotNull('resolved_at'))
            ->when($filters['business_id'] ?? null, fn ($query, $id) => $query->where('business_id', $id))
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($until, fn ($query) => $query->where('created_at', '<', $until))
            ->latest()->latest('id')->paginate(15, pageName: 'failure_page')->withQueryString();

        $queueFailures = null;
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)
            && ! isset($filters['business_id']) && $status !== 'resolved' && ($channel === null || $channel === 'queue')) {
            $queueFailures = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))
                ->when($from, fn ($query) => $query->where('failed_at', '>=', $from))
                ->when($until, fn ($query) => $query->where('failed_at', '<', $until))
                ->latest('failed_at')->latest('id')->paginate(15, ['queue', 'connection', 'failed_at', 'exception'], 'queue_page')
                ->through(function (object $job): object {
                    preg_match('/\A([A-Za-z_][A-Za-z0-9_\\\\]+):/', $job->exception, $type);
                    $job->error_type = class_basename($type[1] ?? 'Job failed');
                    unset($job->exception);

                    return $job;
                })->withQueryString();
        }
        $latestBackup = $backups->latestCompletedAt()?->setTimezone('Africa/Johannesburg');

        return view('admin.health', compact('failures', 'queueFailures', 'filters', 'status', 'latestBackup'));
    }

    public function retry(Request $request, PlatformFailure $failure, DocumentPdf $pdf): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $admin = Auth::guard('super-admin')->user();
        $resolved = DB::transaction(function () use ($failure, $pdf, $admin, $data): bool {
            $current = PlatformFailure::whereKey($failure->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->canRetry(), 409, 'This failure is unavailable for PDF retry.');

            $document = match ($current->subject) {
                'invoice' => Invoice::where('user_id', $current->business_id)->with(['items', 'user', 'payments', 'creditNotes', 'refunds', 'paymentHistory'])->findOrFail($current->subject_id),
                'quotation' => Quotation::where('user_id', $current->business_id)->with(['items', 'user'])->findOrFail($current->subject_id),
                'receipt' => InvoicePayment::whereHas('invoice', fn ($query) => $query->where('user_id', $current->business_id))->with('invoice.user')->findOrFail($current->subject_id),
            };

            $errorType = null;
            try {
                match ($current->subject) {
                    'invoice' => $pdf->render($document, 'invoices'),
                    'quotation' => $pdf->render($document, 'quotations'),
                    'receipt' => $pdf->renderReceipt($document),
                };
            } catch (Throwable $exception) {
                report($exception);
                $errorType = class_basename($exception);
            }

            $resolved = $errorType === null;
            $current->update($resolved ? ['resolved_at' => now()] : ['error_type' => $errorType]);
            AdminAuditLog::record($admin, 'failure.retried', $current->business_id, $data['reason'], [
                'failure_id' => $current->id,
                'status' => ['before' => 'open', 'after' => $resolved ? 'resolved' : 'open'],
            ]);

            return $resolved;
        });

        return back()->with('status', $resolved ? 'PDF generated successfully. The failure is resolved.' : 'PDF generation failed again. The failure is open.');
    }

    public function resolve(Request $request, PlatformFailure $failure): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $admin = Auth::guard('super-admin')->user();
        DB::transaction(function () use ($failure, $admin, $data): void {
            $updated = PlatformFailure::whereKey($failure->id)->whereNull('resolved_at')->update(['resolved_at' => now()]);
            if ($updated === 1) {
                AdminAuditLog::record($admin, 'failure.resolved', $failure->business_id, $data['reason'], [
                    'failure_id' => $failure->id,
                    'status' => ['before' => 'open', 'after' => 'resolved'],
                ]);
            }
        });

        return back()->with('status', 'Failure marked resolved.');
    }
}
