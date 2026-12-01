<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\PlatformFailure;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SuperAdminBusinessController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'businesses' => ['sometimes', 'in:all,new,verified,active,suspended'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $search = $filters['search'] ?? '';
        $status = $filters['businesses'] ?? 'all';
        $today = CarbonImmutable::today('Africa/Johannesburg');
        $range = [
            CarbonImmutable::parse($filters['from'] ?? $today->subDays(29)->toDateString(), 'Africa/Johannesburg')->utc(),
            CarbonImmutable::parse($filters['to'] ?? $today->toDateString(), 'Africa/Johannesburg')->endOfDay()->utc(),
        ];

        $directory = User::query()->select(['id', 'name', 'business_name', 'email_verified_at', 'business_profile_completed_at', 'suspended_at', 'lifetime_access_granted_at', 'created_at']);
        match ($status) {
            'new' => $directory->whereBetween('created_at', $range),
            'verified' => $directory->whereNotNull('email_verified_at'),
            'active' => $directory->whereHas('activityLogs', fn ($record) => $record->whereBetween('created_at', $range)),
            'suspended' => $directory->whereNotNull('suspended_at'),
            default => $directory,
        };
        $businesses = $directory->when($search !== '', fn ($query) => $query->where(fn ($names) => $names
            ->whereLike('business_name', '%'.$search.'%')
            ->orWhereLike('name', '%'.$search.'%')
            ->orWhereLike('email', '%'.$search.'%')))
            ->withCount(['invoices', 'quotations'])->withMax('activityLogs as last_activity_at', 'created_at')
            ->withCasts(['last_activity_at' => 'datetime'])->latest()->latest('id')->paginate(20)->withQueryString();

        return view('admin.businesses', compact('businesses', 'status', 'search', 'filters'));
    }

    public function show(User $business): View
    {
        $business->loadCount(['invoices', 'quotations']);
        $lastActivity = $business->activityLogs()->latest()->value('created_at');
        $failureCount = PlatformFailure::where('business_id', $business->id)->whereNull('resolved_at')->count();
        $invoices = $business->invoices()->reorder('issue_date', 'desc')->latest('id')->limit(10)
            ->get(['invoice_number', 'issue_date', 'currency', 'total', 'status']);
        $quotations = $business->quotations()->reorder('issue_date', 'desc')->latest('id')->limit(10)
            ->get(['quotation_number', 'issue_date', 'currency', 'total']);

        return view('admin.business', compact('business', 'lastActivity', 'failureCount', 'invoices', 'quotations'));
    }

    public function grantLifetime(Request $request, User $business): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $admin = Auth::guard('super-admin')->user();

        $granted = DB::transaction(function () use ($business, $admin, $data): bool {
            $current = User::whereKey($business->id)->lockForUpdate()->firstOrFail();
            if ($current->lifetime_access_granted_at !== null) {
                return false;
            }

            $current->forceFill(['lifetime_access_granted_at' => now()])->save();
            AdminAuditLog::record($admin, 'business.lifetime_granted', $current->id, $data['reason'], [
                'plan' => ['before' => 'Free', 'after' => 'Lifetime'],
            ]);

            return true;
        });

        return to_route('super-admin.businesses.show', $business)->with('status', $granted
            ? 'Lifetime access granted.'
            : 'This business already has Lifetime access.');
    }

    public function update(Request $request, User $business): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:suspended,active'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $admin = Auth::guard('super-admin')->user();
        $suspended = $data['status'] === 'suspended';
        $changed = DB::transaction(function () use ($business, $admin, $suspended, $data): bool {
            $current = User::whereKey($business->id)->lockForUpdate()->firstOrFail();
            if (($current->suspended_at !== null) === $suspended) {
                return false;
            }

            $before = $current->accountStatus();
            $current->forceFill(['suspended_at' => $suspended ? now() : null]);
            if ($suspended) {
                $current->setRememberToken(Str::random(60));
            }
            $current->save();
            AdminAuditLog::record($admin, $suspended ? 'business.suspended' : 'business.reactivated', $current->id, $data['reason'], [
                'status' => ['before' => $before, 'after' => $current->accountStatus()],
            ]);
            if ($suspended) {
                $current->revokeSessions();
            }

            return true;
        });

        return to_route('super-admin.businesses.show', $business)->with('status', match (true) {
            ! $changed => 'The business already has the requested status.',
            $suspended => 'Business account suspended.',
            default => 'Business account reactivated.',
        });
    }
}
