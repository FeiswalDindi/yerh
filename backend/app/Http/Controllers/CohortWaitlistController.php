<?php

namespace App\Http\Controllers;

use App\Notifications\CohortWaitlistConfirmed;
use App\Notifications\WorkspaceAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class CohortWaitlistController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'cohort_key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/'],
            'cohort_title' => ['required', 'string', 'min:3', 'max:160'],
            'institution_slug' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $email = Str::lower(trim($data['email']));
        $name = trim($data['name']);
        $cohortKey = trim($data['cohort_key']);
        $cohortTitle = trim($data['cohort_title']);
        $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;

        $institution = null;
        $slug = isset($data['institution_slug']) ? trim($data['institution_slug']) : '';
        if ($slug !== '') {
            $institution = DB::table('institutions')
                ->where('slug', $slug)
                ->where('status', 'active')
                ->first(['id', 'name']);
        }

        $outcome = DB::transaction(function () use ($cohortKey, $cohortTitle, $institution, $actor, $name, $email, $notes): array {
            $existing = DB::table('cohort_waitlist_signups')
                ->where('cohort_key', $cohortKey)
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            $now = now();
            if ($existing) {
                DB::table('cohort_waitlist_signups')
                    ->where('id', $existing->id)
                    ->update([
                        'name' => $name,
                        'cohort_title' => $cohortTitle,
                        'institution_id' => $institution?->id ?? $existing->institution_id,
                        'institution_name' => $institution?->name ?? $existing->institution_name,
                        'user_id' => $actor?->id ?? $existing->user_id,
                        'notes' => $notes ?? $existing->notes,
                        'updated_at' => $now,
                    ]);

                return ['id' => (int) $existing->id, 'already_registered' => true];
            }

            $id = DB::table('cohort_waitlist_signups')->insertGetId([
                'cohort_key' => $cohortKey,
                'cohort_title' => $cohortTitle,
                'institution_id' => $institution?->id,
                'institution_name' => $institution?->name,
                'user_id' => $actor?->id,
                'name' => $name,
                'email' => $email,
                'notes' => $notes,
                'notified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => (int) $id, 'already_registered' => false];
        });

        Notification::route('mail', $email)->notify(new CohortWaitlistConfirmed(
            $name,
            $cohortTitle,
            $institution?->name,
        ));

        if ($actor && $actor->isActive() && $actor->hasVerifiedEmail()) {
            $actor->notify(new WorkspaceAlert(
                "You're on the early-access list for {$cohortTitle}. We will email you as soon as cohort enrolment opens.",
                '/incubation-pathway',
            ));
        }

        return response()->json([
            'data' => [
                'id' => $outcome['id'],
                'already_registered' => $outcome['already_registered'],
                'message' => "Coming soon! We've sent a confirmation email to {$email} and will alert you as soon as {$cohortTitle} opens for enrolment.",
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $rows = DB::table('cohort_waitlist_signups')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store');
    }
}
