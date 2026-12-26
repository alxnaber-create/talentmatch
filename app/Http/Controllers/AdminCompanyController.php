<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminCompanyController extends Controller
{
    public function index(): View
    {
        return view('admin.companies', [
            'companies' => Company::with('members.user')->latest()->paginate(20),
        ]);
    }

    public function updateStatus(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,verified,rejected,suspended'],
        ]);

        DB::transaction(function () use ($request, $company, $data) {
            $previous = $company->status;
            $company->update(['status' => $data['status']]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $company->id,
                'action' => 'company.status_changed',
                'subject_type' => Company::class,
                'subject_id' => $company->id,
                'metadata' => json_encode([
                    'from' => $previous,
                    'to' => $data['status'],
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut de l’entreprise mis à jour.');
    }
}
