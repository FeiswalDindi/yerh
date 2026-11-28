<?php

namespace App\Http\Controllers;

use App\Domain\Engagement\Publishing;
use App\Support\WorkspaceNotifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class OpportunityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $admin = (bool) ($request->route()->defaults['admin'] ?? false);
        if ($admin) {
            abort_unless(in_array($request->user()->role, ['admin', 'content_manager'], true), 403);
        }

        $items = DB::table('engagement_opportunities')
            ->when(! $admin, fn (Builder $query) => $query->where('status', 'published'))
            ->orderByDesc('featured')
            ->latest('updated_at')
            ->get();

        $metricsByOpp = [];
        $submissionsByOpp = [];
        if ($admin && $items->isNotEmpty()) {
            $ids = $items->pluck('id')->all();
            $eventCounts = DB::table('opportunity_engagement_events')
                ->whereIn('opportunity_id', $ids)
                ->select('opportunity_id', 'event_type', DB::raw('count(*) as total'))
                ->groupBy('opportunity_id', 'event_type')
                ->get();
            foreach ($eventCounts as $row) {
                $metricsByOpp[(int) $row->opportunity_id][$row->event_type] = (int) $row->total;
            }
            $submissionsByOpp = DB::table('opportunity_submissions')
                ->whereIn('opportunity_id', $ids)
                ->where('status', '!=', 'withdrawn')
                ->select('opportunity_id', DB::raw('count(*) as total'))
                ->groupBy('opportunity_id')
                ->pluck('total', 'opportunity_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $serialized = $items->map(function (object $record) use ($admin, $metricsByOpp, $submissionsByOpp) {
            $base = $this->serialize($record);
            if ($admin) {
                $id = (int) $record->id;
                $base['card_clicks'] = $metricsByOpp[$id]['card_click'] ?? 0;
                $base['apply_clicks'] = $metricsByOpp[$id]['apply_click'] ?? 0;
                $base['submissions_count'] = $submissionsByOpp[$id] ?? 0;
            }

            return $base;
        });

        return response()->json(['data' => $serialized]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $record = DB::table('engagement_opportunities')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first() ?? abort(404);

        $payload = $this->serialize($record);

        if ($request->user() && $request->user()->role === 'entrepreneur') {
            $existing = DB::table('opportunity_submissions as sub')
                ->join('ventures as v', 'v.id', '=', 'sub.venture_id')
                ->where('sub.opportunity_id', $record->id)
                ->where('sub.applicant_id', $request->user()->id)
                ->where('sub.status', '!=', 'withdrawn')
                ->latest('sub.id')
                ->first(['sub.id', 'sub.status', 'sub.venture_id', 'v.name as venture', 'sub.created_at']);
            $payload['existing_application'] = $existing ? (array) $existing : null;
        }

        return response()->json(['data' => $payload]);
    }

    public function track(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'event_type' => ['required', 'in:card_click,apply_click'],
        ]);

        $opportunity = DB::table('engagement_opportunities')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first(['id', 'sector', 'category']) ?? abort(404);

        $sector = trim((string) ($opportunity->sector ?? ''));
        if ($sector === '') {
            $sector = trim((string) ($opportunity->category ?? '')) ?: 'General';
        }

        $user = $request->user();
        $applicantSector = null;
        if ($user) {
            $applicantSector = DB::table('ventures')
                ->where('owner_id', $user->id)
                ->where('status', 'approved')
                ->latest('id')
                ->value('sector');
        }

        $rawFingerprint = ($request->hasSession() ? $request->session()->getId() : '') ?: (string) $request->ip();
        $sessionHash = hash_hmac('sha256', $rawFingerprint, (string) config('app.key', 'yerh'));

        DB::table('opportunity_engagement_events')->insert([
            'opportunity_id' => $opportunity->id,
            'event_type' => $data['event_type'],
            'sector' => mb_substr($sector, 0, 100),
            'applicant_sector' => is_string($applicantSector) && trim($applicantSector) !== ''
                ? mb_substr(trim($applicantSector), 0, 100)
                : null,
            'user_id' => $user?->id,
            'session_hash' => $sessionHash,
            'created_at' => now(),
        ]);

        return response()->json(['data' => ['recorded' => true]], 201);
    }

    public function analytics(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $payload = $this->buildAnalyticsReport($request);

        return response()->json(['data' => $payload])->header('Cache-Control', 'private, no-store');
    }

    public function exportAnalytics(Request $request): StreamedResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $scope = $request->query('scope', 'opportunities');
        if (! in_array($scope, ['opportunities', 'sectors'], true)) {
            $scope = 'opportunities';
        }

        $report = $this->buildAnalyticsReport($request);
        $filename = $scope === 'sectors'
            ? 'yerh-opportunity-sector-analytics.csv'
            : 'yerh-opportunities-engagement.csv';

        return response()->streamDownload(function () use ($scope, $report): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");

            if ($scope === 'sectors') {
                fputcsv($out, [
                    'Sector',
                    'Opportunities',
                    'Total Card Clicks',
                    'Actual Apply Clicks',
                    'Submitted Applications',
                    'Click-to-Apply Rate (%)',
                    'Traction Share (%)',
                ]);
                foreach ($report['by_sector'] as $row) {
                    fputcsv($out, [
                        $this->csvSafe($row['sector']),
                        $row['opportunities_count'],
                        $row['card_clicks'],
                        $row['apply_clicks'],
                        $row['submissions'],
                        $row['apply_rate'],
                        $row['traction_share_pct'],
                    ]);
                }
            } else {
                fputcsv($out, [
                    'Opportunity',
                    'Organiser',
                    'Sector',
                    'Category',
                    'Status',
                    'Featured',
                    'Deadline',
                    'Total Card Clicks',
                    'Actual Apply Clicks',
                    'Submitted Applications',
                    'Click-to-Apply Rate (%)',
                ]);
                foreach ($report['by_opportunity'] as $row) {
                    fputcsv($out, [
                        $this->csvSafe($row['title']),
                        $this->csvSafe($row['organiser']),
                        $this->csvSafe($row['sector']),
                        $this->csvSafe($row['category']),
                        $this->csvSafe($row['status']),
                        $row['featured'] ? 'Yes' : 'No',
                        $this->csvSafe($row['deadline'] ?? 'Rolling'),
                        $row['card_clicks'],
                        $row['apply_clicks'],
                        $row['submissions'],
                        $row['apply_rate'],
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function save(Request $request, ?int $id = null): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'content_manager'], true), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:80'],
            'sector' => ['nullable', 'string', 'max:100'],
            'organiser' => ['required', 'string', 'max:140'],
            'mode' => ['nullable', 'in:online,in_person,hybrid'],
            'location' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:5000'],
            'benefits' => ['nullable', 'string', 'max:3000'],
            'eligibility' => ['nullable', 'string', 'max:3000'],
            'opens_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'deadline' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:opens_at'],
            'external_url' => ['nullable', 'url:http,https', 'max:500'],
            'image' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || trim($value) === '') {
                    return;
                }
                $trimmed = trim($value);
                $isRelative = str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//');
                $isHttp = (bool) preg_match('#^https?://#i', $trimmed);
                if (! $isRelative && ! $isHttp) {
                    $fail('Use a relative site path (starting with /) or a valid https:// image URL.');
                }
            }],
            'featured' => ['sometimes', 'boolean'],
            'status' => ['required', 'in:draft,published,closed'],
        ]);
        foreach (['opens_at', 'deadline'] as $date) {
            $data[$date] = Publishing::time($data[$date] ?? null);
        }
        $data['sector'] = isset($data['sector']) && trim($data['sector']) !== ''
            ? trim($data['sector'])
            : 'General';
        $data['mode'] = isset($data['mode']) && trim((string) $data['mode']) !== '' ? trim((string) $data['mode']) : null;
        $data['location'] = isset($data['location']) && trim((string) $data['location']) !== '' ? trim((string) $data['location']) : null;
        $data['benefits'] = isset($data['benefits']) && trim((string) $data['benefits']) !== '' ? trim((string) $data['benefits']) : null;
        $data['eligibility'] = isset($data['eligibility']) && trim((string) $data['eligibility']) !== '' ? trim((string) $data['eligibility']) : null;
        $data['image'] = isset($data['image']) && trim((string) $data['image']) !== '' ? trim((string) $data['image']) : null;
        $data['featured'] = (bool) ($data['featured'] ?? false);
        $data['external_url'] ??= null;
        $data['updated_at'] = now();
        if ($id === null) {
            $id = DB::table('engagement_opportunities')->insertGetId($data + [
                'slug' => Publishing::slug($data['title'], 'opportunity'), 'created_at' => now(),
            ]);
        } else {
            DB::transaction(function () use ($id, $data) {
                $query = DB::table('engagement_opportunities')->where('id', $id);
                $existing = (clone $query)->lockForUpdate()->first() ?? abort(404);
                if (! $existing->external_url && ($data['external_url'] ?? null) && DB::table('opportunity_submissions')->where('opportunity_id', $id)->exists()) {
                    throw ValidationException::withMessages(['external_url' => 'An opportunity with applications cannot switch to external applications.']);
                }
                $query->update($data);
            });
        }

        return response()->json(['data' => ['id' => $id]]);
    }

    public function submissions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'entrepreneur'], true), 403);
        $applications = DB::table('opportunity_submissions as submission')
            ->join('engagement_opportunities as opportunity', 'opportunity.id', '=', 'submission.opportunity_id')
            ->join('ventures as venture', 'venture.id', '=', 'submission.venture_id')
            ->join('users as applicant', 'applicant.id', '=', 'submission.applicant_id')
            ->when($user->role !== 'admin', fn (Builder $query) => $query->where('applicant.id', $user->id))
            ->latest('submission.created_at')->get([
                'submission.*', 'opportunity.title as opportunity', 'opportunity.slug', 'venture.name as venture', 'applicant.name as applicant',
            ])->map(function ($row) {
                $row->has_attachment = ! empty($row->attachment_path);
                unset($row->attachment_path);

                return $row;
            });

        return response()->json(['data' => $applications])->header('Cache-Control', 'no-store');
    }

    public function apply(Request $request, string $slug): JsonResponse
    {
        abort_unless($request->user()->role === 'entrepreneur', 403);
        $data = $request->validate([
            'venture_id' => ['required', 'integer'],
            'motivation' => ['required', 'string', 'min:10', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,ppt,pptx,doc,docx,xls,xlsx,jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $attachmentFile = $request->file('attachment');
        $storedPath = $attachmentFile?->store('opportunity-attachments', 'local');
        abort_if($storedPath === false, 500, 'Could not store the supporting attachment.');
        $storedName = $attachmentFile ? mb_substr($attachmentFile->getClientOriginalName(), 0, 180) : null;
        $replacedPath = null;

        try {
            [$id, $opportunityTitle, $ventureName] = DB::transaction(function () use ($request, $slug, $data, $storedPath, $storedName, &$replacedPath) {
                $opportunity = DB::table('engagement_opportunities')->where('slug', $slug)->where('status', 'published')->lockForUpdate()->first() ?? abort(404);
                abort_if(! $this->open($opportunity) || $opportunity->external_url, 409, 'Applications are closed for this opportunity.');
                $venture = DB::table('ventures')->where('owner_id', $request->user()->id)->where('status', 'approved')
                    ->find($data['venture_id']) ?? abort(404);
                $existing = DB::table('opportunity_submissions')->where('venture_id', $venture->id)
                    ->where('opportunity_id', $opportunity->id);
                $row = (clone $existing)->lockForUpdate()->first();
                abort_if($row && $row->status !== 'withdrawn', 409, 'This venture already has an application.');
                $fields = ['motivation' => $data['motivation'], 'status' => 'submitted', 'review_notes' => null, 'updated_at' => now()];
                if ($storedPath !== null) {
                    $fields['attachment_path'] = $storedPath;
                    $fields['attachment_name'] = $storedName;
                }
                if ($row) {
                    if ($storedPath !== null && $row->attachment_path) {
                        $replacedPath = $row->attachment_path;
                    }
                    $existing->update($fields);

                    return [$row->id, $opportunity->title, $venture->name];
                }

                $id = DB::table('opportunity_submissions')->insertGetId($fields + [
                    'applicant_id' => $request->user()->id, 'venture_id' => $venture->id, 'opportunity_id' => $opportunity->id, 'created_at' => now(),
                ]);

                return [$id, $opportunity->title, $venture->name];
            });
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        if ($replacedPath) {
            Storage::disk('local')->delete($replacedPath);
        }

        WorkspaceNotifier::notifyAdmins(
            "{$ventureName} applied for opportunity: {$opportunityTitle}.",
            '/dashboard/opportunities?view=applications',
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function attachment(Request $request, int $id): StreamedResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'entrepreneur'], true), 403);
        $submission = DB::table('opportunity_submissions')->where('id', $id)
            ->first(['applicant_id', 'attachment_path', 'attachment_name']) ?? abort(404);
        abort_unless($user->role === 'admin' || (int) $submission->applicant_id === $user->id, 403);
        abort_unless($submission->attachment_path && Storage::disk('local')->exists($submission->attachment_path), 404);

        return Storage::disk('local')->response($submission->attachment_path, $submission->attachment_name ?: 'opportunity-attachment', [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'entrepreneur'], true), 403);
        $query = DB::table('opportunity_submissions')->where('id', $id)->whereIn('status', ['submitted', 'shortlisted']);
        if ($user->role === 'admin') {
            $data = $request->validate([
                'decision' => ['required', 'in:shortlisted,accepted,rejected'],
                'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1500'],
            ]);
        } else {
            $query->where('applicant_id', $user->id);
            $data = $request->validate(['decision' => ['required', 'in:withdrawn']]);
        }
        $row = (clone $query)->first(['id', 'applicant_id', 'opportunity_id']);
        $changed = $query->update(['status' => $data['decision'], 'review_notes' => $data['note'] ?? null, 'updated_at' => now()]);
        abort_unless($changed && $row, 409, 'This application can no longer be updated.');

        if ($user->role === 'admin') {
            $title = DB::table('engagement_opportunities')->where('id', $row->opportunity_id)->value('title') ?? 'opportunity';
            $noteSuffix = ! empty($data['note']) ? ' Note: '.$data['note'] : '';
            WorkspaceNotifier::notifyUser(
                (int) $row->applicant_id,
                "Your application for {$title} is now {$data['decision']}.{$noteSuffix}",
                '/dashboard/opportunities?view=applications',
            );
        }

        return response()->json(['data' => ['saved' => true]]);
    }

    /**
     * @return array{
     *   summary: array<string, mixed>,
     *   by_opportunity: array<int, array<string, mixed>>,
     *   by_sector: array<int, array<string, mixed>>,
     *   available_sectors: array<int, string>,
     *   available_categories: array<int, string>
     * }
     */
    private function buildAnalyticsReport(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'sector' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);

        $fromTs = ! empty($filters['from']) ? $filters['from'].' 00:00:00' : null;
        $toTs = ! empty($filters['to']) ? $filters['to'].' 23:59:59' : null;
        $sectorFilter = isset($filters['sector']) && trim($filters['sector']) !== '' ? trim($filters['sector']) : null;
        $categoryFilter = isset($filters['category']) && trim($filters['category']) !== '' ? trim($filters['category']) : null;

        $allOpportunities = DB::table('engagement_opportunities')
            ->orderByDesc('featured')
            ->latest('updated_at')
            ->get();

        $availableSectors = $allOpportunities->pluck('sector')
            ->map(fn ($s) => trim((string) $s) ?: 'General')
            ->unique()
            ->sort()
            ->values()
            ->all();
        $availableCategories = $allOpportunities->pluck('category')
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $opportunities = $allOpportunities->filter(function ($opp) use ($sectorFilter, $categoryFilter) {
            $oppSector = trim((string) ($opp->sector ?? '')) ?: 'General';
            if ($sectorFilter !== null && strcasecmp($oppSector, $sectorFilter) !== 0) {
                return false;
            }
            if ($categoryFilter !== null && strcasecmp((string) $opp->category, $categoryFilter) !== 0) {
                return false;
            }

            return true;
        })->values();

        $oppIds = $opportunities->pluck('id')->all();

        $eventsByOpp = [];
        $subsByOpp = [];

        if ($oppIds !== []) {
            $eventRows = DB::table('opportunity_engagement_events')
                ->whereIn('opportunity_id', $oppIds)
                ->when($fromTs, fn (Builder $q) => $q->where('created_at', '>=', $fromTs))
                ->when($toTs, fn (Builder $q) => $q->where('created_at', '<=', $toTs))
                ->select('opportunity_id', 'event_type', DB::raw('count(*) as total'))
                ->groupBy('opportunity_id', 'event_type')
                ->get();
            foreach ($eventRows as $row) {
                $eventsByOpp[(int) $row->opportunity_id][$row->event_type] = (int) $row->total;
            }

            $subsByOpp = DB::table('opportunity_submissions')
                ->whereIn('opportunity_id', $oppIds)
                ->where('status', '!=', 'withdrawn')
                ->when($fromTs, fn (Builder $q) => $q->where('created_at', '>=', $fromTs))
                ->when($toTs, fn (Builder $q) => $q->where('created_at', '<=', $toTs))
                ->select('opportunity_id', DB::raw('count(*) as total'))
                ->groupBy('opportunity_id')
                ->pluck('total', 'opportunity_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $totalCardClicks = 0;
        $totalApplyClicks = 0;
        $totalSubmissions = 0;
        $byOpportunity = [];
        $sectorBuckets = [];

        foreach ($opportunities as $opp) {
            $id = (int) $opp->id;
            $sector = trim((string) ($opp->sector ?? '')) ?: 'General';
            $cardClicks = $eventsByOpp[$id]['card_click'] ?? 0;
            $applyClicks = $eventsByOpp[$id]['apply_click'] ?? 0;
            $submissions = $subsByOpp[$id] ?? 0;
            $applyRate = $cardClicks > 0 ? round(($applyClicks / $cardClicks) * 100, 1) : 0.0;

            $totalCardClicks += $cardClicks;
            $totalApplyClicks += $applyClicks;
            $totalSubmissions += $submissions;

            $byOpportunity[] = [
                'id' => $id,
                'slug' => $opp->slug,
                'title' => $opp->title,
                'organiser' => $opp->organiser,
                'category' => $opp->category,
                'sector' => $sector,
                'status' => $opp->status,
                'featured' => (bool) ($opp->featured ?? false),
                'deadline' => Publishing::time($opp->deadline, true),
                'card_clicks' => $cardClicks,
                'apply_clicks' => $applyClicks,
                'submissions' => $submissions,
                'apply_rate' => $applyRate,
            ];

            if (! isset($sectorBuckets[$sector])) {
                $sectorBuckets[$sector] = [
                    'sector' => $sector,
                    'opportunities_count' => 0,
                    'card_clicks' => 0,
                    'apply_clicks' => 0,
                    'submissions' => 0,
                ];
            }
            $sectorBuckets[$sector]['opportunities_count']++;
            $sectorBuckets[$sector]['card_clicks'] += $cardClicks;
            $sectorBuckets[$sector]['apply_clicks'] += $applyClicks;
            $sectorBuckets[$sector]['submissions'] += $submissions;
        }

        usort($byOpportunity, static fn (array $a, array $b) => ($b['apply_clicks'] <=> $a['apply_clicks'])
            ?: ($b['card_clicks'] <=> $a['card_clicks'])
            ?: strcmp($a['title'], $b['title']));

        $totalInteractions = $totalCardClicks + $totalApplyClicks;
        $bySector = [];
        foreach ($sectorBuckets as $bucket) {
            $interactions = $bucket['card_clicks'] + $bucket['apply_clicks'];
            $bucket['apply_rate'] = $bucket['card_clicks'] > 0
                ? round(($bucket['apply_clicks'] / $bucket['card_clicks']) * 100, 1)
                : 0.0;
            $bucket['traction_share_pct'] = $totalInteractions > 0
                ? round(($interactions / $totalInteractions) * 100, 1)
                : 0.0;
            $bySector[] = $bucket;
        }

        usort($bySector, static fn (array $a, array $b) => (($b['apply_clicks'] + $b['card_clicks']) <=> ($a['apply_clicks'] + $a['card_clicks']))
            ?: ($b['submissions'] <=> $a['submissions'])
            ?: strcmp($a['sector'], $b['sector']));

        $topSector = ($bySector[0]['card_clicks'] ?? 0) + ($bySector[0]['apply_clicks'] ?? 0) > 0
            ? $bySector[0]['sector']
            : null;

        return [
            'summary' => [
                'total_opportunities' => $opportunities->count(),
                'published_opportunities' => $opportunities->where('status', 'published')->count(),
                'total_card_clicks' => $totalCardClicks,
                'total_apply_clicks' => $totalApplyClicks,
                'total_submissions' => $totalSubmissions,
                'click_to_apply_rate' => $totalCardClicks > 0 ? round(($totalApplyClicks / $totalCardClicks) * 100, 1) : 0.0,
                'top_sector' => $topSector,
            ],
            'by_opportunity' => $byOpportunity,
            'by_sector' => $bySector,
            'available_sectors' => $availableSectors,
            'available_categories' => $availableCategories,
        ];
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function open(object $record): bool
    {
        $now = now('UTC')->format('Y-m-d H:i:s');

        return $record->status === 'published'
            && (! $record->opens_at || $record->opens_at <= $now) && (! $record->deadline || $record->deadline > $now);
    }

    private function serialize(object $record): array
    {
        return [
            ...((array) $record),
            'sector' => trim((string) ($record->sector ?? '')) ?: 'General',
            'featured' => (bool) ($record->featured ?? false),
            'open' => $this->open($record),
            'opens_at' => Publishing::time($record->opens_at, true),
            'deadline' => Publishing::time($record->deadline, true),
        ];
    }
}
