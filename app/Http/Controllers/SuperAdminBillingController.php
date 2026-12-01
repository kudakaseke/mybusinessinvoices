<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

class SuperAdminBillingController extends Controller
{
    public function __invoke(): View
    {
        $counts = User::toBase()->selectRaw(
            'COUNT(*) - COUNT(lifetime_access_granted_at) AS free, COUNT(lifetime_access_granted_at) AS lifetime',
        )->first();

        return view('admin.billing', ['freeCount' => (int) $counts->free, 'lifetimeCount' => (int) $counts->lifetime]);
    }
}
