<?php

namespace App\Http\Controllers;

use App\Models\CandidateNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CandidateNotificationController extends Controller
{
    private function profileId(Request $request): int
    {
        abort_unless($request->user()->account_type === 'candidate', 403);

        return (int) $request->user()->candidateProfile()->firstOrFail()->id;
    }

    public function index(Request $request): View
    {
        $profileId = $this->profileId($request);

        $notifications = CandidateNotification::query()
            ->where('candidate_profile_id', $profileId)
            ->latest()
            ->paginate(20);

        return view('candidate.notifications.index', compact('notifications'));
    }

    public function markRead(Request $request, int $notification): RedirectResponse
    {
        CandidateNotification::query()
            ->where('candidate_profile_id', $this->profileId($request))
            ->whereKey($notification)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('status', 'Notification marquée comme lue.');
    }
}
