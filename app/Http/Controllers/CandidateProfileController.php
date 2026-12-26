<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CandidateProfileController extends Controller
{
    private function profile(Request $request)
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        return $request->user()->candidateProfile()->firstOrFail();
    }

    public function edit(Request $request): View
    {
        return view('candidate.profile.edit', ['profile' => $this->profile($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:180'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'availability' => ['nullable', 'in:immediate,within_2_weeks,within_1_month,not_available'],
            'skills_text' => ['nullable', 'string', 'max:3000'],
            'languages_text' => ['nullable', 'string', 'max:500'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $skills = collect(preg_split('/[,;\n]+/u', $data['skills_text'] ?? ''))
            ->map(fn ($value) => trim($value))->filter()->unique(fn ($value) => mb_strtolower($value))->values()->all();

        $languages = collect(preg_split('/[,;\n]+/u', $data['languages_text'] ?? ''))
            ->map(function ($entry) {
                $parts = array_map('trim', explode(':', $entry, 2));
                return ['code' => mb_strtolower($parts[0] ?? ''), 'level' => strtoupper($parts[1] ?? '')];
            })
            ->filter(fn ($entry) => preg_match('/^[a-z]{2}$/', $entry['code']) && in_array($entry['level'], ['A1','A2','B1','B2','C1','C2'], true))
            ->unique('code')->values()->all();

        $profile->update([
            'headline' => $data['headline'] ?? null,
            'summary' => $data['summary'] ?? null,
            'city' => $data['city'] ?? null,
            'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : ($profile->country_code ?? null),
            'availability' => $data['availability'] ?? null,
            'skills' => $skills,
            'languages' => $languages,
            'years_experience' => $data['years_experience'] ?? null,
        ]);

        return redirect()->route('candidate.profile.edit')->with('status', 'Votre profil a été mis à jour.');
    }
}
