<?php

namespace App\Http\Controllers;

use App\Models\CandidateIdentity;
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
    public function showCandidateRegistration(): View { return view('auth.register-candidate'); }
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
            'cv_sharing_consent' => ['nullable', 'accepted'],
        ]);

        $prefix = ['fr' => 'FR', 'de' => 'GE', 'es' => 'ES'][$data['native_language']];
        $profile = DB::transaction(function () use ($data, $prefix) {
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
                    'policy_version' => '1.0',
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
        return view('dashboards.candidate', ['profile' => Auth::user()->candidateProfile]);
    }

    public function recruiterDashboard(): View|RedirectResponse
    {
        abort_unless(Auth::user()->account_type === 'recruiter', 403);
        $company = Auth::user()->companyMemberships()->with('company')->where('status', 'active')->first()?->company;
        return view('dashboards.recruiter', compact('company'));
    }
}
