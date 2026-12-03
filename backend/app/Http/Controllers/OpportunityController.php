<?php

namespace App\Http\Controllers;

use App\Domain\Engagement\Publishing;
use App\Models\User;
use App\Support\RichTextSanitizer;
use App\Support\WorkspaceNotifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class OpportunityController extends Controller
{
    /** @var array<int, string> */
    public const PLACEMENTS = ['opportunities', 'homepage', 'homepage_sidebar', 'incubation'];

    /** @var array<int, string> */
    public const APPLICATION_MODES = ['external', 'internal'];

    /** @var array<int, string> */
    public const ELIGIBILITY_AUDIENCES = ['public', 'all_verified', 'approved_ventures'];

    /** @var array<int, string> */
    private const ACCEPTED_APPLICATION_MODES = ['external', 'internal', 'all_verified', 'approved_ventures'];

    public function index(Request $request): JsonResponse
    {
        $manage = (bool) ($request->route()->defaults['admin'] ?? false);
        $user = $request->user();
        $isPartner = false;

        if ($manage) {
            abort_unless($user && in_array($user->role, ['admin', 'content_manager', 'partner'], true), 403);
            $isPartner = $user->role === 'partner';
        }

        $placementFilter = is_string($request->query('placement')) ? trim($request->query('placement')) : '';
        if ($placementFilter !== '' && ! in_array($placementFilter, self::PLACEMENTS, true)) {
            $placementFilter = '';
        }

        $query = DB::table('engagement_opportunities as opp')
            ->leftJoin('users as organizer', 'organizer.id', '=', 'opp.organizer_id')
            ->select('opp.*', 'organizer.name as organizer_name');

        if ($manage) {
            if ($isPartner) {
                $query->where('opp.organizer_id', $user->id);
            }
            $query->orderByRaw("CASE opp.status WHEN 'pending_review' THEN 0 WHEN 'rejected' THEN 1 WHEN 'draft' THEN 2 WHEN 'published' THEN 3 ELSE 4 END")
                ->orderByDesc('opp.featured')
                ->latest('opp.updated_at');
        } else {
            if ($placementFilter !== '' && $placementFilter !== 'opportunities') {
                $query->where('opp.status', 'published');
            } else {
                $query->whereIn('opp.status', ['published', 'closed']);
            }
            $query->orderByDesc('opp.featured')
                ->latest('opp.updated_at');
        }

        $items = $query->get();

        if (! $manage && $placementFilter !== '') {
            $items = $items->filter(function (object $record) use ($placementFilter): bool {
                $placements = $this->decodePlacements($record->placements ?? null);

                return in_array($placementFilter, $placements, true);
            })->values();
        } elseif (! $manage) {
            // Default public /opportunities directory shows published/closed items assigned to 'opportunities'
            $items = $items->filter(function (object $record): bool {
                $placements = $this->decodePlacements($record->placements ?? null);

                return in_array('opportunities', $placements, true);
            })->values();
        }

        $metricsByOpp = [];
        $submissionsByOpp = [];
        if ($manage && $items->isNotEmpty()) {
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

        $hasApprovedVenture = $this->userHasApprovedVenture($user);

        $serialized = $items->map(function (object $record) use ($user, $manage, $hasApprovedVenture, $metricsByOpp, $submissionsByOpp) {
            $base = $this->serialize($record, $user, $manage, $hasApprovedVenture);
            if ($manage) {
                $id = (int) $record->id;
                $base['card_clicks'] = $metricsByOpp[$id]['card_click'] ?? 0;
                $base['apply_clicks'] = $metricsByOpp[$id]['apply_click'] ?? 0;
                $base['submissions_count'] = $submissionsByOpp[$id] ?? 0;
            }

            return $base;
        });

        $response = response()->json(['data' => $serialized]);

        return ($manage || $user !== null)
            ? $response->header('Cache-Control', 'private, no-store')
            : $response->header('Cache-Control', 'no-cache');
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $record = DB::table('engagement_opportunities as opp')
            ->leftJoin('users as organizer', 'organizer.id', '=', 'opp.organizer_id')
            ->where('opp.slug', $slug)
            ->select('opp.*', 'organizer.name as organizer_name')
            ->first() ?? abort(404);

        $user = $request->user();
        $isPublicVisible = in_array($record->status, ['published', 'closed'], true);
        $canPreview = $user !== null && (
            in_array($user->role, ['admin', 'content_manager'], true)
            || ($user->role === 'partner' && (int) ($record->organizer_id ?? 0) === $user->id)
        );

        abort_unless($isPublicVisible || $canPreview, 404);

        $hasApprovedVenture = $this->userHasApprovedVenture($user);
        $payload = $this->serialize($record, $user, false, $hasApprovedVenture);
        $payload['is_preview'] = ! $isPublicVisible;

        if ($user && ! in_array($user->role, ['admin', 'content_manager'], true)) {
            $existing = DB::table('opportunity_submissions as sub')
                ->leftJoin('ventures as v', 'v.id', '=', 'sub.venture_id')
                ->where('sub.opportunity_id', $record->id)
                ->where('sub.applicant_id', $user->id)
                ->where('sub.status', '!=', 'withdrawn')
                ->latest('sub.id')
                ->first([
                    'sub.id',
                    'sub.status',
                    'sub.venture_id',
                    'v.name as venture',
                    'sub.created_at',
                ]);
            $payload['existing_application'] = $existing ? [
                'id' => (int) $existing->id,
                'status' => $existing->status,
                'venture_id' => $existing->venture_id !== null ? (int) $existing->venture_id : null,
                'venture' => $existing->venture ?? 'Individual application',
                'created_at' => $existing->created_at,
            ] : null;
        }

        // Attach up to 3 related published open opportunities
        $relatedRows = DB::table('engagement_opportunities as opp')
            ->leftJoin('users as organizer', 'organizer.id', '=', 'opp.organizer_id')
            ->where('opp.status', 'published')
            ->where('opp.id', '!=', $record->id)
            ->orderByRaw('CASE WHEN opp.sector = ? THEN 0 WHEN opp.category = ? THEN 1 ELSE 2 END', [
                (string) ($record->sector ?? 'General'),
                (string) $record->category,
            ])
            ->orderByDesc('opp.featured')
            ->latest('opp.updated_at')
            ->limit(3)
            ->select('opp.*', 'organizer.name as organizer_name')
            ->get();

        $payload['related'] = $relatedRows
            ->map(fn (object $rel) => $this->serialize($rel, $user, false, $hasApprovedVenture))
            ->values()
            ->all();

        return response()->json(['data' => $payload])->header('Cache-Control', 'private, no-store');
    }

    public function track(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'event_type' => ['required', 'in:card_click,apply_click'],
        ]);

        $opportunity = DB::table('engagement_opportunities')
            ->where('slug', $slug)
            ->whereIn('status', ['published', 'closed'])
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
        $user = $request->user();
        $isPartner = $user->role === 'partner';
        abort_unless($isPartner || in_array($user->role, ['admin', 'content_manager'], true), 403);

        $allowedStatuses = $isPartner
            ? ['draft', 'pending_review']
            : ['draft', 'pending_review', 'published', 'rejected', 'closed'];

        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:80'],
            'award_value' => ['nullable', 'string', 'max:120'],
            'sector' => ['nullable', 'string', 'max:100'],
            'organiser' => ['required', 'string', 'max:140'],
            'mode' => ['nullable', 'in:online,in_person,hybrid'],
            'location' => ['nullable', 'string', 'max:120'],
            'summary' => ['nullable', 'string', 'max:320'],
            'description' => ['required_without:body_html', 'nullable', 'string', 'max:12000'],
            'body_html' => ['required_without:description', 'nullable', 'string', 'max:30000'],
            'benefits' => ['nullable', 'string', 'max:5000'],
            'benefits_html' => ['nullable', 'string', 'max:12000'],
            'eligibility' => ['nullable', 'string', 'max:5000'],
            'eligibility_html' => ['nullable', 'string', 'max:12000'],
            'opens_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'deadline' => array_values(array_filter([
                'nullable',
                'date_format:Y-m-d\TH:i',
                $request->filled('opens_at') ? 'after:opens_at' : null,
            ])),
            'application_mode' => ['sometimes', 'string', Rule::in(self::ACCEPTED_APPLICATION_MODES)],
            'eligibility_audience' => ['sometimes', 'string', Rule::in(self::ELIGIBILITY_AUDIENCES)],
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
            'documents' => ['sometimes', 'array', 'max:10'],
            'documents.*.label' => ['required', 'string', 'max:140'],
            'documents.*.href' => ['required', 'string', 'max:500', 'regex:/^(\/(?!\/)|https?:\/\/)/i'],
            'documents.*.availableLocally' => ['sometimes', 'boolean'],
            'documents.*.mimeType' => ['nullable', 'string', 'max:140'],
            'documents.*.fileName' => ['nullable', 'string', 'max:180'],
            'documents.*.sizeBytes' => ['nullable', 'integer', 'min:0'],
            'documents.*.mediaUuid' => ['nullable', 'uuid'],
            'placements' => ['sometimes', 'array', 'max:4'],
            'placements.*' => ['string', Rule::in(self::PLACEMENTS)],
            'featured' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in($allowedStatuses)],
        ]);

        // Sanitize rich HTML fields and keep plain-text columns synchronized
        $bodyHtml = isset($data['body_html']) && trim((string) $data['body_html']) !== ''
            ? RichTextSanitizer::sanitize((string) $data['body_html'])
            : RichTextSanitizer::fromPlainText($data['description'] ?? null);
        $plainDescription = isset($data['body_html']) && trim((string) $data['body_html']) !== ''
            ? RichTextSanitizer::toPlainText($bodyHtml)
            : trim((string) ($data['description'] ?? ''));

        if ($plainDescription === '') {
            throw ValidationException::withMessages([
                'body_html' => 'Please enter a full description for this opportunity.',
            ]);
        }

        $benefitsHtml = isset($data['benefits_html']) && trim((string) $data['benefits_html']) !== ''
            ? RichTextSanitizer::sanitize((string) $data['benefits_html'])
            : RichTextSanitizer::fromPlainText($data['benefits'] ?? null);
        $plainBenefits = $benefitsHtml !== null
            ? RichTextSanitizer::toPlainText($benefitsHtml)
            : (isset($data['benefits']) && trim((string) $data['benefits']) !== '' ? trim((string) $data['benefits']) : null);

        $eligibilityHtml = isset($data['eligibility_html']) && trim((string) $data['eligibility_html']) !== ''
            ? RichTextSanitizer::sanitize((string) $data['eligibility_html'])
            : RichTextSanitizer::fromPlainText($data['eligibility'] ?? null);
        $plainEligibility = $eligibilityHtml !== null
            ? RichTextSanitizer::toPlainText($eligibilityHtml)
            : (isset($data['eligibility']) && trim((string) $data['eligibility']) !== '' ? trim((string) $data['eligibility']) : null);

        $summary = isset($data['summary']) && trim((string) $data['summary']) !== ''
            ? trim((string) $data['summary'])
            : Str::limit(preg_replace('/\s+/', ' ', $plainDescription) ?? $plainDescription, 220);

        $externalUrl = isset($data['external_url']) && trim((string) $data['external_url']) !== ''
            ? trim((string) $data['external_url'])
            : null;

        $status = $data['status'];
        if ($isPartner && ! in_array($status, ['draft', 'pending_review'], true)) {
            $status = 'pending_review';
        }

        $rawMode = $data['application_mode'] ?? null;
        $rawAudience = $data['eligibility_audience'] ?? null;

        if ($rawMode === 'approved_ventures') {
            $applicationMode = 'internal';
            $eligibilityAudience = 'approved_ventures';
        } elseif ($rawMode === 'all_verified') {
            $applicationMode = 'internal';
            $eligibilityAudience = $rawAudience ?: 'all_verified';
        } elseif ($rawMode === 'external' || $rawMode === 'internal') {
            $applicationMode = $rawMode;
            $eligibilityAudience = $rawAudience ?: 'all_verified';
        } else {
            $applicationMode = $externalUrl !== null ? 'external' : 'internal';
            $eligibilityAudience = $rawAudience ?: 'all_verified';
        }

        if ($applicationMode === 'internal' && $eligibilityAudience === 'public') {
            throw ValidationException::withMessages([
                'eligibility_audience' => 'Built-in YERH application forms require a verified account. Choose All verified YERH members or Approved ventures only.',
            ]);
        }

        if ($applicationMode === 'external' && $externalUrl === null && in_array($status, ['published', 'pending_review'], true)) {
            throw ValidationException::withMessages([
                'external_url' => 'External application mode requires a valid https:// application link before submitting or publishing.',
            ]);
        }
        if ($applicationMode !== 'external') {
            $externalUrl = null;
        }

        $placements = array_values(array_unique($data['placements'] ?? ['opportunities']));
        if ($placements === []) {
            $placements = ['opportunities'];
        }

        $documents = array_values(array_map(static function (array $doc): array {
            $href = trim((string) $doc['href']);
            $entry = [
                'label' => trim((string) $doc['label']),
                'href' => $href,
                'availableLocally' => (bool) ($doc['availableLocally'] ?? str_starts_with($href, '/')),
            ];
            if (! empty($doc['mimeType'])) {
                $entry['mimeType'] = trim((string) $doc['mimeType']);
            }
            if (! empty($doc['fileName'])) {
                $entry['fileName'] = trim((string) $doc['fileName']);
            }
            if (isset($doc['sizeBytes']) && is_numeric($doc['sizeBytes'])) {
                $entry['sizeBytes'] = (int) $doc['sizeBytes'];
            }
            if (! empty($doc['mediaUuid'])) {
                $entry['mediaUuid'] = trim((string) $doc['mediaUuid']);
            } elseif (preg_match('#^/api/v1/cms/media/([0-9a-f-]{36})#i', $href, $m)) {
                $entry['mediaUuid'] = strtolower($m[1]);
            }

            return $entry;
        }, $data['documents'] ?? []));

        $recordFields = [
            'title' => trim($data['title']),
            'category' => trim($data['category']),
            'award_value' => isset($data['award_value']) && trim((string) $data['award_value']) !== '' ? trim((string) $data['award_value']) : null,
            'sector' => isset($data['sector']) && trim((string) $data['sector']) !== '' ? trim((string) $data['sector']) : 'General',
            'organiser' => trim($data['organiser']),
            'mode' => isset($data['mode']) && trim((string) $data['mode']) !== '' ? trim((string) $data['mode']) : null,
            'location' => isset($data['location']) && trim((string) $data['location']) !== '' ? trim((string) $data['location']) : null,
            'summary' => $summary,
            'description' => $plainDescription,
            'body_html' => $bodyHtml,
            'benefits' => $plainBenefits,
            'benefits_html' => $benefitsHtml,
            'eligibility' => $plainEligibility,
            'eligibility_html' => $eligibilityHtml,
            'opens_at' => Publishing::time($data['opens_at'] ?? null),
            'deadline' => Publishing::time($data['deadline'] ?? null),
            'application_mode' => $applicationMode,
            'eligibility_audience' => $eligibilityAudience,
            'external_url' => $externalUrl,
            'image' => isset($data['image']) && trim((string) $data['image']) !== '' ? trim((string) $data['image']) : null,
            'documents' => json_encode($documents, JSON_THROW_ON_ERROR),
            'placements' => json_encode($placements, JSON_THROW_ON_ERROR),
            'featured' => $isPartner ? false : (bool) ($data['featured'] ?? false),
            'status' => $status,
            'updated_at' => now(),
        ];

        $notifyPendingReview = false;
        $notifyPartnerPublished = null;

        if ($id === null) {
            $id = DB::table('engagement_opportunities')->insertGetId($recordFields + [
                'organizer_id' => $isPartner ? $user->id : null,
                'slug' => Publishing::slug($recordFields['title'], 'opportunity'),
                'created_at' => now(),
            ]);
            $notifyPendingReview = $isPartner && $status === 'pending_review';
        } else {
            DB::transaction(function () use ($id, $recordFields, $isPartner, $user, &$notifyPendingReview, &$notifyPartnerPublished) {
                $query = DB::table('engagement_opportunities')->where('id', $id);
                $existing = (clone $query)->lockForUpdate()->first() ?? abort(404);

                if ($isPartner) {
                    abort_unless((int) ($existing->organizer_id ?? 0) === $user->id, 403);
                    // Editing a published partner opportunity automatically re-queues it for staff approval
                    if ($existing->status === 'published' && $recordFields['status'] !== 'draft') {
                        $recordFields['status'] = 'pending_review';
                    }
                    if ($recordFields['status'] === 'pending_review') {
                        $recordFields['review_notes'] = null;
                        $notifyPendingReview = true;
                    }
                } else {
                    if ($recordFields['status'] !== 'rejected') {
                        $recordFields['review_notes'] = null;
                    }
                    if ($existing->organizer_id
                        && in_array($existing->status, ['pending_review', 'rejected'], true)
                        && $recordFields['status'] === 'published'
                    ) {
                        $notifyPartnerPublished = [
                            'organizer_id' => (int) $existing->organizer_id,
                            'title' => $recordFields['title'],
                        ];
                    }
                }

                if ($this->resolveApplicationMode($existing) !== 'external'
                    && $recordFields['application_mode'] === 'external'
                    && DB::table('opportunity_submissions')->where('opportunity_id', $id)->exists()
                ) {
                    throw ValidationException::withMessages([
                        'external_url' => 'An opportunity with internal applications cannot switch to external applications.',
                    ]);
                }

                $query->update($recordFields);
            });
        }

        if ($notifyPendingReview) {
            WorkspaceNotifier::notifyContentTeam(
                "Partner {$user->name} submitted an opportunity for review: {$recordFields['title']}.",
                '/dashboard/opportunities',
                'Partner opportunity awaiting approval',
                'Review opportunity',
            );
        }

        if ($notifyPartnerPublished !== null) {
            WorkspaceNotifier::notifyUser(
                $notifyPartnerPublished['organizer_id'],
                "Your opportunity \"{$notifyPartnerPublished['title']}\" was approved and published live on YERH.",
                '/dashboard/opportunities',
                'Opportunity published on YERH',
                'Open Opportunities',
            );
        }

        return response()->json(['data' => ['id' => $id]]);
    }

    public function review(Request $request, int $id): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'content_manager'], true), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:published,rejected'],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1500'],
            'placements' => ['sometimes', 'array', 'max:4'],
            'placements.*' => ['string', Rule::in(self::PLACEMENTS)],
            'featured' => ['sometimes', 'boolean'],
        ]);

        $record = DB::transaction(function () use ($id, $data) {
            $query = DB::table('engagement_opportunities')->where('id', $id);
            $existing = (clone $query)->lockForUpdate()->first() ?? abort(404);
            abort_unless(
                in_array($existing->status, ['pending_review', 'rejected'], true),
                409,
                'Only pending or revision-requested opportunities can be reviewed.',
            );

            if ($data['decision'] === 'published'
                && $this->resolveApplicationMode($existing) === 'external'
                && empty($existing->external_url)
            ) {
                throw ValidationException::withMessages([
                    'external_url' => 'Add a valid https:// external application link before publishing this opportunity.',
                ]);
            }

            $updates = [
                'status' => $data['decision'],
                'review_notes' => $data['decision'] === 'rejected' && isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null,
                'updated_at' => now(),
            ];
            if (array_key_exists('placements', $data)) {
                $placements = array_values(array_unique($data['placements']));
                $updates['placements'] = json_encode($placements !== [] ? $placements : ['opportunities'], JSON_THROW_ON_ERROR);
            }
            if (array_key_exists('featured', $data)) {
                $updates['featured'] = (bool) $data['featured'];
            }

            $query->update($updates);

            return $existing;
        });

        if ($record->organizer_id) {
            $noteSuffix = ! empty($data['note']) ? ' Feedback: '.trim((string) $data['note']) : '';
            $message = $data['decision'] === 'published'
                ? "Your opportunity \"{$record->title}\" was approved and published live on YERH.{$noteSuffix}"
                : "Your opportunity \"{$record->title}\" needs revisions before publishing.{$noteSuffix}";

            WorkspaceNotifier::notifyUser(
                (int) $record->organizer_id,
                $message,
                '/dashboard/opportunities',
                $data['decision'] === 'published' ? 'Opportunity published on YERH' : 'Opportunity revision requested',
                'Open Opportunities',
            );
        }

        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $isPartner = $user->role === 'partner';
        abort_unless($isPartner || in_array($user->role, ['admin', 'content_manager'], true), 403);

        DB::transaction(function () use ($id, $isPartner, $user) {
            $existing = DB::table('engagement_opportunities')->where('id', $id)->lockForUpdate()->first() ?? abort(404);

            if ($isPartner) {
                abort_unless((int) ($existing->organizer_id ?? 0) === $user->id, 403);
                abort_if(
                    in_array($existing->status, ['published', 'closed'], true),
                    409,
                    'Published or closed opportunities cannot be deleted by partners. Contact YERH staff.',
                );
            }

            abort_if(
                DB::table('opportunity_submissions')->where('opportunity_id', $id)->exists(),
                409,
                'This opportunity already has applicant submissions. Mark it as Closed instead of deleting.',
            );

            DB::table('opportunity_engagement_events')->where('opportunity_id', $id)->delete();
            DB::table('engagement_opportunities')->where('id', $id)->delete();
        });

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function submissions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->role !== 'content_manager', 403);

        $applications = DB::table('opportunity_submissions as submission')
            ->join('engagement_opportunities as opportunity', 'opportunity.id', '=', 'submission.opportunity_id')
            ->leftJoin('ventures as venture', 'venture.id', '=', 'submission.venture_id')
            ->join('users as applicant', 'applicant.id', '=', 'submission.applicant_id')
            ->when($user->role !== 'admin', fn (Builder $query) => $query->where('applicant.id', $user->id))
            ->latest('submission.created_at')
            ->get([
                'submission.*',
                'opportunity.title as opportunity',
                'opportunity.slug',
                'venture.name as venture',
                'applicant.name as applicant',
                'applicant.role as applicant_role',
            ])
            ->map(function ($row) {
                $row->venture = $row->venture ?? 'Individual applicant';
                $row->has_attachment = ! empty($row->attachment_path);
                unset($row->attachment_path);

                return $row;
            });

        return response()->json(['data' => $applications])->header('Cache-Control', 'no-store');
    }

    public function apply(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user || in_array($user->role, ['admin', 'content_manager'], true), 403);

        $data = $request->validate([
            'venture_id' => ['nullable', 'integer'],
            'motivation' => ['required', 'string', 'min:10', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,ppt,pptx,doc,docx,xls,xlsx,jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $attachmentFile = $request->file('attachment');
        $storedPath = $attachmentFile?->store('opportunity-attachments', 'local');
        abort_if($storedPath === false, 500, 'Could not store the supporting attachment.');
        $storedName = $attachmentFile ? mb_substr($attachmentFile->getClientOriginalName(), 0, 180) : null;
        $replacedPath = null;

        try {
            [$id, $opportunityTitle, $applicantLabel] = DB::transaction(function () use ($user, $slug, $data, $storedPath, $storedName, &$replacedPath) {
                $opportunity = DB::table('engagement_opportunities')
                    ->where('slug', $slug)
                    ->where('status', 'published')
                    ->lockForUpdate()
                    ->first() ?? abort(404);

                $mode = $this->resolveApplicationMode($opportunity);
                $audience = $this->resolveEligibilityAudience($opportunity);
                abort_if(! $this->open($opportunity) || $mode === 'external', 409, 'Applications are closed for this opportunity.');

                $venture = null;
                $providedVentureId = isset($data['venture_id']) && $data['venture_id'] !== null
                    ? (int) $data['venture_id']
                    : null;

                if ($audience === 'approved_ventures') {
                    abort_unless($user->role === 'entrepreneur', 403, 'This opportunity is restricted to entrepreneurs with an approved venture.');
                    if ($providedVentureId === null) {
                        throw ValidationException::withMessages([
                            'venture_id' => 'Please select one of your approved ventures to apply.',
                        ]);
                    }
                    $venture = DB::table('ventures')
                        ->where('owner_id', $user->id)
                        ->where('status', 'approved')
                        ->find($providedVentureId) ?? abort(404);
                } elseif ($providedVentureId !== null) {
                    $venture = DB::table('ventures')
                        ->where('owner_id', $user->id)
                        ->where('status', 'approved')
                        ->find($providedVentureId) ?? abort(404);
                }

                $existingQuery = DB::table('opportunity_submissions')->where('opportunity_id', $opportunity->id);
                if ($venture !== null) {
                    $existingQuery->where('venture_id', $venture->id);
                } else {
                    $existingQuery->where('applicant_id', $user->id)->whereNull('venture_id');
                }

                $row = (clone $existingQuery)->lockForUpdate()->first();
                abort_if($row && $row->status !== 'withdrawn', 409, $venture !== null
                    ? 'This venture already has an application.'
                    : 'You already have an active application for this opportunity.');

                $fields = [
                    'motivation' => trim($data['motivation']),
                    'status' => 'submitted',
                    'review_notes' => null,
                    'updated_at' => now(),
                ];
                if ($storedPath !== null) {
                    $fields['attachment_path'] = $storedPath;
                    $fields['attachment_name'] = $storedName;
                }

                $label = $venture !== null ? $venture->name : $user->name;

                if ($row) {
                    if ($storedPath !== null && $row->attachment_path) {
                        $replacedPath = $row->attachment_path;
                    }
                    $existingQuery->update($fields);

                    return [$row->id, $opportunity->title, $label];
                }

                $id = DB::table('opportunity_submissions')->insertGetId($fields + [
                    'applicant_id' => $user->id,
                    'venture_id' => $venture?->id,
                    'opportunity_id' => $opportunity->id,
                    'created_at' => now(),
                ]);

                return [$id, $opportunity->title, $label];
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
            "{$applicantLabel} applied for opportunity: {$opportunityTitle}.",
            '/dashboard/opportunities?view=applications',
        );

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function attachment(Request $request, int $id): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 403);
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
        abort_unless($user && $user->role !== 'content_manager', 403);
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
            && (! $record->opens_at || $record->opens_at <= $now)
            && (! $record->deadline || $record->deadline > $now);
    }

    /** @return array<int, string> */
    private function decodePlacements(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $clean = array_values(array_intersect(self::PLACEMENTS, array_map('strval', $decoded)));
                if ($clean !== []) {
                    return $clean;
                }
            }
        }

        return ['opportunities'];
    }

    /** @return array<int, array<string, mixed>> */
    private function decodeDocuments(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function resolveApplicationMode(object $record): string
    {
        $mode = (string) ($record->application_mode ?? '');
        if ($mode === 'external') {
            return 'external';
        }
        if (in_array($mode, ['internal', 'all_verified', 'approved_ventures'], true)) {
            return 'internal';
        }

        return ! empty($record->external_url) ? 'external' : 'internal';
    }

    private function resolveEligibilityAudience(object $record): string
    {
        $audience = (string) ($record->eligibility_audience ?? '');
        if (in_array($audience, self::ELIGIBILITY_AUDIENCES, true)) {
            if ($this->resolveApplicationMode($record) === 'internal' && $audience === 'public') {
                return 'all_verified';
            }

            return $audience;
        }

        $legacyMode = (string) ($record->application_mode ?? '');
        if ($legacyMode === 'approved_ventures') {
            return 'approved_ventures';
        }
        if ($legacyMode === 'external') {
            return 'public';
        }

        return 'all_verified';
    }

    private function userHasApprovedVenture(?User $user): bool
    {
        if (! $user || $user->role !== 'entrepreneur') {
            return false;
        }

        return DB::table('ventures')
            ->where('owner_id', $user->id)
            ->where('status', 'approved')
            ->exists();
    }

    private function canAccessExternalLink(object $record, ?User $user, bool $manage, bool $hasApprovedVenture): bool
    {
        if ($manage) {
            return true;
        }
        if ($user && in_array($user->role, ['admin', 'content_manager'], true)) {
            return true;
        }
        if ($user && $user->role === 'partner' && (int) ($record->organizer_id ?? 0) === $user->id) {
            return true;
        }

        $audience = $this->resolveEligibilityAudience($record);
        if ($audience === 'public') {
            return true;
        }

        $isVerifiedActiveUser = $user !== null
            && $user->email_verified_at !== null
            && $user->suspended_at === null;

        if (! $isVerifiedActiveUser) {
            return false;
        }

        if ($audience === 'approved_ventures') {
            return $user->role === 'entrepreneur' && $hasApprovedVenture;
        }

        return true;
    }

    private function serialize(object $record, ?User $user = null, bool $manage = false, bool $hasApprovedVenture = false): array
    {
        $bodyHtml = ! empty($record->body_html)
            ? (string) $record->body_html
            : RichTextSanitizer::fromPlainText((string) ($record->description ?? ''));
        $benefitsHtml = ! empty($record->benefits_html)
            ? (string) $record->benefits_html
            : RichTextSanitizer::fromPlainText($record->benefits ?? null);
        $eligibilityHtml = ! empty($record->eligibility_html)
            ? (string) $record->eligibility_html
            : RichTextSanitizer::fromPlainText($record->eligibility ?? null);
        $summary = ! empty($record->summary)
            ? (string) $record->summary
            : Str::limit(preg_replace('/\s+/', ' ', (string) ($record->description ?? '')) ?? '', 220);

        $applicationMode = $this->resolveApplicationMode($record);
        $eligibilityAudience = $this->resolveEligibilityAudience($record);
        $rawExternalUrl = ! empty($record->external_url) ? (string) $record->external_url : null;
        $hasExternalUrl = $applicationMode === 'external' && $rawExternalUrl !== null;
        $canAccessExternal = $hasExternalUrl && $this->canAccessExternalLink($record, $user, $manage, $hasApprovedVenture);

        return [
            ...((array) $record),
            'sector' => trim((string) ($record->sector ?? '')) ?: 'General',
            'award_value' => $record->award_value ?? null,
            'summary' => $summary,
            'body_html' => $bodyHtml,
            'benefits_html' => $benefitsHtml,
            'eligibility_html' => $eligibilityHtml,
            'application_mode' => $applicationMode,
            'eligibility_audience' => $eligibilityAudience,
            'has_external_url' => $hasExternalUrl,
            'can_access_external_url' => $canAccessExternal,
            'external_url' => $canAccessExternal ? $rawExternalUrl : null,
            'placements' => $this->decodePlacements($record->placements ?? null),
            'documents' => $this->decodeDocuments($record->documents ?? null),
            'organizer_id' => isset($record->organizer_id) ? (int) $record->organizer_id : null,
            'organizer_name' => $record->organizer_name ?? null,
            'review_notes' => $record->review_notes ?? null,
            'featured' => (bool) ($record->featured ?? false),
            'open' => $this->open($record),
            'opens_at' => Publishing::time($record->opens_at, true),
            'deadline' => Publishing::time($record->deadline, true),
        ];
    }
}
