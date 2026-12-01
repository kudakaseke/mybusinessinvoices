<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SuperAdminAuditController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'business_id' => ['nullable', 'integer', 'min:1'],
            'actor' => ['nullable', 'email', 'max:255'],
            'action' => ['nullable', Rule::in(array_keys(AdminAuditLog::ACTIONS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $events = AdminAuditLog::with('business:id,name,business_name')
            ->when($filters['business_id'] ?? null, fn ($query, $id) => $query->where('business_id', $id))
            ->when($filters['actor'] ?? null, fn ($query, $email) => $query->where('actor_email', $email))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('created_at', '>=', CarbonImmutable::parse($date, 'Africa/Johannesburg')->utc()))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('created_at', '<', CarbonImmutable::parse($date, 'Africa/Johannesburg')->addDay()->utc()))
            ->latest()->latest('id')->paginate(20)->withQueryString();
        $actions = AdminAuditLog::ACTIONS;

        return view('admin.audit', compact('events', 'actions', 'filters'));
    }
}
