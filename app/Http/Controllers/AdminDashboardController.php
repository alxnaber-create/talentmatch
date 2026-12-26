<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'users' => DB::table('users')->count(),
                'candidates' => DB::table('users')->where('account_type', 'candidate')->count(),
                'recruiters' => DB::table('users')->where('account_type', 'recruiter')->count(),
                'companies_pending' => DB::table('companies')->where('status', 'pending')->count(),
                'companies_verified' => DB::table('companies')->where('status', 'verified')->count(),
                'offers' => DB::table('job_offers')->count(),
                'applications' => DB::table('applications')->count(),
            ],
            'recentUsers' => DB::table('users')->select('id', 'name', 'email', 'account_type', 'status', 'created_at')->latest()->limit(8)->get(),
            'recentCompanies' => DB::table('companies')->select('id', 'name', 'country_code', 'status', 'created_at')->latest()->limit(8)->get(),
            'recentAudit' => DB::table('audit_logs')->latest('created_at')->limit(8)->get(),
        ]);
    }
}
