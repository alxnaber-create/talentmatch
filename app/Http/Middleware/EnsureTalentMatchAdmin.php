<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTalentMatchAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = array_map('mb_strtolower', config('talentmatch.admin_emails', []));
        $user = $request->user();
        $email = mb_strtolower((string) $user?->email);

        abort_unless(
            $user && $user->account_type === 'admin' && in_array($email, $allowed, true),
            403
        );

        return $next($request);
    }
}
