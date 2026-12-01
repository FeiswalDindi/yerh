<?php

namespace App\Http\Controllers;

use App\Domain\Incubation\InstitutionCohortAccess;
use App\Domain\Incubation\InstitutionReview;
use App\Integrations\Moodle\MoodleClient;
use App\Models\User;
use App\Support\WorkspaceNotifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class VentureController extends Controller
{
    public function index(Request $request, ?string $slug = null): JsonResponse
    {
        $actor = $request->user();
        $institution = $slug === null ? null : InstitutionReview::scope($actor, $slug);
        abort_unless($institution || in_array($actor->role, ['guest', 'entrepreneur', 'admin'], true), 403);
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
                'ventures.proposal_document_path',
                'ventures.proposal_document_name',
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
        } elseif (in_array($actor->role, ['guest', 'entrepreneur'], true)) {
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

        $rows = $query->get()->map(function ($row) {
            $row->has_proposal_document = ! empty($row->proposal_document_path);
            unset($row->proposal_document_path);

            return $row;
        });

        return response()->json(['data' => $rows])->header('Cache-Control', 'private, no-store');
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
        abort_unless(in_array($actor->role, ['guest', 'entrepreneur'], true), 403);
        $institutionId = DB::table('institution_memberships as membership')
            ->join('institutions as institution', 'membership.institution_id', '=', 'institution.id')
            ->where('membership.user_id', $actor->id)
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->value('institution.id');
        abort_unless($institutionId, 403, 'An active institution affiliation is required.');

        $data = $this->validateVenture($request, requireCohort: true, requireProposal: true);
        $cohortId = (int) $data['cohort_id'];

        $proposalFile = $request->file('proposal_document');
        $storedPath = $proposalFile?->store('venture-proposals', 'local');
        abort_if($storedPath === false, 500, 'Could not store your innovation proposal document.');
        $proposalName = $proposalFile ? mb_substr($proposalFile->getClientOriginalName(), 0, 180) : null;

        try {
            [$id, $cohortName] = DB::transaction(function () use ($actor, $institutionId, $cohortId, $data, $storedPath, $proposalName): array {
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
                    'proposal_document_path' => $storedPath,
                    'proposal_document_name' => $proposalName,
                    'owner_id' => $actor->id,
                    'institution_id' => $institutionId,
                    'cohort_id' => $cohort->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [$id, (string) $cohort->name];
            }, 3);
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
                ]);
            }
            throw $exception;
        }

        InstitutionReview::notify(
            (int) $institutionId,
            "{$actor->name} submitted a new incubation venture application ({$cohortName}): {$data['name']}.",
            'ventures',
        );

        return response()->json(['data' => ['id' => $id, 'cohort_id' => $cohortId]], 201);
    }

    public function resubmit(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless(in_array($actor->role, ['guest', 'entrepreneur'], true), 403);
        $data = $this->validateVenture($request, requireCohort: false);

        $proposalFile = $request->file('proposal_document');
        $storedPath = $proposalFile?->store('venture-proposals', 'local');
        abort_if($storedPath === false, 500, 'Could not store your innovation proposal document.');
        $proposalName = $proposalFile ? mb_substr($proposalFile->getClientOriginalName(), 0, 180) : null;
        $replacedPath = null;

        try {
            $record = DB::transaction(function () use ($actor, $id, $data, $storedPath, $proposalName, &$replacedPath): object {
                $ventureQuery = DB::table('ventures')->where('id', $id)->where('owner_id', $actor->id);
                $record = (clone $ventureQuery)->lockForUpdate()->first([
                    'id', 'institution_id', 'cohort_id', 'status', 'platform_hold', 'proposal_document_path',
                ]) ?? abort(404);
                abort_unless($record->status === 'rejected' && ! $record->platform_hold, 409, 'Only a rejected venture can be resubmitted.');

                if ($storedPath === null && empty($record->proposal_document_path)) {
                    throw ValidationException::withMessages([
                        'proposal_document' => 'Upload an innovation or venture proposal document before resubmitting.',
                    ]);
                }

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

                $update = [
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
                ];
                if ($storedPath !== null) {
                    if ($record->proposal_document_path) {
                        $replacedPath = $record->proposal_document_path;
                    }
                    $update['proposal_document_path'] = $storedPath;
                    $update['proposal_document_name'] = $proposalName;
                }

                $changed = DB::table('ventures')
                    ->where('id', $id)
                    ->where('owner_id', $actor->id)
                    ->where('status', 'rejected')
                    ->where('platform_hold', false)
                    ->update($update);
                abort_unless($changed === 1, 409, 'Only a rejected venture can be resubmitted.');

                return $record;
            }, 3);
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'cohort_id' => 'You have already submitted a venture for this cohort. Only one venture per cohort is allowed.',
                ]);
            }
            throw $exception;
        }

        if ($replacedPath) {
            Storage::disk('local')->delete($replacedPath);
        }

        InstitutionReview::notify(
            (int) $record->institution_id,
            "{$actor->name} resubmitted venture {$data['name']} for approval.",
            'ventures',
        );

        return response()->json(['data' => ['status' => 'pending']]);
    }

    public function proposalDocument(Request $request, int $id): StreamedResponse
    {
        $actor = $request->user();
        $row = DB::table('ventures')
            ->where('id', $id)
            ->first(['owner_id', 'institution_id', 'proposal_document_path', 'proposal_document_name']) ?? abort(404);

        $canView = $actor->role === 'admin'
            || (int) $row->owner_id === $actor->id
            || DB::table('institution_access')
                ->where('institution_id', $row->institution_id)
                ->where('user_id', $actor->id)
                ->whereIn('access', ['view', 'manage'])
                ->exists();
        abort_unless($canView, 403);
        abort_unless($row->proposal_document_path && Storage::disk('local')->exists($row->proposal_document_path), 404);

        return Storage::disk('local')->response($row->proposal_document_path, $row->proposal_document_name ?: 'venture-proposal', [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function reviewInstitution(Request $request, string $slug, int $id, MoodleClient $moodle): JsonResponse
    {
        return $this->review($request, $id, $moodle, $slug);
    }

    public function review(Request $request, int $id, MoodleClient $moodle, ?string $slug = null): JsonResponse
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

        [$record, $promotedOwner, $demotedOwner, $autoPathId, $existingPathId, $ownerName, $detachedMoodle] = DB::transaction(function () use ($request, $actor, $id, $institution, $data): array {
            $venture = DB::table('ventures')->where('id', $id);
            if ($institution) {
                $venture->where('institution_id', $institution->id);
            }
            $record = (clone $venture)->lockForUpdate()->first([
                'owner_id', 'name', 'status', 'cohort_id', 'platform_hold',
            ]) ?? abort(404);
            $previousStatus = (string) $record->status;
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

            $owner = User::query()->lockForUpdate()->find($record->owner_id);
            $ownerName = $owner?->name ?? 'A founder';
            $promotedOwner = null;
            $demotedOwner = null;
            $autoPathId = null;
            $existingPathId = null;
            $detachedMoodle = null;

            if ($data['decision'] === 'approved') {
                if ($owner && $owner->role === 'guest' && $owner->isActive() && $owner->hasVerifiedEmail()) {
                    $owner->forceFill([
                        'role' => 'entrepreneur',
                        'requested_institution_id' => null,
                    ])->save();
                    $promotedOwner = $owner;
                }

                // Auto-launch cohort ventures straight into incubation so accepted founders
                // never stall behind a redundant manual "Launch venture" click.
                $existingPath = DB::table('incubation_paths')->where('venture_id', $id)->first(['id']);
                if ($existingPath) {
                    $existingPathId = (int) $existingPath->id;
                } elseif (! empty($record->cohort_id)) {
                    $cohortStatus = DB::table('institution_cohorts')->where('id', $record->cohort_id)->value('status');
                    if ($cohortStatus !== 'archived') {
                        $autoPathId = DB::table('incubation_paths')->insertGetId([
                            'venture_id' => $id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            } elseif ($previousStatus === 'approved' && $data['decision'] !== 'approved') {
                // Reversal safeguard: clean up any un-graduated pathway and demote back to guest
                // if the founder has no remaining approved ventures or graduated pathways.
                $path = DB::table('incubation_paths')
                    ->where('venture_id', $id)
                    ->lockForUpdate()
                    ->first(['id', 'mentor_id', 'graduated_at', 'moodle_course_id', 'moodle_group_id']);
                if ($path && $path->graduated_at === null) {
                    $hasPayments = DB::table('programme_payments')->where('path_id', $path->id)->exists();
                    $hasCredentials = DB::table('venture_credentials')->where('path_id', $path->id)->exists();
                    $hasOtherCoursePath = ! empty($path->moodle_course_id)
                        ? DB::table('incubation_paths as p')
                            ->join('ventures as v', 'v.id', '=', 'p.venture_id')
                            ->where('v.owner_id', $record->owner_id)
                            ->where('p.id', '!=', $path->id)
                            ->where('p.moodle_course_id', $path->moodle_course_id)
                            ->exists()
                        : false;

                    if (! empty($path->moodle_course_id) || ! empty($path->moodle_group_id)) {
                        $detachedMoodle = [
                            'owner_moodle_id' => $owner?->moodle_user_id ? (int) $owner->moodle_user_id : null,
                            'moodle_course_id' => $path->moodle_course_id ? (int) $path->moodle_course_id : null,
                            'moodle_group_id' => $path->moodle_group_id ? (int) $path->moodle_group_id : null,
                            'unenrol_from_course' => ! $hasOtherCoursePath,
                        ];
                    }

                    if (! $hasPayments && ! $hasCredentials) {
                        DB::table('venture_products')
                            ->where('included_path_id', $path->id)
                            ->update(['included_path_id' => null, 'updated_at' => now()]);
                        DB::table('incubation_paths')->where('id', $path->id)->delete();
                    } elseif ($path->mentor_id !== null) {
                        DB::table('incubation_paths')
                            ->where('id', $path->id)
                            ->update(['mentor_id' => null, 'updated_at' => now()]);
                    }
                }

                if ($owner && $owner->role === 'entrepreneur') {
                    $hasOtherApprovedVenture = DB::table('ventures')
                        ->where('owner_id', $owner->id)
                        ->where('status', 'approved')
                        ->exists();
                    $hasGraduatedPath = DB::table('incubation_paths as p')
                        ->join('ventures as v', 'v.id', '=', 'p.venture_id')
                        ->where('v.owner_id', $owner->id)
                        ->whereNotNull('p.graduated_at')
                        ->exists();

                    if (! $hasOtherApprovedVenture && ! $hasGraduatedPath) {
                        $owner->forceFill(['role' => 'guest'])->save();
                        $demotedOwner = $owner;
                    }
                }
            }

            return [$record, $promotedOwner, $demotedOwner, $autoPathId, $existingPathId, $ownerName, $detachedMoodle];
        }, 3);

        if ($promotedOwner instanceof User) {
            $moodle->syncUserProfile($promotedOwner);
        } elseif ($demotedOwner instanceof User) {
            $moodle->syncUserProfile($demotedOwner);
        }

        if ($detachedMoodle && ! empty($detachedMoodle['owner_moodle_id']) && $moodle->isConfigured()) {
            if (! empty($detachedMoodle['moodle_group_id'])) {
                try {
                    $moodle->removeGroupMembers($detachedMoodle['moodle_group_id'], [$detachedMoodle['owner_moodle_id']]);
                } catch (Throwable) {
                    // Best-effort Moodle group cleanup.
                }
            }
            if (! empty($detachedMoodle['moodle_course_id']) && ! empty($detachedMoodle['unenrol_from_course'])) {
                try {
                    $moodle->unenrolUser($detachedMoodle['owner_moodle_id'], $detachedMoodle['moodle_course_id']);
                } catch (Throwable) {
                    // Best-effort Moodle unenrolment.
                }
            }
        }

        if ($autoPathId !== null) {
            WorkspaceNotifier::notifyAdmins(
                "{$ownerName}'s cohort venture {$record->name} was accepted into incubation and is ready for mentor assignment.",
                '/dashboard/workspace?tab=approvals&view=incubation',
            );
        }

        if ($data['decision'] !== 'pending') {
            $noteSuffix = ! empty($data['note']) ? ' Note: '.$data['note'] : '';
            $pathId = $autoPathId ?? $existingPathId;
            if ($promotedOwner instanceof User) {
                $launchSentence = $pathId
                    ? ' Your incubation pathway is now active and our team has been notified to assign your mentor.'
                    : '';
                WorkspaceNotifier::notifyUser(
                    (int) $record->owner_id,
                    "Congratulations! Your incubation application for {$record->name} was accepted. Your YERH Entrepreneur portal is now unlocked.{$launchSentence}{$noteSuffix}",
                    $pathId ? "/dashboard/workspace?tab=incubation&path={$pathId}" : '/dashboard',
                    "Welcome to incubation — {$record->name} accepted!",
                    'Open Entrepreneur Portal',
                );
            } elseif ($demotedOwner instanceof User) {
                WorkspaceNotifier::notifyUser(
                    (int) $record->owner_id,
                    "Your venture {$record->name} decision was updated to {$data['decision']}. Because you have no other approved ventures, your account has returned to affiliated member status until a venture is approved.{$noteSuffix}",
                    '/account',
                    "Venture status updated — {$record->name}",
                    'Review in My Account',
                );
            } elseif ($data['decision'] === 'approved' && $autoPathId !== null) {
                WorkspaceNotifier::notifyUser(
                    (int) $record->owner_id,
                    "Your venture {$record->name} was approved and automatically launched into incubation—our team has been notified to assign a mentor.{$noteSuffix}",
                    "/dashboard/workspace?tab=incubation&path={$autoPathId}",
                    "Venture approved — {$record->name}",
                    'Open Incubation Pathway',
                );
            } else {
                WorkspaceNotifier::notifyUser(
                    (int) $record->owner_id,
                    "Your venture {$record->name} was {$data['decision']}.{$noteSuffix}",
                    $data['decision'] === 'approved' ? '/dashboard/workspace?tab=ventures' : '/account',
                );
            }
        }

        return response()->json([
            'data' => [
                'status' => $data['decision'],
                'promoted_to_entrepreneur' => $promotedOwner !== null,
                'demoted_to_guest' => $demotedOwner !== null,
                'incubation_path_id' => $autoPathId ?? $existingPathId,
            ],
        ]);
    }

    private function validateVenture(Request $request, bool $requireCohort = true, bool $requireProposal = false): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'sector' => ['required', 'string', 'max:100', 'exists:marketplace_sectors,name'],
            'location' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'proposal_document' => [$requireProposal ? 'required' : 'nullable', 'file', 'mimes:pdf,doc,docx,jpeg,jpg,png,webp', 'max:5120'],
            'cohort_id' => $requireCohort
                ? ['required', 'integer', 'min:1']
                : ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
    }
}
