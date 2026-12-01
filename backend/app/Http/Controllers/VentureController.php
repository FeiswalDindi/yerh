<?php

namespace App\Http\Controllers;

use App\Domain\Incubation\InstitutionCohortAccess;
use App\Domain\Incubation\InstitutionReview;
use App\Support\WorkspaceNotifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class VentureController extends Controller
{
    public function index(Request $request, ?string $slug = null): JsonResponse
    {
        $actor = $request->user();
        $institution = $slug === null ? null : InstitutionReview::scope($actor, $slug);
        abort_unless($institution || in_array($actor->role, ['entrepreneur', 'admin'], true), 403);
        $query = DB::table('ventures')
            ->join('institutions', 'ventures.institution_id', '=', 'institutions.id')
            ->join('users', 'ventures.owner_id', '=', 'users.id')
            ->leftJoin('institution_cohorts as cohort', 'cohort.id', '=', 'ventures.cohort_id')
            ->select(
                'ventures.id',
                'ventures.name',
                'ventures.sector',
                'ventures.location',
                'ventures.description',
                'ventures.status',
                'ventures.decision_note',
                'ventures.review_version',
                'ventures.platform_hold',
                'ventures.institution_id',
                'ventures.cohort_id',
                'institutions.name as institution',
                'institutions.slug as institution_slug',
                'cohort.name as cohort_name',
                'cohort.term_code as cohort_term',
                'cohort.status as cohort_status',
                'cohort.starts_on as cohort_starts_on',
                'cohort.ends_on as cohort_ends_on',
                'users.name as owner',
            )
            ->orderByDesc('ventures.id');
        if ($institution) {
            $query->where('ventures.institution_id', $institution->id);
        } elseif ($actor->role === 'entrepreneur') {
            $query->where('ventures.owner_id', $actor->id);
        } elseif ($request->boolean('exceptions')) {
            $query->where('institutions.status', 'active')
                ->whereNotExists(InstitutionReview::reviewers('ventures.institution_id'));
        }

        if ($request->filled('cohort_id')) {
            $cohortParam = (string) $request->query('cohort_id');
            if ($cohortParam === 'none') {
                $query->whereNull('ventures.cohort_id');
            } elseif (ctype_digit($cohortParam)) {
                $query->where('ventures.cohort_id', (int) $cohortParam);
            }
        }
        if ($actor->role === 'admin' && ! $institution && $request->filled('institution_id') && ctype_digit((string) $request->query('institution_id'))) {
            $query->where('ventures.institution_id', (int) $request->query('institution_id'));
        }

        return response()->json(['data' => $query->get()])->header('Cache-Control', 'private, no-store');
    }

    public function institutionVentures(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $teams = DB::table('school_ventures as team')
            ->join('school_cohorts as cohort', 'cohort.id', '=', 'team.cohort_id')
            ->join('institutions as institution', 'institution.id', '=', 'cohort.institution_id')
            ->select('team.id', 'team.name', 'team.description', 'team.sector', 'institution.name as institution',
                'institution.slug', 'cohort.name as cohort', 'cohort.id as cohort_id')
            ->orderBy('institution.name')->orderBy('team.name')->get();

        return response()->json(['data' => $teams]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'entrepreneur', 403);
        $institutionId = DB::table('institution_memberships as membership')
            ->join('institutions as institution', 'membership.institution_id', '=', 'institution.id')
            ->where('membership.user_id', $actor->id)
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->value('institution.id');
        abort_unless($institutionId, 403, 'An active institution affiliation is required.');

        $data = $this->validateVenture($request, requireCohort: true);
        $cohortId = (int) $data['cohort_id'];

        try {
            [$id, $cohortName] = DB::transaction(function () use ($actor, $institutionId, $cohortId, $data): array {
                $cohort = DB::table('institution_cohorts')
                    ->where('id', $cohortId)
                    ->where('institution_id', $institutionId)
                    ->lockForUpdate()
                    ->first();

                if (! $cohort) {
                    throw ValidationException::withMessages([
                        'cohort_id' => 'Select an open cohort belonging to your institution.',
                    ]);
                }

                $intake = InstitutionCohortAccess::intakeState($cohort);
                if (! $intake['accepting']) {
                    throw ValidationException::withMessages([
                        'cohort_id' => $intake['reason'] ?? 'This cohort is not accepting submissions.',
                    ]);
                }

                $alreadySubmitted = DB::table('ventures')
                    ->where('owner_id', $actor->id)
                    ->where('cohort_id', $cohort->id)
                    ->exists();
                if ($alreadySubmitted) {
                    throw ValidationException::withMessages([
                        'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
                    ]);
                }

                if ($cohort->capacity !== null) {
                    $activeCount = InstitutionCohortAccess::activeVentureCount((int) $cohort->id);
                    if ($activeCount >= (int) $cohort->capacity) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'This cohort has reached its maximum venture capacity.',
                        ]);
                    }
                }

                $id = DB::table('ventures')->insertGetId([
                    'name' => $data['name'],
                    'sector' => $data['sector'],
                    'location' => $data['location'],
                    'description' => $data['description'],
                    'owner_id' => $actor->id,
                    'institution_id' => $institutionId,
                    'cohort_id' => $cohort->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [$id, (string) $cohort->name];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
            ]);
        }

        InstitutionReview::notify(
            (int) $institutionId,
            "{$actor->name} submitted a new venture for approval ({$cohortName}): {$data['name']}.",
            'ventures',
        );

        return response()->json(['data' => ['id' => $id, 'cohort_id' => $cohortId]], 201);
    }

    public function resubmit(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'entrepreneur', 403);
        $data = $this->validateVenture($request, requireCohort: false);

        try {
            $record = DB::transaction(function () use ($actor, $id, $data): object {
                $ventureQuery = DB::table('ventures')->where('id', $id)->where('owner_id', $actor->id);
                $record = (clone $ventureQuery)->lockForUpdate()->first(['id', 'institution_id', 'cohort_id', 'status', 'platform_hold']) ?? abort(404);
                abort_unless($record->status === 'rejected' && ! $record->platform_hold, 409, 'Only a rejected venture can be resubmitted.');

                $currentCohortId = $record->cohort_id ? (int) $record->cohort_id : null;
                $requestedCohortId = isset($data['cohort_id']) ? (int) $data['cohort_id'] : $currentCohortId;
                $targetCohortId = $currentCohortId;

                if ($requestedCohortId !== null && $requestedCohortId !== $currentCohortId) {
                    $newCohort = DB::table('institution_cohorts')
                        ->where('id', $requestedCohortId)
                        ->where('institution_id', $record->institution_id)
                        ->lockForUpdate()
                        ->first();
                    if (! $newCohort) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'Select an open cohort belonging to your institution.',
                        ]);
                    }
                    $intake = InstitutionCohortAccess::intakeState($newCohort);
                    if (! $intake['accepting']) {
                        throw ValidationException::withMessages([
                            'cohort_id' => $intake['reason'] ?? 'This cohort is not accepting submissions.',
                        ]);
                    }
                    $duplicate = DB::table('ventures')
                        ->where('owner_id', $actor->id)
                        ->where('cohort_id', $newCohort->id)
                        ->where('id', '!=', $record->id)
                        ->exists();
                    if ($duplicate) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
                        ]);
                    }
                    if ($newCohort->capacity !== null && InstitutionCohortAccess::activeVentureCount((int) $newCohort->id, (int) $record->id) >= (int) $newCohort->capacity) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'This cohort has reached its maximum venture capacity.',
                        ]);
                    }
                    $targetCohortId = (int) $newCohort->id;
                } elseif ($currentCohortId !== null) {
                    $existingCohort = DB::table('institution_cohorts')
                        ->where('id', $currentCohortId)
                        ->lockForUpdate()
                        ->first();
                    if ($existingCohort && ! InstitutionCohortAccess::canResubmitInto($existingCohort)) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'The original cohort has closed. Select an open cohort to resubmit this venture.',
                        ]);
                    }
                    if ($existingCohort && $existingCohort->capacity !== null && InstitutionCohortAccess::activeVentureCount((int) $existingCohort->id, (int) $record->id) >= (int) $existingCohort->capacity) {
                        throw ValidationException::withMessages([
                            'cohort_id' => 'This cohort has reached its maximum venture capacity.',
                        ]);
                    }
                }

                $changed = DB::table('ventures')
                    ->where('id', $id)
                    ->where('owner_id', $actor->id)
                    ->where('status', 'rejected')
                    ->where('platform_hold', false)
                    ->update([
                        'name' => $data['name'],
                        'sector' => $data['sector'],
                        'location' => $data['location'],
                        'description' => $data['description'],
                        'cohort_id' => $targetCohortId,
                        'status' => 'pending',
                        'decision_note' => null,
                        'reviewer_id' => null,
                        'reviewed_at' => null,
                        'updated_at' => now(),
                        'review_version' => DB::raw('review_version + 1'),
                    ]);
                abort_unless($changed === 1, 409, 'Only a rejected venture can be resubmitted.');

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
            ]);
        }

        InstitutionReview::notify(
            (int) $record->institution_id,
            "{$actor->name} resubmitted venture {$data['name']} for approval.",
            'ventures',
        );

        return response()->json(['data' => ['status' => 'pending']]);
    }

    public function reviewInstitution(Request $request, string $slug, int $id): JsonResponse
    {
        return $this->review($request, $id, $slug);
    }

    public function review(Request $request, int $id, ?string $slug = null): JsonResponse
    {
        $actor = $request->user();
        $institution = $slug === null ? null : InstitutionReview::scope($actor, $slug, write: true);
        abort_unless($institution || $actor->role === 'admin', 403);
        $data = $request->validate([
            'expected_status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
            'decision' => ['required', Rule::in($request->has('expected_status') ? ['pending', 'approved', 'rejected'] : ['approved', 'rejected'])],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1500'],
            'review_version' => [$institution ? 'required' : 'sometimes', 'integer', 'min:0'],
            'platform_hold' => ['sometimes', Rule::prohibitedIf($institution !== null), 'boolean'],
        ]);
        $venture = DB::table('ventures')->where('id', $id);
        if ($institution) {
            $venture->where('institution_id', $institution->id);
        }
        $record = (clone $venture)->lockForUpdate()->first(['owner_id', 'name', 'platform_hold']) ?? abort(404);
        abort_if($institution && $record->platform_hold, 409, 'This venture is on hold by YERH.');
        abort_if($institution && (int) $record->owner_id === $actor->id, 403);
        if (isset($data['review_version'])) {
            $venture->where('review_version', $data['review_version']);
        }
        $platformHold = $data['platform_hold'] ?? $record->platform_hold;
        abort_if($platformHold && $data['decision'] !== 'rejected', 422, 'Remove the platform hold before changing the decision.');
        abort_if($record->platform_hold && ! $platformHold && empty($data['note']), 422,
            'Give a reason for removing the platform hold.');
        $changed = $venture->where('status', $data['expected_status'] ?? 'pending')->update([
            'status' => $data['decision'], 'decision_note' => $data['note'] ?? null,
            'platform_hold' => $platformHold, 'review_version' => DB::raw('review_version + 1'),
            'reviewer_id' => $request->user()->id, 'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($changed === 1, 409, 'The venture has changed. Refresh the registry before reviewing again.');

        if ($data['decision'] !== 'pending') {
            $noteSuffix = ! empty($data['note']) ? ' Note: '.$data['note'] : '';
            WorkspaceNotifier::notifyUser(
                (int) $record->owner_id,
                "Your venture {$record->name} was {$data['decision']}.{$noteSuffix}",
                '/dashboard/workspace?tab=ventures',
            );
        }

        return response()->json(['data' => ['status' => $data['decision']]]);
    }

    private function validateVenture(Request $request, bool $requireCohort = true): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'sector' => ['required', 'string', 'max:100', 'exists:marketplace_sectors,name'],
            'location' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'cohort_id' => $requireCohort
                ? ['required', 'integer', 'min:1']
                : ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
    }
}
