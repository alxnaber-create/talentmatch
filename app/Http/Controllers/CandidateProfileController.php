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
        ]);
        $profile->update([
            ...$data,
            'country_code' => array_key_exists('country_code', $data) && $data['country_code'] !== null
                ? strtoupper($data['country_code'])
                : ($profile->country_code ?? null),
        ]);
        return redirect()->route('candidate.profile.edit')->with('status', 'Votre profil a été mis à jour.');
    }
}
