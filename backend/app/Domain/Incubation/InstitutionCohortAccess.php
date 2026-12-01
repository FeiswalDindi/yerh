<?php

namespace App\Domain\Incubation;

use App\Notifications\CohortIntakeOpened;
use App\Support\WorkspaceNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class InstitutionCohortAccess
{
    /** @var list<string> */
    public const TERMS = ['jan-apr', 'may-aug', 'sept-dec', 'custom'];

    /** @var list<string> */
    public const STATUSES = ['upcoming', 'open', 'in_progress', 'completed', 'archived'];

    /**
     * @return array{accepting: bool, reason: ?string}
     */
    public static function intakeState(object $cohort, ?Carbon $now = null): array
    {
        $today = ($now ?? now())->toDateString();
        $status = (string) ($cohort->status ?? 'upcoming');

        if ($status === 'upcoming') {
            return [
                'accepting' => false,
                'reason' => 'This cohort intake has not opened yet.',
            ];
        }

        if ($status === 'in_progress') {
            return [
                'accepting' => false,
                'reason' => 'This cohort is already in progress and no longer accepting new ventures.',
            ];
        }

        if ($status === 'completed') {
            return [
                'accepting' => false,
                'reason' => 'This cohort has completed.',
            ];
        }

        if ($status === 'archived') {
            return [
                'accepting' => false,
                'reason' => 'This cohort has been archived.',
            ];
        }

        if ($status !== 'open') {
            return [
                'accepting' => false,
                'reason' => 'This cohort is not accepting submissions.',
            ];
        }

        $opensAt = ! empty($cohort->application_opens_at) ? substr((string) $cohort->application_opens_at, 0, 10) : null;
        if ($opensAt !== null && $today < $opensAt) {
            return [
                'accepting' => false,
                'reason' => "Applications for this cohort open on {$opensAt}.",
            ];
        }

        $closesAt = ! empty($cohort->application_closes_at) ? substr((string) $cohort->application_closes_at, 0, 10) : null;
        if ($closesAt !== null && $today > $closesAt) {
            return [
                'accepting' => false,
                'reason' => "Applications for this cohort closed on {$closesAt}.",
            ];
        }

        return [
            'accepting' => true,
            'reason' => null,
        ];
    }

    public static function canResubmitInto(object $cohort): bool
    {
        return in_array((string) ($cohort->status ?? ''), ['open', 'in_progress'], true);
    }

    public static function activeVentureCount(int $cohortId, ?int $excludeVentureId = null): int
    {
        return (int) DB::table('ventures')
            ->where('cohort_id', $cohortId)
            ->where('status', '!=', 'rejected')
            ->when($excludeVentureId !== null, fn ($query) => $query->where('id', '!=', $excludeVentureId))
            ->count();
    }

    public static function notifyOpenedIntake(object $cohort, object $institution): void
    {
        if (($cohort->status ?? null) !== 'open' || ! empty($cohort->opened_notified_at)) {
            return;
        }

        $claimed = DB::table('institution_cohorts')
            ->where('id', $cohort->id)
            ->whereNull('opened_notified_at')
            ->update(['opened_notified_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        $memberIds = DB::table('institution_memberships as membership')
            ->join('users', 'users.id', '=', 'membership.user_id')
            ->where('membership.institution_id', $institution->id)
            ->whereNull('users.suspended_at')
            ->whereNotNull('users.email_verified_at')
            ->pluck('users.id');

        foreach ($memberIds as $userId) {
            WorkspaceNotifier::notifyUser(
                (int) $userId,
                "Cohort intake is now open at {$institution->name}: {$cohort->name}. You can now submit your venture from your dashboard.",
                '/dashboard/workspace?tab=ventures',
            );
        }

        $waitlistRows = DB::table('cohort_waitlist_signups')
            ->where('institution_id', $institution->id)
            ->whereNull('intake_notified_at')
            ->get(['id', 'name', 'email']);

        $notifiedEmails = [];
        foreach ($waitlistRows as $signup) {
            $email = strtolower(trim((string) $signup->email));
            if ($email === '' || isset($notifiedEmails[$email])) {
                continue;
            }
            $notifiedEmails[$email] = true;
            try {
                Notification::route('mail', [$email => (string) $signup->name])
                    ->notify(new CohortIntakeOpened(
                        recipientName: (string) $signup->name,
                        institutionName: (string) $institution->name,
                        cohortName: (string) $cohort->name,
                        startsOn: substr((string) $cohort->starts_on, 0, 10),
                        endsOn: substr((string) $cohort->ends_on, 0, 10),
                        closesAt: ! empty($cohort->application_closes_at)
                            ? substr((string) $cohort->application_closes_at, 0, 10)
                            : null,
                    ));
            } catch (Throwable $exception) {
                Log::warning('Could not deliver cohort intake opened notification.', [
                    'cohort_id' => $cohort->id,
                    'email' => $email,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($waitlistRows->isNotEmpty()) {
            DB::table('cohort_waitlist_signups')
                ->whereIn('id', $waitlistRows->pluck('id'))
                ->update(['intake_notified_at' => now(), 'updated_at' => now()]);
        }
    }
}
