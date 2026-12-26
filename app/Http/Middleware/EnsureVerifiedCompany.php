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

        $hasVerifiedCompany = $user->companyMemberships()
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'verified'))
            ->exists();

        abort_unless($hasVerifiedCompany, 403, 'Votre entreprise doit être vérifiée avant cette action.');

        return $next($request);
    }
}
