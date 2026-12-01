<?php

namespace App\Http\Controllers;

use App\Domain\Geo\KenyaLocations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class DemographicsController extends Controller
{
    private const METRICS = ['members', 'entrepreneurs', 'ventures', 'graduated'];

    public function geo(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'partner', 'investor'], true), 403);

        $filters = $request->validate([
            'metric' => ['sometimes', 'string', Rule::in(self::METRICS)],
            'sector' => ['sometimes', 'nullable', 'string', 'max:120'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['male', 'female', 'non_binary', 'prefer_not_to_say', 'unspecified'])],
            'age_range' => ['sometimes', 'nullable', 'string', Rule::in(['under_18', '18_24', '25_34', '35_44', '45_plus', 'unspecified'])],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(['guest', 'entrepreneur', 'mentor', 'partner', 'investor', 'content_manager', 'admin'])],
            'institution_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'cohort_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $metric = $filters['metric'] ?? 'members';
        $sector = isset($filters['sector']) && trim((string) $filters['sector']) !== '' ? trim((string) $filters['sector']) : null;
        $gender = $filters['gender'] ?? null;
        $ageRange = $filters['age_range'] ?? null;
        $role = $filters['role'] ?? null;
        $institutionId = isset($filters['institution_id']) ? (int) $filters['institution_id'] : null;
        $cohortId = isset($filters['cohort_id']) ? (int) $filters['cohort_id'] : null;

        $allCounties = KenyaLocations::all();
        $buckets = [];
        foreach ($allCounties as $county) {
            $code = (int) $county['code'];
            $buckets[$code] = [
                'code' => $code,
                'name' => (string) $county['name'],
                'slug' => (string) $county['slug'],
                'region' => (string) ($county['region'] ?? ''),
                'count' => 0,
                'members' => 0,
                'entrepreneurs' => 0,
                'ventures' => 0,
                'graduated' => 0,
                'sub_counties' => [],
                'constituencies' => [],
                'sectors' => [],
                'genders' => [],
                'age_ranges' => [],
                'roles' => [],
            ];
        }

        $ensureArea = static function (array &$map, string $name, ?string $parent = null): void {
            if (! isset($map[$name])) {
                $map[$name] = [
                    'name' => $name,
                    'parent' => $parent,
                    'count' => 0,
                    'members' => 0,
                    'entrepreneurs' => 0,
                    'ventures' => 0,
                    'graduated' => 0,
                    'genders' => [],
                    'age_ranges' => [],
                    'sectors' => [],
                    'constituencies' => [],
                ];
            } elseif ($parent !== null && $map[$name]['parent'] === null) {
                $map[$name]['parent'] = $parent;
            }
        };

        // Pull filtered users for member/entrepreneur metrics and cross-context counts.
        $usersQuery = DB::table('users as u')
            ->leftJoin('institution_memberships as m', 'm.user_id', '=', 'u.id')
            ->whereNull('u.suspended_at')
            ->select(
                'u.id',
                'u.role',
                'u.location',
                'u.gender',
                'u.age_range',
                'm.institution_id',
                'm.location as membership_location',
            );

        if ($metric === 'entrepreneurs') {
            $usersQuery->where('u.role', 'entrepreneur');
        } elseif ($role !== null) {
            $usersQuery->where('u.role', $role);
        }

        if ($gender === 'unspecified') {
            $usersQuery->where(fn ($q) => $q->whereNull('u.gender')->orWhere('u.gender', ''));
        } elseif ($gender !== null) {
            $usersQuery->where('u.gender', $gender);
        }

        if ($ageRange === 'unspecified') {
            $usersQuery->where(fn ($q) => $q->whereNull('u.age_range')->orWhere('u.age_range', ''));
        } elseif ($ageRange !== null) {
            $usersQuery->where('u.age_range', $ageRange);
        }

        if ($institutionId !== null) {
            $usersQuery->where('m.institution_id', $institutionId);
        }

        if ($sector !== null || $cohortId !== null) {
            $usersQuery->whereExists(function ($sub) use ($sector, $cohortId): void {
                $sub->select(DB::raw(1))
                    ->from('ventures as fv')
                    ->whereColumn('fv.owner_id', 'u.id');
                if ($sector !== null) {
                    $sub->where('fv.sector', $sector);
                }
                if ($cohortId !== null) {
                    $sub->where('fv.cohort_id', $cohortId);
                }
            });
        }

        $users = $usersQuery->get();

        // Pull filtered ventures (with owner demographics + graduation state).
        $venturesQuery = DB::table('ventures as v')
            ->join('users as owner', 'owner.id', '=', 'v.owner_id')
            ->leftJoin('incubation_paths as p', 'p.venture_id', '=', 'v.id')
            ->select(
                'v.id',
                'v.sector',
                'v.location',
                'v.status',
                'v.institution_id',
                'v.cohort_id',
                'owner.location as owner_location',
                'owner.gender as owner_gender',
                'owner.age_range as owner_age_range',
                'owner.role as owner_role',
                'p.graduated_at',
            );

        if ($metric === 'graduated') {
            $venturesQuery->whereNotNull('p.graduated_at');
        }
        if ($sector !== null) {
            $venturesQuery->where('v.sector', $sector);
        }
        if ($institutionId !== null) {
            $venturesQuery->where('v.institution_id', $institutionId);
        }
        if ($cohortId !== null) {
            $venturesQuery->where('v.cohort_id', $cohortId);
        }
        if ($role !== null) {
            $venturesQuery->where('owner.role', $role);
        }
        if ($gender === 'unspecified') {
            $venturesQuery->where(fn ($q) => $q->whereNull('owner.gender')->orWhere('owner.gender', ''));
        } elseif ($gender !== null) {
            $venturesQuery->where('owner.gender', $gender);
        }
        if ($ageRange === 'unspecified') {
            $venturesQuery->where(fn ($q) => $q->whereNull('owner.age_range')->orWhere('owner.age_range', ''));
        } elseif ($ageRange !== null) {
            $venturesQuery->where('owner.age_range', $ageRange);
        }

        $ventures = $venturesQuery->get();

        $summaryGenders = [];
        $summaryAges = [];
        $summarySectors = [];
        $summaryRoles = [];
        $totalMatched = 0;
        $mappedKenya = 0;
        $unmapped = 0;

        $bump = static function (array &$map, string $key): void {
            $map[$key] = ($map[$key] ?? 0) + 1;
        };

        // Always populate county context counts for users & ventures.
        foreach ($users as $user) {
            $loc = KenyaLocations::resolve($user->location ?: $user->membership_location);
            $gKey = ! empty($user->gender) ? (string) $user->gender : 'unspecified';
            $aKey = ! empty($user->age_range) ? (string) $user->age_range : 'unspecified';
            $rKey = (string) $user->role;

            if ($loc && isset($buckets[$loc['code']])) {
                $code = $loc['code'];
                $buckets[$code]['members']++;
                if ($user->role === 'entrepreneur') {
                    $buckets[$code]['entrepreneurs']++;
                }
                if (! empty($loc['sub_county'])) {
                    $subName = (string) $loc['sub_county'];
                    $ensureArea($buckets[$code]['sub_counties'], $subName);
                    $buckets[$code]['sub_counties'][$subName]['members']++;
                    if ($user->role === 'entrepreneur') {
                        $buckets[$code]['sub_counties'][$subName]['entrepreneurs']++;
                    }
                }
                if (! empty($loc['constituency'])) {
                    $constName = (string) $loc['constituency'];
                    $ensureArea($buckets[$code]['constituencies'], $constName, $loc['sub_county'] ?? null);
                    $buckets[$code]['constituencies'][$constName]['members']++;
                    if ($user->role === 'entrepreneur') {
                        $buckets[$code]['constituencies'][$constName]['entrepreneurs']++;
                    }
                }
            }

            if (in_array($metric, ['members', 'entrepreneurs'], true)) {
                $totalMatched++;
                $bump($summaryGenders, $gKey);
                $bump($summaryAges, $aKey);
                $bump($summaryRoles, $rKey);

                if ($loc && isset($buckets[$loc['code']])) {
                    $mappedKenya++;
                    $code = $loc['code'];
                    $buckets[$code]['count']++;
                    $bump($buckets[$code]['genders'], $gKey);
                    $bump($buckets[$code]['age_ranges'], $aKey);
                    $bump($buckets[$code]['roles'], $rKey);
                    if (! empty($loc['sub_county'])) {
                        $subName = (string) $loc['sub_county'];
                        $ensureArea($buckets[$code]['sub_counties'], $subName);
                        $buckets[$code]['sub_counties'][$subName]['count']++;
                        $bump($buckets[$code]['sub_counties'][$subName]['genders'], $gKey);
                        $bump($buckets[$code]['sub_counties'][$subName]['age_ranges'], $aKey);
                        if (! empty($loc['constituency'])) {
                            $bump($buckets[$code]['sub_counties'][$subName]['constituencies'], (string) $loc['constituency']);
                        }
                    }
                    if (! empty($loc['constituency'])) {
                        $constName = (string) $loc['constituency'];
                        $ensureArea($buckets[$code]['constituencies'], $constName, $loc['sub_county'] ?? null);
                        $buckets[$code]['constituencies'][$constName]['count']++;
                        $bump($buckets[$code]['constituencies'][$constName]['genders'], $gKey);
                        $bump($buckets[$code]['constituencies'][$constName]['age_ranges'], $aKey);
                    }
                } else {
                    $unmapped++;
                }
            }
        }

        foreach ($ventures as $venture) {
            $loc = KenyaLocations::resolve($venture->location ?: $venture->owner_location);
            $gKey = ! empty($venture->owner_gender) ? (string) $venture->owner_gender : 'unspecified';
            $aKey = ! empty($venture->owner_age_range) ? (string) $venture->owner_age_range : 'unspecified';
            $sKey = trim((string) ($venture->sector ?: 'Other'));

            if ($loc && isset($buckets[$loc['code']])) {
                $code = $loc['code'];
                $buckets[$code]['ventures']++;
                if ($venture->graduated_at !== null) {
                    $buckets[$code]['graduated']++;
                }
                $bump($buckets[$code]['sectors'], $sKey);

                if (! empty($loc['sub_county'])) {
                    $subName = (string) $loc['sub_county'];
                    $ensureArea($buckets[$code]['sub_counties'], $subName);
                    $buckets[$code]['sub_counties'][$subName]['ventures']++;
                    if ($venture->graduated_at !== null) {
                        $buckets[$code]['sub_counties'][$subName]['graduated']++;
                    }
                    $bump($buckets[$code]['sub_counties'][$subName]['sectors'], $sKey);
                }
                if (! empty($loc['constituency'])) {
                    $constName = (string) $loc['constituency'];
                    $ensureArea($buckets[$code]['constituencies'], $constName, $loc['sub_county'] ?? null);
                    $buckets[$code]['constituencies'][$constName]['ventures']++;
                    if ($venture->graduated_at !== null) {
                        $buckets[$code]['constituencies'][$constName]['graduated']++;
                    }
                    $bump($buckets[$code]['constituencies'][$constName]['sectors'], $sKey);
                }
            }

            if (in_array($metric, ['ventures', 'graduated'], true)) {
                $totalMatched++;
                $bump($summaryGenders, $gKey);
                $bump($summaryAges, $aKey);
                $bump($summarySectors, $sKey);
                $bump($summaryRoles, (string) $venture->owner_role);

                if ($loc && isset($buckets[$loc['code']])) {
                    $mappedKenya++;
                    $code = $loc['code'];
                    $buckets[$code]['count']++;
                    $bump($buckets[$code]['genders'], $gKey);
                    $bump($buckets[$code]['age_ranges'], $aKey);
                    $bump($buckets[$code]['roles'], (string) $venture->owner_role);
                    if (! empty($loc['sub_county'])) {
                        $subName = (string) $loc['sub_county'];
                        $ensureArea($buckets[$code]['sub_counties'], $subName);
                        $buckets[$code]['sub_counties'][$subName]['count']++;
                        $bump($buckets[$code]['sub_counties'][$subName]['genders'], $gKey);
                        $bump($buckets[$code]['sub_counties'][$subName]['age_ranges'], $aKey);
                        if (! empty($loc['constituency'])) {
                            $bump($buckets[$code]['sub_counties'][$subName]['constituencies'], (string) $loc['constituency']);
                        }
                    }
                    if (! empty($loc['constituency'])) {
                        $constName = (string) $loc['constituency'];
                        $ensureArea($buckets[$code]['constituencies'], $constName, $loc['sub_county'] ?? null);
                        $buckets[$code]['constituencies'][$constName]['count']++;
                        $bump($buckets[$code]['constituencies'][$constName]['genders'], $gKey);
                        $bump($buckets[$code]['constituencies'][$constName]['age_ranges'], $aKey);
                    }
                } else {
                    $unmapped++;
                }
            } else {
                // Still show top venture sectors in the summary sidebar for member views.
                $bump($summarySectors, $sKey);
            }
        }

        $toSortedList = static function (array $map): array {
            arsort($map);
            $out = [];
            foreach ($map as $name => $count) {
                $out[] = ['name' => (string) $name, 'count' => (int) $count];
            }

            return $out;
        };

        $formatAreas = static function (array $areas) use ($toSortedList): array {
            $list = [];
            foreach ($areas as $area) {
                $list[] = [
                    'name' => $area['name'],
                    'sub_county' => $area['parent'],
                    'count' => (int) $area['count'],
                    'members' => (int) $area['members'],
                    'entrepreneurs' => (int) $area['entrepreneurs'],
                    'ventures' => (int) $area['ventures'],
                    'graduated' => (int) $area['graduated'],
                    'genders' => $area['genders'],
                    'age_ranges' => $area['age_ranges'],
                    'sectors' => $toSortedList($area['sectors']),
                    'constituencies' => $toSortedList($area['constituencies']),
                ];
            }
            usort($list, static fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: strcmp($a['name'], $b['name']));

            return $list;
        };

        $countiesPayload = [];
        $countiesCovered = 0;
        $maxCountyCount = 0;
        $topCounty = null;

        foreach ($buckets as $bucket) {
            if ($bucket['count'] > 0) {
                $countiesCovered++;
                if ($bucket['count'] > $maxCountyCount) {
                    $maxCountyCount = $bucket['count'];
                    $topCounty = ['code' => $bucket['code'], 'name' => $bucket['name'], 'count' => $bucket['count']];
                }
            }
            $bucket['sub_counties'] = $formatAreas($bucket['sub_counties']);
            $bucket['constituencies'] = $formatAreas($bucket['constituencies']);
            $bucket['sectors'] = $toSortedList($bucket['sectors']);
            $countiesPayload[] = $bucket;
        }

        $filterOptions = [
            'sectors' => DB::table('marketplace_sectors')->orderBy('name')->pluck('name')->values()->all(),
            'institutions' => DB::table('institutions')
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'kind'])
                ->map(fn ($i) => ['id' => (int) $i->id, 'name' => $i->name, 'kind' => $i->kind])
                ->values()
                ->all(),
            'cohorts' => DB::table('institution_cohorts as c')
                ->join('institutions as i', 'i.id', '=', 'c.institution_id')
                ->orderByDesc('c.starts_on')
                ->get(['c.id', 'c.name', 'c.institution_id', 'i.name as institution_name'])
                ->map(fn ($c) => [
                    'id' => (int) $c->id,
                    'name' => $c->name,
                    'institution_id' => (int) $c->institution_id,
                    'institution_name' => $c->institution_name,
                ])
                ->values()
                ->all(),
        ];

        return response()->json([
            'data' => [
                'metric' => $metric,
                'summary' => [
                    'total_matched' => $totalMatched,
                    'mapped_kenya' => $mappedKenya,
                    'unmapped' => $unmapped,
                    'counties_covered' => $countiesCovered,
                    'max_county_count' => $maxCountyCount,
                    'top_county' => $topCounty,
                    'genders' => $summaryGenders,
                    'age_ranges' => $summaryAges,
                    'sectors' => $toSortedList($summarySectors),
                    'roles' => $summaryRoles,
                ],
                'counties' => $countiesPayload,
                'filter_options' => $filterOptions,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
