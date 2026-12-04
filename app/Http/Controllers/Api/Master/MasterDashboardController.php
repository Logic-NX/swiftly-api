<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\Sale;

class MasterDashboardController extends Controller
{
    public function stats()
    {
        return response()->json([
            'total_companies'  => Company::count(),
            'active_companies' => Company::where('is_active', true)->count(),
            'total_users'      => User::where('role', '!=', 'super_admin')->count(),
            'total_sales_usd'  => round((float) Sale::sum('total_usd'), 2),
            'total_tickets'    => Sale::count(),
            'recent_companies' => Company::withCount('users')
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }
}