<?php

namespace App\Http\Controllers;

use App\Models\CandidateIdentity;
use App\Models\CandidateNotification;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\PrivacyConsent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showCandidateRegistration(): View { return view('auth.register-candidate', ['cvSharingPolicyText' => PrivacyConsent::CV_SHARING_POLICY_TEXT, 'cvSharingPolicyVersion' => PrivacyConsent::CV_SHARING_POLICY_VERSION]); }
    public function showRecruiterRegistration(): View { return view('auth.register-recruiter'); }
    public function showLogin(): View { return view('auth.login'); }

    public function registerCandidate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'native_language' => ['required', 'in:fr,de,es'],
            'preferred_locale' => ['required', 'in:fr,en,de,es'],
            'cv_sharing_consent' => ['sometimes', 'accepted'],
        ]);

        $prefix = ['fr' => 'FR', 'de' => 'GE', 'es' => 'ES'][$data['native_language']];
        $ipAddress = $request->ip();
        $profile = DB::transaction(function () use ($data, $prefix, $ipAddress) {
            do {
                $publicId = $prefix . random_int(100000, 999999);
            } while (CandidateProfile::where('public_id', $publicId)->exists());

            $user = User::create([
                'name' => $publicId,
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'account_type' => 'candidate',
                'status' => 'active',
                'preferred_locale' => $data['preferred_locale'],
            ]);

            $profile = CandidateProfile::create([
                'user_id' => $user->id,
                'public_id' => $publicId,
                'native_language' => $data['native_language'],
                'visibility' => 'private',
            ]);

            CandidateIdentity::create([
                'candidate_profile_id' => $profile->id,
                'first_name_encrypted' => Crypt::encryptString($data['first_name']),
                'last_name_encrypted' => Crypt::encryptString($data['last_name']),
                'email_encrypted' => Crypt::encryptString(mb_strtolower($data['email'])),
            ]);

            if (!empty($data['cv_sharing_consent'])) {
                PrivacyConsent::create([
                    'candidate_profile_id' => $profile->id,
                    'purpose' => 'original_cv_sharing_after_recruiter_interest',
                    'policy_version' => PrivacyConsent::CV_SHARING_POLICY_VERSION,
                    'policy_text' => PrivacyConsent::CV_SHARING_POLICY_TEXT,
                    'policy_hash' => PrivacyConsent::currentPolicyHash(),
                    'capture_ip_hash' => $ipAddress ? hash_hmac('sha256', $ipAddress, (string) config('app.key')) : null,
                    'granted' => true,
                    'granted_at' => now(),
                    'capture_method' => 'web',
                ]);
            }

            return $profile;
        });

        $user = User::findOrFail($profile->user_id);
        Auth::login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()->route('verification.notice')->with('status', 'Compte candidat créé. Votre identifiant TalentMatch est ' . $profile->public_id . '. Un lien de vérification vient de vous être envoyé.');
    }

    public function registerRecruiter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:150'],
            'company_name' => ['required', 'string', 'max:180'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'website' => ['nullable', 'url', 'max:190'],
            'country_code' => ['required', 'string', 'size:2'],
            'preferred_locale' => ['required', 'in:fr,en,de,es'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['contact_name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'account_type' => 'recruiter',
                'status' => 'active',
                'preferred_locale' => $data['preferred_locale'],
            ]);

            $baseSlug = Str::slug($data['company_name']) ?: 'company';
            $company = Company::create([
                'name' => $data['company_name'],
                'slug' => $baseSlug . '-' . Str::lower(Str::random(6)),
                'website' => $data['website'] ?? null,
                'country_code' => strtoupper($data['country_code']),
                'status' => 'pending',
                'created_by' => $user->id,
            ]);

            CompanyMember::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role' => 'owner',
                'status' => 'active',
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()->route('recruiter.dashboard')->with('status', 'Compte créé. Votre entreprise sera vérifiée avant activation complète.');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = Str::lower($data['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Trop de tentatives. Réessayez dans ' . RateLimiter::availableIn($key) . ' secondes.']);
        }

        if (!Auth::attempt(['email' => mb_strtolower($data['email']), 'password' => $data['password'], 'status' => 'active'], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Identifiants incorrects ou compte indisponible.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return match (Auth::user()->account_type) {
            'admin' => redirect()->route('admin.dashboard'),
            'recruiter' => redirect()->route('recruiter.dashboard'),
            default => redirect()->route('candidate.dashboard'),
        };
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }

    public function candidateDashboard(): View|RedirectResponse
    {
        abort_unless(Auth::user()->account_type === 'candidate', 403);
        $profile = Auth::user()->candidateProfile;
        $notifications = CandidateNotification::query()->where('candidate_profile_id', $profile->id)->latest()->limit(5)->get();
        $unreadNotificationCount = CandidateNotification::query()->where('candidate_profile_id', $profile->id)->whereNull('read_at')->count();
        $hasCurrentCvSharingConsent = PrivacyConsent::hasCurrentGrant($profile->id);

        return view('dashboards.candidate', compact('profile', 'notifications', 'unreadNotificationCount', 'hasCurrentCvSharingConsent'));
    }

    public function recruiterDashboard(): View|RedirectResponse
    {
        abort_unless(Auth::user()->account_type === 'recruiter', 403);
        $memberships = Auth::user()->companyMemberships()->with('company')
            ->where('status', 'active')->get();
        $verified = $memberships->filter(fn ($membership) => $membership->company?->status === 'verified')->values();
        $company = $verified->count() === 1 ? $verified->first()->company : ($memberships->count() === 1 ? $memberships->first()->company : null);
        $assessmentRows = collect();
        $assessmentStats = ['applications' => 0, 'audio_submitted' => 0, 'quiz_completed' => 0, 'reviews' => 0];

        if ($company && $company->status === 'verified' && $verified->count() === 1) {
            $base = DB::table('applications')
                ->join('job_offers', 'job_offers.id', '=', 'applications.job_offer_id')
                ->join('candidate_profiles', 'candidate_profiles.id', '=', 'applications.candidate_profile_id')
                ->leftJoin('candidate_language_assessments', 'candidate_language_assessments.candidate_profile_id', '=', 'candidate_profiles.id')
                ->leftJoin('application_language_reviews', function ($join) use ($company) {
                    $join->on('application_language_reviews.application_id', '=', 'applications.id')
                        ->where('application_language_reviews.company_id', '=', $company->id);
                })
                ->where('job_offers.company_id', $company->id)
                ->whereNull('applications.withdrawn_at')
                ->where('applications.status', '!=', 'withdrawn');

            $assessmentStats = [
                'applications' => (clone $base)->count(),
                'audio_submitted' => (clone $base)->whereNotNull('candidate_language_assessments.audio_submitted_at')->count(),
                'quiz_completed' => (clone $base)->whereNotNull('candidate_language_assessments.quiz_completed_at')->count(),
                'reviews' => (clone $base)->whereNotNull('application_language_reviews.id')->count(),
            ];

            $assessmentRows = (clone $base)
                ->select(
                    'applications.id as application_id', 'applications.status as application_status',
                    'applications.submitted_at', 'candidate_profiles.public_id',
                    'candidate_language_assessments.native_language',
                    'candidate_language_assessments.audio_submitted_at',
                    'candidate_language_assessments.quiz_completed_at',
                    'candidate_language_assessments.english_level',
                    'candidate_language_assessments.native_level',
                    'candidate_language_assessments.quiz_score',
                    'application_language_reviews.id as review_id',
                    'job_offers.title as offer_title'
                )
                ->orderByDesc('applications.submitted_at')->limit(10)->get();
        }
        return view('dashboards.recruiter', compact('company', 'assessmentStats', 'assessmentRows'));
    }
}
