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
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:draft,pending_review,published,paused,closed,rejected'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $base = DB::table('job_offers')
            ->join('companies', 'companies.id', '=', 'job_offers.company_id')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $query->where(fn ($sub) => $sub
                    ->where('job_offers.title', 'like', $like)
                    ->orWhere('companies.name', 'like', $like)
                    ->orWhere('job_offers.city', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('job_offers.status', $status))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('job_offers.created_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('job_offers.created_at', '<=', $date));

        $counts = [
            'total' => DB::table('job_offers')->count(),
            'draft' => DB::table('job_offers')->where('status', 'draft')->count(),
            'pending_review' => DB::table('job_offers')->where('status', 'pending_review')->count(),
            'published' => DB::table('job_offers')->where('status', 'published')->count(),
            'paused' => DB::table('job_offers')->where('status', 'paused')->count(),
            'rejected' => DB::table('job_offers')->where('status', 'rejected')->count(),
        ];

        $offers = $base->select(
            'job_offers.id', 'job_offers.title', 'job_offers.status',
            'job_offers.city', 'job_offers.country_code', 'job_offers.created_at',
            'job_offers.published_at', 'job_offers.expires_at',
            'job_offers.company_id', 'companies.name as company_name',
            'companies.status as company_status'
        )->latest('job_offers.created_at')->paginate(25)->withQueryString();

        return view('admin.offers', compact('offers', 'counts'));
    }

    public function show(int $offer): View
    {
        $item = DB::table('job_offers')
            ->join('companies', 'companies.id', '=', 'job_offers.company_id')
            ->leftJoin('users', 'users.id', '=', 'job_offers.created_by')
            ->where('job_offers.id', $offer)
            ->select(
                'job_offers.*',
                'companies.name as company_name',
                'companies.status as company_status',
                'companies.country_code as company_country',
                'users.name as recruiter_name',
                'users.email as recruiter_email'
            )
            ->first();

        abort_unless($item, 404);

        return view('admin.offer-show', compact('item'));
    }

    public function updateStatus(Request $request, int $offer): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:draft,pending_review,published,paused,closed,rejected'],
            'reason' => ['nullable', 'string', 'max:1000', 'required_if:status,rejected'],
        ]);

        DB::transaction(function () use ($request, $offer, $data) {
            $target = DB::table('job_offers')->where('id', $offer)->lockForUpdate()->first();
            abort_unless($target, 404);
            abort_if($target->status === $data['status'], 422, 'Cette offre possède déjà ce statut.');

            if ($data['status'] === 'published') {
                abort_unless($target->status === 'pending_review', 422, 'Seules les offres soumises à validation peuvent être publiées.');
                $companyStatus = DB::table('companies')->where('id', $target->company_id)->value('status');
                abort_unless($companyStatus === 'verified', 422, 'Une offre ne peut être publiée que par une entreprise vérifiée.');
                abort_if($target->expires_at && now()->greaterThan($target->expires_at), 422, 'Cette offre a expiré et ne peut pas être publiée.');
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
                'metadata' => json_encode([
                    'from' => $target->status,
                    'to' => $data['status'],
                    'reason' => $data['reason'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut de l’offre mis à jour et décision enregistrée dans le journal d’audit.');
    }
}
