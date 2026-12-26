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
        $users = DB::table('users')
            ->select('id', 'name', 'email', 'account_type', 'status', 'email_verified_at', 'created_at')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('type'), fn ($query) => $query->where('account_type', $request->string('type')->toString()))
            ->latest()->paginate(25)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function updateStatus(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,suspended']]);
        abort_if($request->user()->id === $user && $data['status'] !== 'active', 422, 'Vous ne pouvez pas suspendre votre propre compte.');

        DB::transaction(function () use ($request, $user, $data) {
            $target = DB::table('users')->where('id', $user)->lockForUpdate()->first();
            abort_unless($target, 404);
            abort_if($target->account_type === 'admin' && $data['status'] !== 'active', 403, 'La suspension d’un administrateur nécessite une procédure séparée.');

            DB::table('users')->where('id', $user)->update(['status' => $data['status'], 'updated_at' => now()]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => 'user.status_changed',
                'subject_type' => 'user',
                'subject_id' => $user,
                'metadata' => json_encode(['from' => $target->status, 'to' => $data['status']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Statut du compte mis à jour.');
    }
}
