<?php

namespace App\Http\Controllers;

use App\Models\JobOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RecruiterOfferController extends Controller
{
    private function companyFor(Request $request)
    {
        $membership = $request->user()->companyMemberships()
            ->with('company')
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'verified'))
            ->first();

        abort_unless($membership && $membership->company, 403, 'Votre entreprise doit être vérifiée et votre accès activé.');
        return $membership->company;
    }

    public function index(Request $request): View
    {
        $company = $this->companyFor($request);
        $offers = JobOffer::where('company_id', $company->id)->latest()->paginate(15);
        return view('recruiter.offers.index', compact('company', 'offers'));
    }

    public function create(Request $request): View
    {
        return view('recruiter.offers.create', ['company' => $this->companyFor($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->companyFor($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'min:40', 'max:20000'],
            'contract_type' => ['nullable', 'in:permanent,fixed_term,temporary,internship,freelance'],
            'workplace_type' => ['nullable', 'in:onsite,hybrid,remote'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $offer = DB::transaction(function () use ($request, $company, $data) {
            $base = Str::slug($data['title']) ?: 'offer';
            $slug = $base . '-' . Str::lower(Str::random(8));
            $offer = JobOffer::create([
                'company_id' => $company->id,
                'created_by' => $request->user()->id,
                'title' => $data['title'],
                'slug' => $slug,
                'description' => $data['description'],
                'contract_type' => $data['contract_type'] ?? null,
                'workplace_type' => $data['workplace_type'] ?? null,
                'city' => $data['city'] ?? null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : $company->country_code,
                'status' => 'draft',
                'expires_at' => $data['expires_at'] ?? null,
            ]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $company->id,
                'action' => 'job_offer.created',
                'subject_type' => 'job_offer',
                'subject_id' => $offer->id,
                'metadata' => json_encode(['status' => 'draft'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            return $offer;
        });

        return redirect()->route('recruiter.offers.index')
            ->with('status', 'Offre enregistrée en brouillon. Elle pourra être publiée après contrôle.');
    }
}
