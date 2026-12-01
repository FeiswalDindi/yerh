<?php

namespace App\Http\Controllers;

use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InvestorController extends Controller
{
    public function dealFlow(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless(in_array($actor->role, ['investor', 'admin'], true), 403);

        $ventures = DB::table('ventures as venture')
            ->join('institutions as institution', 'institution.id', '=', 'venture.institution_id')
            ->leftJoin('institution_cohorts as cohort', 'cohort.id', '=', 'venture.cohort_id')
            ->leftJoin('incubation_paths as path', 'path.venture_id', '=', 'venture.id')
            ->where('venture.status', 'approved')
            ->where('venture.platform_hold', false)
            ->where('institution.status', 'active')
            ->orderByRaw('CASE WHEN path.graduated_at IS NOT NULL THEN 0 WHEN path.id IS NOT NULL THEN 1 ELSE 2 END')
            ->orderByDesc('venture.id')
            ->get([
                'venture.id',
                'venture.name',
                'venture.sector',
                'venture.location',
                'venture.description',
                'institution.name as institution',
                'institution.kind as institution_kind',
                'cohort.name as cohort_name',
                'cohort.term_code as cohort_term',
                'path.id as path_id',
                'path.graduated_at',
                'path.moodle_progress',
            ]);

        $ventureIds = $ventures->pluck('id');
        $products = $ventureIds->isEmpty()
            ? collect()
            : DB::table('venture_products')
                ->whereIn('venture_id', $ventureIds)
                ->where('moderation', 'approved')
                ->where('evidence_status', 'approved')
                ->get(['id', 'venture_id', 'slug', 'name', 'price'])
                ->groupBy('venture_id');

        $myInterests = $actor->role === 'investor'
            ? DB::table('investor_interests')
                ->where('investor_id', $actor->id)
                ->orderByDesc('id')
                ->get(['id', 'venture_id', 'interest_type', 'ticket_range', 'message', 'status', 'admin_notes', 'created_at'])
                ->keyBy('venture_id')
            : collect();

        $payload = $ventures->map(function (object $v) use ($products, $myInterests): array {
            $listedProducts = ($products->get($v->id) ?? collect())->map(fn ($p) => [
                'id' => (int) $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'price' => (float) $p->price,
            ])->values()->all();

            $interest = $myInterests->get($v->id);

            return [
                'id' => (int) $v->id,
                'name' => $v->name,
                'sector' => $v->sector,
                'location' => $v->location,
                'description' => $v->description,
                'institution' => $v->institution,
                'institution_kind' => $v->institution_kind,
                'cohort_name' => $v->cohort_name,
                'cohort_term' => $v->cohort_term,
                'stage_status' => $v->graduated_at ? 'graduated' : ($v->path_id ? 'incubating' : 'approved'),
                'moodle_progress' => $v->graduated_at ? 100 : ($v->moodle_progress !== null ? (int) $v->moodle_progress : null),
                'graduated_at' => $v->graduated_at,
                'products' => $listedProducts,
                'my_interest' => $interest ? [
                    'id' => (int) $interest->id,
                    'interest_type' => $interest->interest_type,
                    'ticket_range' => $interest->ticket_range,
                    'status' => $interest->status,
                    'admin_notes' => $interest->admin_notes,
                    'created_at' => $interest->created_at,
                ] : null,
            ];
        })->values();

        return response()->json(['data' => $payload])->header('Cache-Control', 'private, no-store');
    }

    public function expressInterest(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'investor', 403);

        $data = $request->validate([
            'venture_id' => ['required', 'integer', 'min:1'],
            'interest_type' => ['required', Rule::in(['funding', 'grant', 'partnership', 'mentorship'])],
            'ticket_range' => ['nullable', 'string', 'max:80'],
            'message' => ['required', 'string', 'min:15', 'max:2000'],
        ]);

        $venture = DB::table('ventures as venture')
            ->join('institutions as institution', 'institution.id', '=', 'venture.institution_id')
            ->where('venture.id', $data['venture_id'])
            ->where('venture.status', 'approved')
            ->where('venture.platform_hold', false)
            ->where('institution.status', 'active')
            ->first(['venture.id', 'venture.name', 'institution.name as institution']);
        abort_unless($venture, 404, 'Select an approved venture.');

        $exists = DB::table('investor_interests')
            ->where('investor_id', $actor->id)
            ->where('venture_id', $venture->id)
            ->whereIn('status', ['submitted', 'reviewed', 'connected'])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'venture_id' => 'You have already submitted an active funding interest for this venture.',
            ]);
        }

        $id = DB::table('investor_interests')->insertGetId([
            'investor_id' => $actor->id,
            'venture_id' => $venture->id,
            'interest_type' => $data['interest_type'],
            'ticket_range' => isset($data['ticket_range']) && trim((string) $data['ticket_range']) !== ''
                ? trim((string) $data['ticket_range'])
                : null,
            'message' => trim($data['message']),
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        WorkspaceNotifier::notifyAdmins(
            "Investor {$actor->name} expressed {$data['interest_type']} interest in {$venture->name} ({$venture->institution}).",
            '/dashboard/workspace?tab=ventures',
        );

        return response()->json(['data' => ['id' => $id, 'status' => 'submitted']], 201);
    }

    public function adminInterests(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $rows = DB::table('investor_interests as interest')
            ->join('users as investor', 'investor.id', '=', 'interest.investor_id')
            ->join('ventures as venture', 'venture.id', '=', 'interest.venture_id')
            ->join('institutions as institution', 'institution.id', '=', 'venture.institution_id')
            ->orderByDesc('interest.id')
            ->get([
                'interest.id',
                'interest.interest_type',
                'interest.ticket_range',
                'interest.message',
                'interest.status',
                'interest.admin_notes',
                'interest.created_at',
                'investor.name as investor_name',
                'investor.email as investor_email',
                'venture.id as venture_id',
                'venture.name as venture_name',
                'venture.sector',
                'institution.name as institution_name',
            ]);

        return response()->json(['data' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function reviewInterest(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['reviewed', 'connected', 'declined'])],
            'admin_notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $record = DB::table('investor_interests as interest')
            ->join('ventures as venture', 'venture.id', '=', 'interest.venture_id')
            ->where('interest.id', $id)
            ->first(['interest.id', 'interest.investor_id', 'venture.name as venture_name']) ?? abort(404);

        DB::table('investor_interests')->where('id', $id)->update([
            'status' => $data['status'],
            'admin_notes' => isset($data['admin_notes']) && trim((string) $data['admin_notes']) !== ''
                ? trim((string) $data['admin_notes'])
                : null,
            'updated_at' => now(),
        ]);

        $noteSuffix = ! empty($data['admin_notes']) ? ' Note: '.trim((string) $data['admin_notes']) : '';
        WorkspaceNotifier::notifyUser(
            (int) $record->investor_id,
            "Update on your funding interest for {$record->venture_name}: status is now {$data['status']}.{$noteSuffix}",
            '/dashboard/workspace?tab=deal-flow',
        );

        return response()->json(['data' => ['id' => $id, 'status' => $data['status']]]);
    }
}
