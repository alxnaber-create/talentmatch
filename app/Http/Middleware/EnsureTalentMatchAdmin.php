<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTalentMatchAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('talentmatch.admin_emails', []);
        $email = mb_strtolower((string) $request->user()?->email);

        abort_unless($request->user() && in_array($email, array_map('mb_strtolower', $allowed), true), 403);

        return $next($request);
    }
}
