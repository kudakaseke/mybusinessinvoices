<?php

namespace App\Http\Controllers;

use App\Currencies;
use App\DocumentTotals;
use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class WorkspaceController extends Controller
{
    public function calendar(Request $request): View
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = empty($data['month'])
            ? CarbonImmutable::today('Africa/Johannesburg')->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', $data['month'], 'Africa/Johannesburg');
        $start = $month->startOfWeek();
        $end = $month->endOfMonth()->endOfWeek();
        $userId = $request->user()->id;
        $events = collect();
        foreach (['invoices' => Invoice::class, 'quotations' => Quotation::class] as $kind => $model) {
            if ($kind === 'quotations' && ! $request->user()->quotations_enabled) {
                continue;
            }
            $number = $kind === 'invoices' ? 'invoice_number' : 'quotation_number';
            $documents = $model::where('user_id', $userId)->where('issue_date', '>=', $start->toDateString())
                ->where('issue_date', '<', $end->addDay()->toDateString())->orderBy('id')->get();
            foreach ($documents as $document) {
                $events->push([
                    'date' => $document->issue_date->toDateString(), 'type' => $kind,
                    'label' => $kind === 'invoices' ? 'Invoice' : 'Quotation', 'number' => $document->$number,
                    'name' => $document->customer_name, 'amount' => $document->total, 'currency' => $document->currency,
                    'url' => route('documents.show', [$kind, $document->id]),
                ]);
            }
        }
        $payments = InvoicePayment::withTrashed()->whereHas('invoice', fn ($query) => $query->where('user_id', $userId))
            ->where(fn ($query) => $query->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])->orWhereBetween('voided_on', [$start->toDateString(), $end->toDateString()]))
            ->with('invoice')->orderBy('id')->get();
        foreach ($payments as $payment) {
            if ($payment->paid_on && $payment->paid_on->toDateString() >= $start->toDateString() && $payment->paid_on->toDateString() <= $end->toDateString()) {
                $events->push([
                    'date' => $payment->paid_on->toDateString(), 'type' => 'payments', 'label' => 'Received payment',
                    'number' => $payment->invoice->invoice_number, 'name' => $payment->invoice->customer_name,
                    'amount' => $payment->amount, 'currency' => $payment->invoice->currency,
                    'url' => route('documents.show', ['invoices', $payment->invoice_id]),
                ]);
            }
            if ($payment->trashed() && $payment->voided_on && $payment->voided_on->toDateString() >= $start->toDateString() && $payment->voided_on->toDateString() <= $end->toDateString()) {
                $events->push([
                    'date' => $payment->voided_on->toDateString(), 'type' => 'payments', 'label' => 'Payment reversal',
                    'number' => $payment->invoice->invoice_number, 'name' => $payment->invoice->customer_name,
                    'amount' => '-'.$payment->amount, 'currency' => $payment->invoice->currency,
                    'url' => route('documents.show', ['invoices', $payment->invoice_id]),
                ]);
            }
        }
        foreach (InvoiceRefund::whereHas('invoice', fn ($query) => $query->where('user_id', $userId))->whereBetween('refunded_on', [$start->toDateString(), $end->toDateString()])->with('invoice')->get() as $refund) {
            $events->push([
                'date' => $refund->refunded_on->toDateString(), 'type' => 'payments', 'label' => 'Cash refund',
                'number' => $refund->invoice->invoice_number, 'name' => $refund->invoice->customer_name,
                'amount' => '-'.$refund->amount, 'currency' => $refund->invoice->currency,
                'url' => route('documents.show', ['invoices', $refund->invoice_id]),
            ]);
        }
        $expenses = Expense::where('user_id', $userId)->where('expense_date', '>=', $start->toDateString())
            ->where('expense_date', '<', $end->addDay()->toDateString())->orderBy('id')->get();
        foreach ($expenses as $expense) {
            $events->push([
                'date' => $expense->expense_date->toDateString(), 'type' => 'expenses', 'label' => 'Expense',
                'number' => $expense->description, 'name' => $expense->merchant,
                'amount' => $expense->amount, 'currency' => $expense->currency,
                'url' => route('records.edit', ['expenses', $expense->id]),
            ]);
        }
        $creditNotes = CreditNote::whereHas('invoice', fn ($query) => $query->where('user_id', $userId))
            ->where('credited_on', '>=', $start->toDateString())->where('credited_on', '<', $end->addDay()->toDateString())
            ->with('invoice')->orderBy('id')->get();
        foreach ($creditNotes as $note) {
            $events->push([
                'date' => $note->credited_on->toDateString(), 'type' => 'credit-notes', 'label' => 'Credit note',
                'number' => $note->number, 'name' => $note->invoice->customer_name,
                'amount' => $note->amount, 'currency' => $note->invoice->currency,
                'url' => route('documents.show', ['invoices', $note->invoice_id]),
            ]);
        }
        $events = $events->groupBy('date');
        $dailyTotals = $events->map(fn ($dayEvents) => $dayEvents->groupBy('currency')->map(fn ($records, string $currency): array => [
            'currency' => $currency,
            'invoiced' => $records->where('type', 'invoices')->sum(fn (array $event): int => DocumentTotals::scaled($event['amount'])),
            'received' => $records->where('type', 'payments')->sum(fn (array $event): int => DocumentTotals::scaled($event['amount'])),
            'expenses' => $records->where('type', 'expenses')->sum(fn (array $event): int => DocumentTotals::scaled($event['amount'])),
            'credited' => $records->where('type', 'credit-notes')->sum(fn (array $event): int => DocumentTotals::scaled($event['amount'])),
            'quoted' => $records->where('type', 'quotations')->sum(fn (array $event): int => DocumentTotals::scaled($event['amount'])),
        ])->values());

        return view('calendar', compact('month', 'start', 'end', 'events', 'dailyTotals'));
    }

    public function outstandingBalances(Request $request): View
    {
        $outstanding = collect();
        Invoice::where('user_id', $request->user()->id)
            ->with(['payments', 'paymentHistory', 'creditNotes', 'refunds'])
            ->chunkById(200, function ($invoices) use ($outstanding): void {
                foreach ($invoices as $invoice) {
                    $balance = DocumentTotals::scaled($invoice->balanceDue());
                    if ($balance > 0) {
                        $overdue = $invoice->isOverdue();
                        $invoice->unsetRelations();
                        $outstanding->push(['invoice' => $invoice, 'balance' => $balance, 'overdue' => $overdue]);
                    }
                }
            });

        $customers = $outstanding->groupBy(fn (array $entry): string => (filled($entry['invoice']->customer_email) ? mb_strtolower(trim($entry['invoice']->customer_email)) : 'invoice-'.$entry['invoice']->id).'|'.$entry['invoice']->currency)
            ->map(function ($entries): array {
                $entries = $entries->sortByDesc(fn (array $entry): string => $entry['invoice']->issue_date->format('Y-m-d').sprintf('%020d', $entry['invoice']->id))->values();
                $invoice = $entries->first()['invoice'];

                return ['name' => $invoice->customer_name, 'email' => $invoice->customer_email, 'phone' => $invoice->customer_phone,
                    'currency' => $invoice->currency, 'balance' => $entries->sum('balance'), 'invoices' => $entries,
                    'latest' => $invoice->issue_date->format('Y-m-d').sprintf('%020d', $invoice->id)];
            })->sortByDesc('latest')->values();
        $totals = $outstanding->groupBy(fn (array $entry): string => $entry['invoice']->currency)
            ->map(fn ($entries): int => $entries->sum('balance'))->sortKeys();

        return view('outstanding-balances', compact('customers', 'totals'));
    }

    public function selectOutstandingPayment(Request $request): RedirectResponse
    {
        $data = $request->validate(['invoice_id' => ['required', 'integer', 'min:1']]);
        $invoice = Invoice::where('user_id', $request->user()->id)->findOrFail($data['invoice_id']);
        if (DocumentTotals::scaled($invoice->balanceDue()) <= 0) {
            return redirect()->route('outstanding-balances')->withErrors(['invoice_id' => 'This invoice no longer has an outstanding balance.']);
        }

        return redirect()->route('documents.show', ['invoices', $invoice->id, 'record_payment' => 1]);
    }

    public function overview(Request $request): View
    {
        $userId = $request->user()->id;
        $quotationsEnabled = $request->user()->quotations_enabled;
        $title = ucfirst($request->route()->getName());
        $invoices = Invoice::where('user_id', $userId);
        $received = "CASE WHEN status = 'paid' AND NOT EXISTS (SELECT 1 FROM invoice_payments WHERE invoice_payments.invoice_id = invoices.id) THEN total ELSE COALESCE((SELECT SUM(amount) FROM invoice_payments WHERE invoice_payments.invoice_id = invoices.id AND invoice_payments.deleted_at IS NULL), 0) END - COALESCE((SELECT SUM(amount) FROM invoice_refunds WHERE invoice_refunds.invoice_id = invoices.id), 0)";
        $credits = 'COALESCE((SELECT SUM(amount) FROM credit_notes WHERE credit_notes.invoice_id = invoices.id), 0)';
        $balance = "total - ($received) - ($credits)";
        $totals = (clone $invoices)->selectRaw("currency, SUM(total) AS billed, SUM($received) AS paid, SUM($credits) AS credited, SUM(CASE WHEN ($balance) > 0 THEN ($balance) ELSE 0 END) AS outstanding, SUM(CASE WHEN ($balance) < 0 THEN -($balance) ELSE 0 END) AS client_credit")->groupBy('currency')->get();
        $expenses = Expense::where('user_id', $userId)->selectRaw('currency, SUM(amount) AS amount')->groupBy('currency')->pluck('amount', 'currency');
        $quotedTotals = $quotationsEnabled
            ? Quotation::where('user_id', $userId)->selectRaw('currency, SUM(total) AS amount')->groupBy('currency')->pluck('amount', 'currency')
            : collect();
        $monthly = (clone $invoices)->selectRaw('SUBSTR(issue_date, 1, 7) AS month, currency, SUM(total) AS amount')->groupBy('month', 'currency')->orderByDesc('month')->limit(24)->get();
        $categories = Expense::where('user_id', $userId)->selectRaw('category, currency, SUM(amount) AS amount')->groupBy('category', 'currency')->orderBy('category')->get();
        $recent = (clone $invoices)->latest('id')->limit(8)->get();
        $counts = [
            'Invoices' => (clone $invoices)->count(),
            'Quotations' => Quotation::where('user_id', $userId)->count(),
            'Clients' => Client::where('user_id', $userId)->count(),
            'Products' => Product::where('user_id', $userId)->count(),
        ];
        if (! $quotationsEnabled) {
            unset($counts['Quotations']);
        }
        foreach (['clients' => 'Clients', 'products' => 'Products'] as $feature => $label) {
            if (! $request->user()->showsFeature($feature)) {
                unset($counts[$label]);
            }
        }

        $activity = $title === 'Analytics' ? $this->analyticsActivity($request) : null;
        $totalsByCurrency = $totals->keyBy('currency');
        $dashboardTotals = collect($request->user()->currencyChoices())
            ->concat($totalsByCurrency->keys())->concat($quotedTotals->keys())->concat($expenses->keys())->unique()
            ->map(fn (string $currency) => $totalsByCurrency->get($currency) ?? (object) [
                'currency' => $currency, 'billed' => 0, 'paid' => 0, 'outstanding' => 0, 'credited' => 0, 'client_credit' => 0,
            ]);

        return view('dashboard', compact('title', 'totals', 'dashboardTotals', 'quotedTotals', 'quotationsEnabled', 'expenses', 'monthly', 'categories', 'recent', 'counts', 'activity'));
    }

    /** @return array{currency: string, weeks: array, invoiced: int, received: int, expenses: int, undatedPayments: bool} */
    private function analyticsActivity(Request $request): array
    {
        $data = $request->validate(['currency' => ['nullable', 'string', Rule::in([...Currencies::codes(), Currencies::LEGACY_ZWL])]]);
        $currency = $data['currency'] ?? $request->user()->baseCurrency();
        $today = CarbonImmutable::today('Africa/Johannesburg');
        $start = $today->startOfWeek()->subWeeks(11);
        $weeks = [];
        for ($index = 0; $index < 12; $index++) {
            $week = $start->addWeeks($index);
            $weeks[$week->toDateString()] = ['date' => $week->toDateString(), 'label' => $week->format('d M'), 'invoiced' => 0, 'received' => 0, 'expenses' => 0];
        }
        $invoices = Invoice::where('user_id', $request->user()->id)->where('currency', $currency)
            ->where('issue_date', '>=', $start->toDateString())->where('issue_date', '<', $today->addDay()->toDateString())
            ->selectRaw('SUBSTR(issue_date, 1, 10) AS day, SUM(total) AS amount')->groupBy('day')->get();
        $payments = InvoicePayment::withTrashed()->whereHas('invoice', fn ($query) => $query->where('user_id', $request->user()->id)->where('currency', $currency))
            ->where('paid_on', '>=', $start->toDateString())->where('paid_on', '<', $today->addDay()->toDateString())
            ->selectRaw('SUBSTR(paid_on, 1, 10) AS day, SUM(amount) AS amount')->groupBy('day')->get();
        $reversals = InvoicePayment::withTrashed()->whereNotNull('deleted_at')->whereHas('invoice', fn ($query) => $query->where('user_id', $request->user()->id)->where('currency', $currency))
            ->whereBetween('voided_on', [$start->toDateString(), $today->toDateString()])
            ->selectRaw('SUBSTR(voided_on, 1, 10) AS day, SUM(amount) AS amount')->groupBy('day')->get();
        $refunds = InvoiceRefund::whereHas('invoice', fn ($query) => $query->where('user_id', $request->user()->id)->where('currency', $currency))
            ->whereBetween('refunded_on', [$start->toDateString(), $today->toDateString()])
            ->selectRaw('SUBSTR(refunded_on, 1, 10) AS day, SUM(amount) AS amount')->groupBy('day')->get();
        foreach ($reversals->concat($refunds) as $entry) {
            $entry->amount = '-'.$entry->amount;
            $payments->push($entry);
        }
        $expenses = Expense::where('user_id', $request->user()->id)->where('currency', $currency)
            ->where('expense_date', '>=', $start->toDateString())->where('expense_date', '<', $today->addDay()->toDateString())
            ->selectRaw('SUBSTR(expense_date, 1, 10) AS day, SUM(amount) AS amount')->groupBy('day')->get();
        foreach (['invoiced' => $invoices, 'received' => $payments, 'expenses' => $expenses] as $field => $records) {
            foreach ($records as $record) {
                $week = CarbonImmutable::parse($record->day, 'Africa/Johannesburg')->startOfWeek()->toDateString();
                $weeks[$week][$field] += DocumentTotals::scaled($record->amount);
            }
        }
        $undatedPayments = InvoicePayment::whereHas('invoice', fn ($query) => $query->where('user_id', $request->user()->id)->where('currency', $currency))
            ->whereNull('paid_on')->exists();

        return ['currency' => $currency, 'weeks' => array_values($weeks), 'invoiced' => array_sum(array_column($weeks, 'invoiced')), 'received' => array_sum(array_column($weeks, 'received')), 'expenses' => array_sum(array_column($weeks, 'expenses')), 'undatedPayments' => $undatedPayments];
    }

    private function model(string $kind): string
    {
        return match ($kind) {
            'clients' => Client::class,
            'products' => Product::class,
            'expenses' => Expense::class,
            default => abort(404),
        };
    }

    public function index(Request $request, string $kind): View
    {
        $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $model = $this->model($kind);
        $field = $kind === 'expenses' ? 'merchant' : 'name';
        $records = $model::where('user_id', $request->user()->id)
            ->when($request->filled('search'), fn ($query) => $query->where($field, 'like', '%'.$request->string('search').'%'))
            ->latest('id')->paginate(15)->withQueryString();

        return view('records.index', compact('records', 'kind'));
    }

    public function form(Request $request, string $kind, ?int $record = null): View
    {
        $model = $this->model($kind);
        $entry = $record === null ? new $model(['currency' => $request->user()->baseCurrency(), 'expense_date' => today()]) : $model::where('user_id', $request->user()->id)->findOrFail($record);

        return view('records.form', compact('entry', 'kind'));
    }

    public function save(Request $request, string $kind, ?int $record = null): RedirectResponse
    {
        $model = $this->model($kind);
        $entry = $record === null ? new $model : $model::where('user_id', $request->user()->id)->findOrFail($record);
        $currencyCodes = Currencies::codes();
        if ($entry->getAttribute('currency') === Currencies::LEGACY_ZWL) {
            $currencyCodes[] = Currencies::LEGACY_ZWL;
        }
        $rules = match ($kind) {
            'clients' => [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('clients')->where('user_id', $request->user()->id)->ignore($entry->id)],
                'phone' => ['nullable', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:10000'],
                ...($entry->exists ? ['previous_document_email' => ['nullable', 'email', 'max:255']] : []),
            ],
            'products' => [
                'name' => ['required', 'string', 'max:255', Rule::unique('products')->where('user_id', $request->user()->id)->ignore($entry->id)],
                'description' => ['nullable', 'string', 'max:10000'],
                'currency' => ['required', 'string', Rule::in($currencyCodes)], 'unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            ],
            'expenses' => [
                'merchant' => ['required', 'string', 'max:255'], 'description' => ['required', 'string', 'max:255'],
                'category' => ['required', 'string', 'max:255'], 'expense_date' => ['required', 'date_format:Y-m-d'],
                'currency' => ['required', 'string', Rule::in($currencyCodes)], 'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99', 'decimal:0,2'],
                'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            ],
        };
        $data = $request->validate($rules);
        if ($entry instanceof Client && $entry->exists) {
            $updatedDocuments = $this->updateClient($entry, $data);
            $message = match (true) {
                $updatedDocuments > 0 => 'Client saved. Updated email delivery for '.$updatedDocuments.' saved '.Str::plural('document', $updatedDocuments).'.',
                filled($data['previous_document_email'] ?? null) => 'Client saved. No saved documents used that previous email.',
                default => 'Record saved.',
            };

            return redirect()->route('records.index', $kind)->with('message', $message);
        }

        unset($data['receipt']);
        $previousReceipt = $kind === 'expenses' ? $entry->receipt_path : null;
        $newReceipt = null;
        try {
            DB::transaction(function () use ($request, $kind, $entry, $data, &$newReceipt): void {
                if ($kind === 'expenses') {
                    User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                    $date = CarbonImmutable::parse($data['expense_date'])->toDateString();
                    $duplicate = Expense::where('user_id', $request->user()->id)
                        ->when($entry->exists, fn ($query) => $query->where('id', '!=', $entry->id))
                        ->whereDate('expense_date', $date)->where('currency', $data['currency'])->where('amount', $data['amount'])
                        ->get(['merchant', 'description', 'category'])
                        ->contains(fn (Expense $expense): bool => collect(['merchant', 'description', 'category'])
                            ->every(fn (string $field): bool => mb_strtolower(Str::squish($expense->{$field})) === mb_strtolower(Str::squish($data[$field]))));
                    if ($duplicate) {
                        throw ValidationException::withMessages(['description' => 'This expense is already recorded with the same date, expense name, description, category, amount and currency. Check your expenses before saving it again.']);
                    }
                }
                if ($request->hasFile('receipt')) {
                    $data['receipt_path'] = $request->file('receipt')->store('receipts/'.$request->user()->id, 'local');
                    if ($data['receipt_path'] === false) {
                        throw ValidationException::withMessages(['receipt' => 'The receipt could not be saved. Please try uploading it again.']);
                    }
                    $newReceipt = $data['receipt_path'];
                    $data['receipt_original_name'] = $request->file('receipt')->getClientOriginalName();
                }
                $entry->fill($data);
                $entry->user_id = $request->user()->id;
                $entry->save();
            });
        } catch (Throwable $exception) {
            if ($newReceipt) {
                Storage::disk('local')->delete($newReceipt);
            }
            throw $exception;
        }

        if ($previousReceipt && $previousReceipt !== $entry->receipt_path
            && str_starts_with($previousReceipt, 'receipts/'.$request->user()->id.'/')
            && ! str_contains($previousReceipt, '..')) {
            Storage::disk('local')->delete($previousReceipt);
        }

        return redirect()->route('records.index', $kind)->with('message', 'Record saved.');
    }

    /** @param array{name: string, email: string, phone?: ?string, address?: ?string, previous_document_email?: ?string} $data */
    private function updateClient(Client $client, array $data): int
    {
        $previousDocumentEmail = isset($data['previous_document_email']) ? Str::lower($data['previous_document_email']) : null;
        unset($data['previous_document_email']);

        return DB::transaction(function () use ($client, $data, $previousDocumentEmail): int {
            $current = Client::where('user_id', $client->user_id)->lockForUpdate()->findOrFail($client->id);
            if ($previousDocumentEmail !== null && Client::where('user_id', $current->user_id)
                ->whereKeyNot($current->id)->whereRaw('LOWER(email) = ?', [$previousDocumentEmail])->exists()) {
                throw ValidationException::withMessages(['previous_document_email' => 'That email belongs to another saved client.']);
            }

            $previousEmails = array_unique(array_diff([Str::lower($current->email), $previousDocumentEmail], [Str::lower($data['email']), null]));
            $current->update($data);
            if ($previousEmails === []) {
                return 0;
            }

            $updated = 0;
            foreach ([Invoice::class, Quotation::class] as $document) {
                $updated += $document::where('user_id', $current->user_id)
                    ->whereIn(DB::raw('LOWER(COALESCE(delivery_email, customer_email))'), $previousEmails)
                    ->toBase()
                    ->update(['delivery_email' => $current->email]);
            }

            return $updated;
        }, attempts: 3);
    }

    public function receipt(Request $request, int $record): StreamedResponse
    {
        $expense = Expense::where('user_id', $request->user()->id)->findOrFail($record);
        abort_unless($expense->receipt_path && ! str_contains($expense->receipt_path, '..') && str_starts_with($expense->receipt_path, 'receipts/') && Storage::disk('local')->exists($expense->receipt_path), 404, 'The receipt file was not recovered.');

        return Storage::disk('local')->download($expense->receipt_path, $expense->receipt_original_name);
    }

    public function settings(Request $request): View
    {
        return view('settings.business', ['user' => $request->user()]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $featureKeys = array_diff(array_keys(array_merge(...array_values(User::featureGroups()))), ['quotations']);
        $rules = [];
        foreach (['business_name', 'business_phone', 'whatsapp_number'] as $field) {
            $rules[$field] = ['nullable', 'string', 'max:255'];
        }
        $rules += [
            'business_logo' => ['nullable', 'image', 'mimes:jpg,jpeg', 'max:2048'],
            'remove_business_logo' => ['sometimes', 'boolean'],
            'business_address' => ['nullable', 'string', 'max:10000'],
            'business_email' => ['sometimes', 'required', 'email', 'max:255', Rule::in([$request->user()->business_email ?? $request->user()->email])],
            'website' => ['nullable', 'url', 'max:255'], 'base_currency' => ['required', 'string', Rule::in(Currencies::codes())],
            'target_currency' => ['required', 'string', Rule::in(Currencies::codes()), 'different:base_currency'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001', 'max:99999999.999999', 'decimal:0,6'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'default_currencies' => ['required', 'array', 'list', 'min:1', 'max:'.count(Currencies::codes())],
            'payment_reminders_enabled' => ['sometimes', 'boolean'],
            'quotations_enabled' => ['sometimes', 'boolean'],
            'feature_preferences' => ['sometimes', 'array:'.implode(',', $featureKeys)],
            'feature_preferences.*' => ['boolean'],
            'default_currencies.*' => ['required', 'string', Rule::in(Currencies::codes()), 'distinct'],
        ];
        $data = $request->validate($rules);
        if (isset($data['feature_preferences'])) {
            $data['feature_preferences'] = array_replace($request->user()->feature_preferences ?? [], array_map(fn (mixed $visible): bool => (bool) $visible, $data['feature_preferences']));
        }
        $data['business_email'] = $request->user()->business_email ?? $request->user()->email;
        $profile = array_replace($request->user()->only('business_name', 'business_email', 'business_phone', 'business_address'), $data);
        $complete = collect(['business_name', 'business_email', 'business_phone', 'business_address'])
            ->every(fn (string $field): bool => filled($profile[$field] ?? null));
        $data['business_profile_completed_at'] = $complete ? $request->user()->business_profile_completed_at : null;
        if ($data['base_currency'] === 'USD' && $data['target_currency'] === 'ZWG') {
            $data['usd_to_zwg_rate'] = round((float) $data['exchange_rate'], 4);
        } elseif ($data['base_currency'] === 'ZWG' && $data['target_currency'] === 'USD') {
            $data['usd_to_zwg_rate'] = round(1 / (float) $data['exchange_rate'], 4);
        }
        $oldLogo = $request->user()->business_logo_path;
        if ($request->hasFile('business_logo')) {
            $data['business_logo_path'] = $request->file('business_logo')->store('business-logos/'.$request->user()->id, 'local');
            if ($data['business_logo_path'] === false) {
                throw ValidationException::withMessages(['business_logo' => 'The logo could not be saved. Please try uploading it again.']);
            }
        } elseif ($request->boolean('remove_business_logo')) {
            $data['business_logo_path'] = null;
        }
        unset($data['business_logo'], $data['remove_business_logo']);
        $request->user()->fill($data)->save();
        if ($oldLogo && array_key_exists('business_logo_path', $data)) {
            Storage::disk('local')->delete($oldLogo);
        }

        return back()->with('message', 'Business settings saved.');
    }
}
