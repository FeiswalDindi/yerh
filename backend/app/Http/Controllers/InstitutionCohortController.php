<?php

namespace App\Http\Controllers;

use App\Domain\Incubation\InstitutionCohortAccess;
use App\Domain\Incubation\InstitutionReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InstitutionCohortController extends Controller
{
    public function publicIndex(): JsonResponse
    {
        $cohorts = DB::table('institution_cohorts as cohort')
            ->join('institutions as institution', 'institution.id', '=', 'cohort.institution_id')
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->whereIn('cohort.status', ['open', 'upcoming', 'in_progress'])
            ->orderByRaw("CASE cohort.status WHEN 'open' THEN 0 WHEN 'upcoming' THEN 1 ELSE 2 END")
            ->orderBy('cohort.starts_on')
            ->get([
                'cohort.id',
                'cohort.institution_id',
                'cohort.name',
                'cohort.term_code',
                'cohort.starts_on',
                'cohort.ends_on',
                'cohort.application_opens_at',
                'cohort.application_closes_at',
                'cohort.capacity',
                'cohort.status',
                'cohort.description',
                'institution.name as institution_name',
                'institution.slug as institution_slug',
                'institution.kind as institution_kind',
            ]);

        $counts = DB::table('ventures')
            ->whereIn('cohort_id', $cohorts->pluck('id'))
            ->where('status', '!=', 'rejected')
            ->groupBy('cohort_id')
            ->selectRaw('cohort_id, count(*) as total')
            ->pluck('total', 'cohort_id');

        $data = $cohorts->map(function (object $cohort) use ($counts): array {
            $state = InstitutionCohortAccess::intakeState($cohort);
            $activeCount = (int) ($counts[$cohort->id] ?? 0);
            $spotsRemaining = $cohort->capacity !== null ? max(0, (int) $cohort->capacity - $activeCount) : null;
            $accepting = $state['accepting'] && ($spotsRemaining === null || $spotsRemaining > 0);
            $reason = $state['accepting'] && $spotsRemaining === 0
                ? 'This cohort has reached its maximum venture capacity.'
                : $state['reason'];

            return [
                'id' => (int) $cohort->id,
                'institution_id' => (int) $cohort->institution_id,
                'institution_name' => $cohort->institution_name,
                'institution_slug' => $cohort->institution_slug,
                'institution_kind' => $cohort->institution_kind,
                'name' => $cohort->name,
                'term_code' => $cohort->term_code,
                'starts_on' => substr((string) $cohort->starts_on, 0, 10),
                'ends_on' => substr((string) $cohort->ends_on, 0, 10),
                'application_opens_at' => $cohort->application_opens_at ? substr((string) $cohort->application_opens_at, 0, 10) : null,
                'application_closes_at' => $cohort->application_closes_at ? substr((string) $cohort->application_closes_at, 0, 10) : null,
                'capacity' => $cohort->capacity !== null ? (int) $cohort->capacity : null,
                'active_ventures_count' => $activeCount,
                'spots_remaining' => $spotsRemaining,
                'status' => $cohort->status,
                'description' => $cohort->description,
                'accepting_submissions' => $accepting,
                'intake_reason' => $reason,
            ];
        })->values();

        return response()->json(['data' => $data])
            ->header('Cache-Control', 'public, max-age=10, s-maxage=30, stale-while-revalidate=180')
            ->header('CDN-Cache-Control', 'public, max-age=30, stale-while-revalidate=180')
            ->header('Vercel-CDN-Cache-Control', 'public, max-age=30, stale-while-revalidate=180');
    }

    public function publicShow(int $id): JsonResponse
    {
        $cohort = DB::table('institution_cohorts as cohort')
            ->join('institutions as institution', 'institution.id', '=', 'cohort.institution_id')
            ->where('cohort.id', $id)
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->where('cohort.status', '!=', 'archived')
            ->first([
                'cohort.id',
                'cohort.institution_id',
                'cohort.name',
                'cohort.term_code',
                'cohort.starts_on',
                'cohort.ends_on',
                'cohort.application_opens_at',
                'cohort.application_closes_at',
                'cohort.capacity',
                'cohort.status',
                'cohort.description',
                'institution.name as institution_name',
                'institution.slug as institution_slug',
                'institution.kind as institution_kind',
            ]) ?? abort(404);

        $activeCount = InstitutionCohortAccess::activeVentureCount((int) $cohort->id);
        $state = InstitutionCohortAccess::intakeState($cohort);
        $spotsRemaining = $cohort->capacity !== null ? max(0, (int) $cohort->capacity - $activeCount) : null;
        $accepting = $state['accepting'] && ($spotsRemaining === null || $spotsRemaining > 0);
        $reason = $state['accepting'] && $spotsRemaining === 0
            ? 'This cohort has reached its maximum venture capacity.'
            : $state['reason'];

        return response()->json(['data' => [
            'id' => (int) $cohort->id,
            'institution_id' => (int) $cohort->institution_id,
            'institution_name' => $cohort->institution_name,
            'institution_slug' => $cohort->institution_slug,
            'institution_kind' => $cohort->institution_kind,
            'name' => $cohort->name,
            'term_code' => $cohort->term_code,
            'starts_on' => substr((string) $cohort->starts_on, 0, 10),
            'ends_on' => substr((string) $cohort->ends_on, 0, 10),
            'application_opens_at' => $cohort->application_opens_at ? substr((string) $cohort->application_opens_at, 0, 10) : null,
            'application_closes_at' => $cohort->application_closes_at ? substr((string) $cohort->application_closes_at, 0, 10) : null,
            'capacity' => $cohort->capacity !== null ? (int) $cohort->capacity : null,
            'active_ventures_count' => $activeCount,
            'spots_remaining' => $spotsRemaining,
            'status' => $cohort->status,
            'description' => $cohort->description,
            'accepting_submissions' => $accepting,
            'intake_reason' => $reason,
        ]])
            ->header('Cache-Control', 'public, max-age=10, s-maxage=30, stale-while-revalidate=180')
            ->header('CDN-Cache-Control', 'public, max-age=30, stale-while-revalidate=180')
            ->header('Vercel-CDN-Cache-Control', 'public, max-age=30, stale-while-revalidate=180');
    }

    public function founderCohorts(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless(in_array($actor->role, ['guest', 'entrepreneur'], true), 403);

        $institution = DB::table('institution_memberships as membership')
            ->join('institutions as institution', 'institution.id', '=', 'membership.institution_id')
            ->where('membership.user_id', $actor->id)
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->first([
                'institution.id',
                'institution.name',
                'institution.slug',
                'institution.kind',
            ]);

        if (! $institution) {
            return response()->json(['data' => [
                'institution' => null,
                'cohorts' => [],
                'open_cohorts_count' => 0,
                'eligible_cohorts_count' => 0,
                'on_waitlist' => false,
            ]])->header('Cache-Control', 'private, no-store');
        }

        $cohorts = DB::table('institution_cohorts')
            ->where('institution_id', $institution->id)
            ->where('status', '!=', 'archived')
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'upcoming' THEN 1 WHEN 'in_progress' THEN 2 ELSE 3 END")
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();

        $cohortIds = $cohorts->pluck('id');
        $activeCounts = DB::table('ventures')
            ->whereIn('cohort_id', $cohortIds)
            ->where('status', '!=', 'rejected')
            ->groupBy('cohort_id')
            ->selectRaw('cohort_id, count(*) as total')
            ->pluck('total', 'cohort_id');

        $myVentures = DB::table('ventures')
            ->where('owner_id', $actor->id)
            ->whereNotNull('cohort_id')
            ->get(['id', 'cohort_id', 'name', 'status'])
            ->keyBy('cohort_id');

        $onWaitlist = DB::table('cohort_waitlist_signups')
            ->where('institution_id', $institution->id)
            ->where(function ($query) use ($actor): void {
                $query->where('user_id', $actor->id)
                    ->orWhereRaw('LOWER(email) = ?', [strtolower($actor->email)]);
            })
            ->whereNull('intake_notified_at')
            ->exists();

        $openCount = 0;
        $eligibleCount = 0;

        $mapped = $cohorts->map(function (object $cohort) use ($activeCounts, $myVentures, &$openCount, &$eligibleCount): array {
            $state = InstitutionCohortAccess::intakeState($cohort);
            $activeCount = (int) ($activeCounts[$cohort->id] ?? 0);
            $spotsRemaining = $cohort->capacity !== null ? max(0, (int) $cohort->capacity - $activeCount) : null;
            $existing = $myVentures->get($cohort->id);
            $isFull = $spotsRemaining !== null && $spotsRemaining <= 0;
            $accepting = $state['accepting'] && ! $isFull;
            $reason = $state['accepting'] && $isFull
                ? 'This cohort has reached its maximum venture capacity.'
                : $state['reason'];

            if ($accepting) {
                $openCount++;
                if (! $existing) {
                    $eligibleCount++;
                }
            }

            return [
                'id' => (int) $cohort->id,
                'name' => $cohort->name,
                'term_code' => $cohort->term_code,
                'starts_on' => substr((string) $cohort->starts_on, 0, 10),
                'ends_on' => substr((string) $cohort->ends_on, 0, 10),
                'application_opens_at' => $cohort->application_opens_at ? substr((string) $cohort->application_opens_at, 0, 10) : null,
                'application_closes_at' => $cohort->application_closes_at ? substr((string) $cohort->application_closes_at, 0, 10) : null,
                'capacity' => $cohort->capacity !== null ? (int) $cohort->capacity : null,
                'active_ventures_count' => $activeCount,
                'spots_remaining' => $spotsRemaining,
                'status' => $cohort->status,
                'description' => $cohort->description,
                'accepting_submissions' => $accepting,
                'intake_reason' => $reason,
                'already_submitted' => $existing !== null,
                'existing_venture_id' => $existing ? (int) $existing->id : null,
                'existing_venture_name' => $existing?->name,
                'existing_venture_status' => $existing?->status,
            ];
        })->values();

        return response()->json(['data' => [
            'institution' => [
                'id' => (int) $institution->id,
                'name' => $institution->name,
                'slug' => $institution->slug,
                'kind' => $institution->kind,
            ],
            'cohorts' => $mapped,
            'open_cohorts_count' => $openCount,
            'eligible_cohorts_count' => $eligibleCount,
            'on_waitlist' => $onWaitlist,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function adminIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $cohorts = DB::table('institution_cohorts as cohort')
            ->join('institutions as institution', 'institution.id', '=', 'cohort.institution_id')
            ->orderByDesc('cohort.starts_on')
            ->orderByDesc('cohort.id')
            ->get([
                'cohort.*',
                'institution.name as institution_name',
                'institution.slug as institution_slug',
                'institution.kind as institution_kind',
            ]);

        return response()->json(['data' => $this->decorateCohorts($cohorts)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, string $slug): JsonResponse
    {
        $institution = InstitutionReview::scope($request->user(), $slug);

        $cohorts = DB::table('institution_cohorts as cohort')
            ->where('cohort.institution_id', $institution->id)
            ->orderByDesc('cohort.starts_on')
            ->orderByDesc('cohort.id')
            ->get();

        $waitlistCount = DB::table('cohort_waitlist_signups')
            ->where('institution_id', $institution->id)
            ->whereNull('intake_notified_at')
            ->count();

        return response()->json(['data' => [
            'access' => $institution->access,
            'institution' => [
                'id' => (int) $institution->id,
                'name' => $institution->name,
                'slug' => $institution->slug,
                'kind' => $institution->kind,
            ],
            'waitlist_count' => $waitlistCount,
            'cohorts' => $this->decorateCohorts($cohorts, $institution),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $actor = $request->user();
        [$cohort, $institution] = DB::transaction(function () use ($request, $slug, $actor): array {
            $institution = InstitutionReview::scope($actor, $slug, write: true);
            $data = $this->validateCohort($request, (int) $institution->id);

            $id = DB::table('institution_cohorts')->insertGetId([
                ...$data,
                'institution_id' => $institution->id,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $cohort = DB::table('institution_cohorts')->where('id', $id)->first();

            return [$cohort, $institution];
        }, 3);

        if ($cohort && $cohort->status === 'open') {
            InstitutionCohortAccess::notifyOpenedIntake($cohort, $institution);
        }

        return response()->json(['data' => [
            'id' => (int) $cohort->id,
            'status' => $cohort->status,
        ]], 201);
    }

    public function update(Request $request, string $slug, int $id): JsonResponse
    {
        $actor = $request->user();
        [$cohort, $institution] = DB::transaction(function () use ($request, $slug, $id, $actor): array {
            $institution = InstitutionReview::scope($actor, $slug, write: true);
            $existing = DB::table('institution_cohorts')
                ->where('id', $id)
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->first() ?? abort(404);

            $data = $this->validateCohort($request, (int) $institution->id, $id);

            if ($data['capacity'] !== null) {
                $activeVentures = InstitutionCohortAccess::activeVentureCount($id);
                if ((int) $data['capacity'] < $activeVentures) {
                    throw ValidationException::withMessages([
                        'capacity' => "Capacity cannot be lower than the {$activeVentures} active ventures already in this cohort.",
                    ]);
                }
            }

            DB::table('institution_cohorts')
                ->where('id', $id)
                ->update([
                    ...$data,
                    'updated_at' => now(),
                ]);

            $updated = DB::table('institution_cohorts')->where('id', $id)->first();

            return [$updated, $institution];
        }, 3);

        if ($cohort && $cohort->status === 'open') {
            InstitutionCohortAccess::notifyOpenedIntake($cohort, $institution);
        }

        return response()->json(['data' => [
            'id' => (int) $cohort->id,
            'status' => $cohort->status,
        ]]);
    }

    public function destroy(Request $request, string $slug, int $id): JsonResponse
    {
        $actor = $request->user();
        DB::transaction(function () use ($slug, $id, $actor): void {
            $institution = InstitutionReview::scope($actor, $slug, write: true);
            $existing = DB::table('institution_cohorts')
                ->where('id', $id)
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->first() ?? abort(404);

            $linkedVentures = DB::table('ventures')->where('cohort_id', $existing->id)->count();
            abort_if(
                $linkedVentures > 0,
                409,
                'This cohort already has submitted ventures. Set its status to archived instead of deleting it.',
            );

            DB::table('institution_cohorts')->where('id', $existing->id)->delete();
        }, 3);

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function validateCohort(Request $request, int $institutionId, ?int $ignoreId = null): array
    {
        $name = trim((string) $request->input('name', ''));
        $request->merge(['name' => $name]);

        $uniqueName = Rule::unique('institution_cohorts', 'name')
            ->where('institution_id', $institutionId);
        if ($ignoreId !== null) {
            $uniqueName = $uniqueName->ignore($ignoreId);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120', $uniqueName],
            'term_code' => ['required', 'string', Rule::in(InstitutionCohortAccess::TERMS)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'application_opens_at' => ['nullable', 'date_format:Y-m-d'],
            'application_closes_at' => ['nullable', 'date_format:Y-m-d'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'status' => ['required', 'string', Rule::in(InstitutionCohortAccess::STATUSES)],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if (
            ! empty($data['application_opens_at'])
            && ! empty($data['application_closes_at'])
            && $data['application_closes_at'] < $data['application_opens_at']
        ) {
            throw ValidationException::withMessages([
                'application_closes_at' => 'Application closing date must be on or after the opening date.',
            ]);
        }

        if (! empty($data['application_closes_at']) && $data['application_closes_at'] > $data['ends_on']) {
            throw ValidationException::withMessages([
                'application_closes_at' => 'Application closing date cannot be after the cohort end date.',
            ]);
        }

        return [
            'name' => $data['name'],
            'term_code' => $data['term_code'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'application_opens_at' => $data['application_opens_at'] ?? null,
            'application_closes_at' => $data['application_closes_at'] ?? null,
            'capacity' => isset($data['capacity']) && $data['capacity'] !== '' ? (int) $data['capacity'] : null,
            'status' => $data['status'],
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
        ];
    }

    /**
     * @param  Collection<int, object>  $cohorts
     * @return list<array<string, mixed>>
     */
    private function decorateCohorts($cohorts, ?object $institution = null): array
    {
        $ids = $cohorts->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        $ventureStats = DB::table('ventures')
            ->whereIn('cohort_id', $ids)
            ->groupBy('cohort_id')
            ->selectRaw("
                cohort_id,
                count(*) as total,
                sum(case when status = 'approved' then 1 else 0 end) as approved,
                sum(case when status = 'pending' then 1 else 0 end) as pending,
                sum(case when status = 'rejected' then 1 else 0 end) as rejected
            ")
            ->get()
            ->keyBy('cohort_id');

        $pathwayStats = DB::table('incubation_paths as path')
            ->join('ventures as venture', 'venture.id', '=', 'path.venture_id')
            ->whereIn('venture.cohort_id', $ids)
            ->groupBy('venture.cohort_id')
            ->selectRaw('
                venture.cohort_id,
                count(*) as total,
                sum(case when path.graduated_at is not null then 1 else 0 end) as graduated
            ')
            ->get()
            ->keyBy('cohort_id');

        return $cohorts->map(function (object $cohort) use ($ventureStats, $pathwayStats, $institution): array {
            $vStat = $ventureStats->get($cohort->id);
            $pStat = $pathwayStats->get($cohort->id);
            $totalVentures = (int) ($vStat->total ?? 0);
            $rejectedVentures = (int) ($vStat->rejected ?? 0);
            $activeVentures = $totalVentures - $rejectedVentures;
            $capacity = $cohort->capacity !== null ? (int) $cohort->capacity : null;
            $spotsRemaining = $capacity !== null ? max(0, $capacity - $activeVentures) : null;
            $state = InstitutionCohortAccess::intakeState($cohort);
            $accepting = $state['accepting'] && ($spotsRemaining === null || $spotsRemaining > 0);

            return [
                'id' => (int) $cohort->id,
                'institution_id' => (int) $cohort->institution_id,
                'institution_name' => $cohort->institution_name ?? $institution?->name,
                'institution_slug' => $cohort->institution_slug ?? $institution?->slug,
                'institution_kind' => $cohort->institution_kind ?? $institution?->kind,
                'name' => $cohort->name,
                'term_code' => $cohort->term_code,
                'starts_on' => substr((string) $cohort->starts_on, 0, 10),
                'ends_on' => substr((string) $cohort->ends_on, 0, 10),
                'application_opens_at' => $cohort->application_opens_at ? substr((string) $cohort->application_opens_at, 0, 10) : null,
                'application_closes_at' => $cohort->application_closes_at ? substr((string) $cohort->application_closes_at, 0, 10) : null,
                'capacity' => $capacity,
                'status' => $cohort->status,
                'description' => $cohort->description,
                'moodle_group_id' => $cohort->moodle_group_id ? (int) $cohort->moodle_group_id : null,
                'accepting_submissions' => $accepting,
                'intake_reason' => $state['accepting'] && $spotsRemaining === 0
                    ? 'This cohort has reached its maximum venture capacity.'
                    : $state['reason'],
                'ventures_count' => $totalVentures,
                'active_ventures_count' => $activeVentures,
                'approved_ventures_count' => (int) ($vStat->approved ?? 0),
                'pending_ventures_count' => (int) ($vStat->pending ?? 0),
                'rejected_ventures_count' => $rejectedVentures,
                'spots_remaining' => $spotsRemaining,
                'pathways_count' => (int) ($pStat->total ?? 0),
                'graduated_count' => (int) ($pStat->graduated ?? 0),
                'created_at' => $cohort->created_at,
            ];
        })->values()->all();
    }
}
