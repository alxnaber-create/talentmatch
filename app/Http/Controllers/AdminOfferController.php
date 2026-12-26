<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminOfferController extends Controller
{
    public function index(Request $request): View
    {
        $offers = DB::table('job_offers')
            ->join('companies', 'companies.id', '=', 'job_offers.company_id')
            ->select('job_offers.id', 'job_offers.title', 'job_offers.status', 'job_offers.city', 'job_offers.country_code', 'job_offers.created_at', 'companies.name as company_name')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($sub) => $sub->where('job_offers.title', 'like', $term)->orWhere('companies.name', 'like', $term));
            })
            ->latest('job_offers.created_at')->paginate(25)->withQueryString();

        return view('admin.offers', compact('offers'));
    }

    public function updateStatus(Request $request, int $offer): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:draft,published,paused,closed,rejected']]);

        DB::transaction(function () use ($request, $offer, $data) {
            $target = DB::table('job_offers')->where('id', $offer)->lockForUpdate()->first();
            abort_unless($target, 404);

            if ($data['status'] === 'published') {
                $companyStatus = DB::table('companies')->where('id', $target->company_id)->value('status');
                abort_unless($companyStatus === 'verified', 422, 'Une offre ne peut être publiée que par une entreprise vérifiée.');
            }

            DB::table('job_offers')->where('id', $offer)->update([
                'status' => $data['status'],
                'published_at' => $data['status'] === 'published' ? ($target->published_at ?? now()) : $target->published_at,
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $target->company_id,
                'action' => 'job_offer.status_changed',
                'subject_type' => 'job_offer',
                'subject_id' => $offer,
                'metadata' => json_encode(['from' => $target->status, 'to' => $data['status']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut de l’offre mis à jour.');
    }
}
