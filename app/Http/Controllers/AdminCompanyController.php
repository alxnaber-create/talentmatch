<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminCompanyController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:pending,verified,rejected,suspended'],
        ]);

        $companies = Company::query()
            ->with(['members.user:id,name,email,account_type,status,email_verified_at'])
            ->withCount(['members', 'offers'])
            ->when($data['q'] ?? null, function ($query, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $query->where(fn ($sub) => $sub->where('name', 'like', $like)
                    ->orWhere('website', 'like', $like)
                    ->orWhere('country_code', 'like', $like)
                    ->orWhere('registration_number', 'like', $like));
            })
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.companies', [
            'companies' => $companies,
            'counts' => [
                'total' => Company::count(),
                'pending' => Company::where('status', 'pending')->count(),
                'verified' => Company::where('status', 'verified')->count(),
                'rejected' => Company::where('status', 'rejected')->count(),
                'suspended' => Company::where('status', 'suspended')->count(),
            ],
        ]);
    }

    public function updateStatus(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,verified,rejected,suspended'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:status,rejected,suspended'],
        ]);

        DB::transaction(function () use ($request, $company, $data) {
            $locked = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->status;
            abort_if($previous === $data['status'], 422, 'Cette entreprise possède déjà ce statut.');

            $locked->update(['status' => $data['status']]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $locked->id,
                'action' => 'company.status_changed',
                'subject_type' => Company::class,
                'subject_id' => $locked->id,
                'metadata' => json_encode([
                    'from' => $previous,
                    'to' => $data['status'],
                    'reason' => $data['reason'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut de l’entreprise mis à jour et action enregistrée dans le journal d’audit.');
    }
}
