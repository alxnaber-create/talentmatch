<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'in:candidate,recruiter,admin'],
            'status' => ['nullable', 'in:active,suspended'],
            'verification' => ['nullable', 'in:verified,unverified'],
        ]);

        $users = DB::table('users')
            ->select('id', 'name', 'email', 'account_type', 'status', 'email_verified_at', 'created_at')
            ->when($data['q'] ?? null, function ($query, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $query->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('account_type', $type))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(($data['verification'] ?? null) === 'verified', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->when(($data['verification'] ?? null) === 'unverified', fn ($query) => $query->whereNull('email_verified_at'))
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'counts' => [
                'total' => DB::table('users')->count(),
                'active' => DB::table('users')->where('status', 'active')->count(),
                'suspended' => DB::table('users')->where('status', 'suspended')->count(),
                'unverified' => DB::table('users')->whereNull('email_verified_at')->count(),
            ],
        ]);
    }

    public function updateStatus(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        abort_if((int) $request->user()->id === $user && $data['status'] !== 'active', 422, 'Vous ne pouvez pas suspendre votre propre compte.');

        DB::transaction(function () use ($request, $user, $data) {
            $target = DB::table('users')->where('id', $user)->lockForUpdate()->first();
            abort_unless($target, 404);
            abort_if($target->account_type === 'admin' && $data['status'] !== 'active', 403, 'La suspension d’un administrateur nécessite une procédure séparée.');
            abort_if($target->status === $data['status'], 422, 'Ce compte possède déjà ce statut.');

            DB::table('users')->where('id', $user)->update([
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => 'user.status_changed',
                'subject_type' => 'user',
                'subject_id' => $user,
                'metadata' => json_encode([
                    'from' => $target->status,
                    'to' => $data['status'],
                    'reason' => $data['reason'] ?? null,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut du compte mis à jour et action enregistrée dans le journal d’audit.');
    }
}
