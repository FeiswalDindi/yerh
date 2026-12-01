<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CohortIntakeOpened;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class InstitutionCohortTest extends TestCase
{
    use RefreshDatabase;

    private function seedInstitution(string $slug, string $kind): array
    {
        $institutionId = DB::table('institutions')->insertGetId([
            'slug' => $slug,
            'name' => ucwords(str_replace('-', ' ', $slug)),
            'kind' => $kind,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $manager = User::factory()->create(['role' => 'guest']);
        $viewer = User::factory()->create(['role' => 'guest']);
        $founder = User::factory()->create(['role' => 'entrepreneur']);
        $founderTwo = User::factory()->create(['role' => 'entrepreneur']);

        DB::table('institution_access')->insert([
            ['institution_id' => $institutionId, 'user_id' => $manager->id, 'access' => 'manage'],
            ['institution_id' => $institutionId, 'user_id' => $viewer->id, 'access' => 'view'],
        ]);
        DB::table('institution_memberships')->insert([
            ['institution_id' => $institutionId, 'user_id' => $founder->id, 'location' => 'Nairobi', 'consented_at' => now()],
            ['institution_id' => $institutionId, 'user_id' => $founderTwo->id, 'location' => 'Eldoret', 'consented_at' => now()],
        ]);
        DB::table('marketplace_sectors')->insertOrIgnore(['name' => 'Technology']);

        return [$institutionId, $manager, $viewer, $founder, $founderTwo];
    }

    public function test_strict_cohort_enforcement_one_venture_per_cohort_capacity_and_scoping(): void
    {
        Storage::fake('local');
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        [, $uniManager, $uniViewer, $uniFounder, $uniFounderTwo] = $this->seedInstitution('kca-uni', 'university');
        [, $hubManager, , $hubFounder] = $this->seedInstitution('eldo-hub', 'hub');

        $venturePayload = fn (array $extra = []): array => [
            'name' => 'AgriSense',
            'sector' => 'Technology',
            'location' => 'Nairobi',
            'description' => 'Smart irrigation monitors for smallholder farms.',
            'proposal_document' => UploadedFile::fake()->create('proposal.pdf', 40, 'application/pdf'),
            ...$extra,
        ];
        $payload = [
            'name' => 'AgriSense',
            'sector' => 'Technology',
            'location' => 'Nairobi',
            'description' => 'Smart irrigation monitors for smallholder farms.',
        ];

        // 1. Strict mode: founder cannot submit a venture with no cohort or nonexistent cohort.
        $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload(), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // Founder's my-cohorts shows 0 open cohorts initially.
        $this->actingAs($uniFounder)->getJson('/api/v1/workspace/my-cohorts')
            ->assertOk()
            ->assertJsonPath('data.open_cohorts_count', 0)
            ->assertJsonPath('data.eligible_cohorts_count', 0);

        // 2. View-only staff cannot create cohorts; cross-institution manager cannot create in another institution.
        $cohortPayload = [
            'name' => 'JAN-APR 2027',
            'term_code' => 'jan-apr',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
            'application_opens_at' => now()->subDay()->toDateString(),
            'application_closes_at' => now()->addWeeks(2)->toDateString(),
            'capacity' => 1,
            'status' => 'upcoming',
            'description' => 'First trimester venture intake.',
        ];
        $this->actingAs($uniViewer)->postJson('/api/v1/workspace/institutions/kca-uni/cohorts', $cohortPayload)->assertForbidden();
        $this->actingAs($hubManager)->postJson('/api/v1/workspace/institutions/kca-uni/cohorts', $cohortPayload)->assertForbidden();

        // 3. Manager creates upcoming cohort -> founder still blocked because it is upcoming.
        $uniCohortId = $this->actingAs($uniManager)->postJson('/api/v1/workspace/institutions/kca-uni/cohorts', $cohortPayload)
            ->assertCreated()->json('data.id');
        $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload(['cohort_id' => $uniCohortId]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // 4. Hub manager creates open cohort in EldoHub -> KCA founder cannot submit into EldoHub's cohort!
        $hubCohortId = $this->actingAs($hubManager)->postJson('/api/v1/workspace/institutions/eldo-hub/cohorts', [
            ...$cohortPayload,
            'name' => 'MAY-AUG 2027',
            'term_code' => 'may-aug',
            'capacity' => 5,
            'status' => 'open',
        ])->assertCreated()->json('data.id');
        $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload(['cohort_id' => $hubCohortId]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // 5. KCA founder joins waitlist before KCA cohort opens, then KCA opens cohort -> waitlist & members notified ONCE.
        $this->actingAs($uniFounder)->postJson('/api/v1/incubation/cohort-waitlist', [
            'cohort_key' => 'institution-kca-uni',
            'cohort_title' => 'Kca Uni Cohort Intake',
            'institution_slug' => 'kca-uni',
            'name' => $uniFounder->name,
            'email' => $uniFounder->email,
        ])->assertCreated();

        $this->actingAs($uniManager)->patchJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}", [
            ...$cohortPayload,
            'status' => 'open',
        ])->assertOk();

        Notification::assertSentOnDemandTimes(CohortIntakeOpened::class, 1);

        // Editing the open cohort again must NOT spam duplicate CohortIntakeOpened emails.
        $this->actingAs($uniManager)->patchJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}", [
            ...$cohortPayload,
            'status' => 'open',
            'description' => 'Updated cohort description.',
        ])->assertOk();
        Notification::assertSentOnDemandTimes(CohortIntakeOpened::class, 1);

        // 6. KCA founder submits venture into open cohort -> succeeds.
        $ventureId = $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload(['cohort_id' => $uniCohortId]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.cohort_id', $uniCohortId)
            ->json('data.id');

        // 7. Second venture in SAME cohort by same founder -> blocked (1 venture per cohort).
        $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload([
            'name' => 'Second Idea',
            'cohort_id' => $uniCohortId,
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // 8. Capacity is 1 -> second founder is blocked while first venture is pending/approved.
        $this->actingAs($uniFounderTwo)->post('/api/v1/workspace/ventures', $venturePayload([
            'name' => 'Other Founder Venture',
            'cohort_id' => $uniCohortId,
        ]), ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // 9. Cannot delete cohort that has ventures (409) and cannot shrink capacity below active ventures (422).
        $this->actingAs($uniManager)->deleteJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}")
            ->assertConflict();
        $this->actingAs($uniManager)->patchJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}", [
            ...$cohortPayload,
            'capacity' => 2,
            'status' => 'open',
        ])->assertOk();
        $this->actingAs($uniFounderTwo)->post('/api/v1/workspace/ventures', $venturePayload([
            'name' => 'Other Founder Venture',
            'cohort_id' => $uniCohortId,
        ]), ['Accept' => 'application/json'])->assertCreated();
        $this->actingAs($uniManager)->patchJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}", [
            ...$cohortPayload,
            'capacity' => 1,
            'status' => 'open',
        ])->assertUnprocessable()->assertJsonValidationErrors('capacity');

        // 10. Deleting an empty cohort works cleanly.
        $emptyCohortId = $this->actingAs($uniManager)->postJson('/api/v1/workspace/institutions/kca-uni/cohorts', [
            ...$cohortPayload,
            'name' => 'SEPT-DEC 2027',
            'term_code' => 'sept-dec',
            'capacity' => null,
            'status' => 'upcoming',
        ])->assertCreated()->json('data.id');
        $this->actingAs($uniManager)->deleteJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$emptyCohortId}")
            ->assertOk();

        // 11. Founder CAN submit a second venture when a DIFFERENT cohort opens.
        $secondCohortId = $this->actingAs($uniManager)->postJson('/api/v1/workspace/institutions/kca-uni/cohorts', [
            ...$cohortPayload,
            'name' => 'MAY-AUG 2027',
            'term_code' => 'may-aug',
            'capacity' => 10,
            'status' => 'open',
        ])->assertCreated()->json('data.id');
        $this->actingAs($uniFounder)->post('/api/v1/workspace/ventures', $venturePayload([
            'name' => 'Next Term Venture',
            'cohort_id' => $secondCohortId,
        ]), ['Accept' => 'application/json'])->assertCreated();

        // 12. Rejected venture can be resubmitted in open/in_progress cohort, but blocked if cohort completed unless switched to open cohort.
        $this->actingAs($uniManager)->postJson("/api/v1/workspace/institutions/kca-uni/reviews/ventures/{$ventureId}", [
            'decision' => 'rejected',
            'note' => 'Refine financial plan.',
            'review_version' => 0,
        ])->assertOk();
        $this->actingAs($uniManager)->patchJson("/api/v1/workspace/institutions/kca-uni/cohorts/{$uniCohortId}", [
            ...$cohortPayload,
            'capacity' => 2,
            'status' => 'completed',
        ])->assertOk();
        $this->actingAs($uniFounder)->patchJson("/api/v1/workspace/ventures/{$ventureId}", [
            ...$payload,
            'description' => 'Refined financial model and field trials.',
        ])->assertUnprocessable()->assertJsonValidationErrors('cohort_id');

        // 13. Admin & Institution filtering by cohort_id works cleanly, and public endpoint lists open/upcoming cohorts.
        $this->actingAs($admin)->getJson("/api/v1/workspace/ventures?cohort_id={$uniCohortId}")
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.cohort_name', 'JAN-APR 2027');
        $this->actingAs($admin)->getJson('/api/v1/workspace/cohorts')
            ->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/incubation/cohorts')
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_moodle_incubation_assignment_syncs_both_venture_and_cohort_groups(): void
    {
        Notification::fake();
        config([
            'moodle.site_url' => 'https://learn.example.test',
            'moodle.token' => 'test-token',
            'moodle.sso_secret' => 'test-secret',
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $mentor = User::factory()->create(['role' => 'mentor', 'moodle_user_id' => 502]);
        [, $manager, , $founder] = $this->seedInstitution('moodle-hub', 'hub');
        $founder->forceFill(['moodle_user_id' => 501])->save();

        DB::table('learning_courses')->insert([
            'slug' => 'incubation-core',
            'title' => 'Incubation Core',
            'description' => 'Moodle incubation classroom.',
            'level' => 'Intermediate',
            'price' => 0,
            'discount' => 0,
            'status' => 'published',
            'placement' => 'incubation',
            'moodle_course_id' => 77,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cohortId = $this->actingAs($manager)->postJson('/api/v1/workspace/institutions/moodle-hub/cohorts', [
            'name' => 'SEPT-DEC 2027',
            'term_code' => 'sept-dec',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
            'status' => 'open',
        ])->assertCreated()->json('data.id');

        Storage::fake('local');
        $ventureId = $this->actingAs($founder)->post('/api/v1/workspace/ventures', [
            'name' => 'Solar Coldchain',
            'sector' => 'Technology',
            'location' => 'Eldoret',
            'description' => 'Off-grid solar cold rooms for horticulture farmers.',
            'cohort_id' => $cohortId,
            'proposal_document' => UploadedFile::fake()->create('solar-coldchain.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        // Approving a cohort venture automatically launches its incubation pathway!
        $pathId = $this->actingAs($manager)->postJson("/api/v1/workspace/institutions/moodle-hub/reviews/ventures/{$ventureId}", [
            'decision' => 'approved',
            'review_version' => 0,
        ])->assertOk()->json('data.incubation_path_id');
        $this->assertNotNull($pathId);

        $createdGroups = [];
        Http::fake(function ($request) use (&$createdGroups) {
            $fn = $request['wsfunction'] ?? '';
            if ($fn === 'core_group_get_course_groups') {
                return Http::response([], 200);
            }
            if ($fn === 'core_group_create_groups') {
                $idNumber = $request['groups'][0]['idnumber'] ?? '';
                $createdGroups[] = $idNumber;

                return Http::response([['id' => count($createdGroups) === 1 ? 901 : 902]], 200);
            }

            return Http::response([], 200);
        });

        $this->actingAs($admin)->postJson("/api/v1/workspace/incubation/{$pathId}/mentor", [
            'mentor_id' => $mentor->id,
        ])->assertOk();

        $this->assertSame(["yerh_path_{$pathId}", "yerh_cohort_{$cohortId}"], $createdGroups);
        $this->assertSame(902, (int) DB::table('institution_cohorts')->where('id', $cohortId)->value('moodle_group_id'));
    }
}
