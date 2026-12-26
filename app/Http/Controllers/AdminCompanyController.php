<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $company->update(['status' => $data['status']]);

        return back()->with('status', 'Statut de l’entreprise mis à jour.');
    }
}
