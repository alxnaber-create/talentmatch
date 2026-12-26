<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->account_type === 'recruiter', 403);

        if (!$user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        $verifiedCompanyCount = $user->companyMemberships()
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'verified'))
            ->count();

        abort_unless($verifiedCompanyCount === 1, 403, 'Un seul rattachement à une entreprise vérifiée est requis pour cette version.');

        return $next($request);
    }
}
