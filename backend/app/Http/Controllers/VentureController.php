<?php

namespace App\Http\Controllers;

use App\Domain\Incubation\InstitutionReview;
use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class VentureController extends Controller
{
    public function index(Request $request, ?string $slug = null): JsonResponse
    {
        $actor = $request->user();
        $institution = $slug === null ? null : InstitutionReview::scope($actor, $slug);
        abort_unless($institution || in_array($actor->role, ['entrepreneur', 'admin'], true), 403);
        $query = DB::table('ventures')->join('institutions', 'ventures.institution_id', '=', 'institutions.id')
            ->join('users', 'ventures.owner_id', '=', 'users.id')
            ->select('ventures.id', 'ventures.name', 'ventures.sector', 'ventures.location', 'ventures.description',
                'ventures.status', 'ventures.decision_note', 'ventures.review_version', 'ventures.platform_hold',
                'institutions.name as institution', 'users.name as owner')
            ->orderByDesc('ventures.id');
        if ($institution) {
            $query->where('ventures.institution_id', $institution->id);
        } elseif ($actor->role === 'entrepreneur') {
            $query->where('ventures.owner_id', $actor->id);
        } elseif ($request->boolean('exceptions')) {
            $query->where('institutions.status', 'active')
                ->whereNotExists(InstitutionReview::reviewers('ventures.institution_id'));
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
        $institution = DB::table('institution_memberships as membership')
            ->join('institutions as institution', 'membership.institution_id', '=', 'institution.id')
            ->where('membership.user_id', $actor->id)->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])->value('institution.id');
        abort_unless($institution, 403, 'An active institution affiliation is required.');

        $data = $this->validateVenture($request);
        $id = DB::table('ventures')->insertGetId([
            ...$data, 'owner_id' => $actor->id, 'institution_id' => $institution,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        InstitutionReview::notify((int) $institution,
            "{$actor->name} submitted a new venture for approval: {$data['name']}.",
            'ventures',
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function resubmit(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->role === 'entrepreneur', 403);
        $data = $this->validateVenture($request);
        $venture = DB::table('ventures')->where('id', $id)->where('owner_id', $request->user()->id);
        $record = (clone $venture)->first(['institution_id']) ?? abort(404);
        $changed = $venture->where('status', 'rejected')->where('platform_hold', false)->update([
            ...$data, 'status' => 'pending', 'decision_note' => null,
            'reviewer_id' => null, 'reviewed_at' => null, 'updated_at' => now(),
            'review_version' => DB::raw('review_version + 1'),
        ]);
        abort_unless($changed === 1, 409, 'Only a rejected venture can be resubmitted.');

        InstitutionReview::notify((int) $record->institution_id,
            "{$request->user()->name} resubmitted venture {$data['name']} for approval.",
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

    private function validateVenture(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'sector' => ['required', 'string', 'max:100', 'exists:marketplace_sectors,name'],
            'location' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
    }
}
