<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\WorkspaceAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IncubationPromotionGeoAndGuidesTest extends TestCase
{
    use RefreshDatabase;

    public function test_affiliation_keeps_guest_role_and_cohort_venture_acceptance_promotes_to_entrepreneur(): void
    {
        Storage::fake('local');
        Notification::fake();

        DB::table('marketplace_sectors')->insertOrIgnore([
            'name' => 'Agribusiness',
        ]);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'KCA University',
            'slug' => 'kca-university',
            'kind' => 'university',
            'status' => 'active',
            'allowed_domains' => json_encode(['students.kca.ac.ke']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cohortId = DB::table('institution_cohorts')->insertGetId([
            'institution_id' => $instId,
            'name' => 'JAN-APR 2026 Cohort',
            'term_code' => 'JAN-APR',
            'starts_on' => now()->subDays(5)->toDateString(),
            'ends_on' => now()->addMonths(3)->toDateString(),
            'status' => 'open',
            'description' => 'Spring trimester cohort for university founders.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $coordinator = User::factory()->create(['role' => 'guest']);
        DB::table('institution_access')->insert([
            'institution_id' => $instId,
            'user_id' => $coordinator->id,
            'access' => 'manage',
        ]);

        $student = User::factory()->create([
            'role' => 'guest',
            'email' => 'founder1@students.kca.ac.ke',
            'location' => 'Nairobi · Ruaraka',
        ]);
        $unaffiliated = User::factory()->create(['role' => 'guest']);

        // Public single cohort detail endpoint works cleanly.
        $this->getJson("/api/v1/incubation/cohorts/{$cohortId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'JAN-APR 2026 Cohort')
            ->assertJsonPath('data.institution_name', 'KCA University')
            ->assertJsonPath('data.accepting_submissions', true);

        // Domain-matched affiliation auto-approves membership, but keeps role as 'guest'!
        $this->actingAs($student)
            ->postJson('/api/v1/workspace/applications', [
                'institution' => 'kca-university',
                'location' => 'Nairobi · Ruaraka',
                'consent' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.auto_approved', true);

        $this->assertSame('guest', $student->fresh()->role);
        $this->assertTrue(DB::table('institution_memberships')->where('user_id', $student->id)->exists());

        // Affiliated guest cannot yet list marketplace products until accepted into incubation.
        $this->actingAs($student)
            ->postJson('/api/v1/workspace/products', [
                'name' => 'Early Product',
                'description' => 'Should be blocked while still guest.',
                'price' => 500,
            ])
            ->assertForbidden();

        // Unaffiliated guest cannot submit a cohort venture.
        $this->actingAs($unaffiliated)
            ->postJson('/api/v1/workspace/ventures', [
                'cohort_id' => $cohortId,
                'name' => 'Unauthorized Venture',
                'sector' => 'Agribusiness',
                'location' => 'Nairobi · Westlands',
                'description' => 'Should fail because user is not affiliated.',
            ])
            ->assertForbidden();

        // Affiliated guest CAN view their institution's open cohorts.
        $this->actingAs($student)
            ->getJson('/api/v1/workspace/my-cohorts')
            ->assertOk()
            ->assertJsonPath('data.institution.slug', 'kca-university')
            ->assertJsonPath('data.open_cohorts_count', 1);

        // Affiliated guest CANNOT submit without an innovation proposal document (422).
        $this->actingAs($student)
            ->postJson('/api/v1/workspace/ventures', [
                'cohort_id' => $cohortId,
                'name' => 'Missing Proposal Venture',
                'sector' => 'Agribusiness',
                'location' => 'Uasin Gishu · Soy',
                'description' => 'Low-cost solar drip irrigation kits for smallholder farmers.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proposal_document');

        // Affiliated guest submits venture application WITH an innovation proposal PDF.
        $ventureId = $this->actingAs($student)
            ->post('/api/v1/workspace/ventures', [
                'cohort_id' => $cohortId,
                'name' => 'Smart Drip Kenya',
                'sector' => 'Agribusiness',
                'location' => 'Uasin Gishu · Soy',
                'description' => 'Low-cost solar drip irrigation kits for smallholder farmers.',
                'proposal_document' => UploadedFile::fake()->create('smart-drip-idea.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        // Student still remains 'guest' while pending review.
        $this->assertSame('guest', $student->fresh()->role);

        // Venture index flags has_proposal_document=true; coordinator & owner can stream it; outsider gets 403.
        $this->actingAs($coordinator)
            ->getJson('/api/v1/workspace/institutions/kca-university/reviews/ventures')
            ->assertOk()
            ->assertJsonPath('data.0.has_proposal_document', true);

        $this->actingAs($coordinator)->get("/api/v1/workspace/ventures/{$ventureId}/proposal")->assertOk();
        $this->actingAs($student)->get("/api/v1/workspace/ventures/{$ventureId}/proposal")->assertOk();
        $this->actingAs($unaffiliated)->get("/api/v1/workspace/ventures/{$ventureId}/proposal")->assertForbidden();

        // Coordinator rejects -> student remains 'guest' and can resubmit.
        $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$ventureId}", [
                'decision' => 'rejected',
                'note' => 'Please expand your market validation plan.',
                'expected_status' => 'pending',
                'review_version' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('data.promoted_to_entrepreneur', false);
        $this->assertSame('guest', $student->fresh()->role);

        // Student resubmits with updated proposal document.
        $this->actingAs($student)
            ->post("/api/v1/workspace/ventures/{$ventureId}", [
                'cohort_id' => $cohortId,
                'name' => 'Smart Drip Kenya v2',
                'sector' => 'Agribusiness',
                'location' => 'Uasin Gishu · Soy',
                'description' => 'Validated with 30 Eldoret farmers and ready for incubation.',
                'proposal_document' => UploadedFile::fake()->create('smart-drip-v2.pdf', 140, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $admin = User::factory()->create(['role' => 'admin']);

        // Coordinator accepts -> student is promoted to 'entrepreneur', incubation pathway is auto-launched, and admin + student are notified!
        $approvalResponse = $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$ventureId}", [
                'decision' => 'approved',
                'note' => 'Strong innovation proposal. Welcome to the cohort!',
                'expected_status' => 'pending',
                'review_version' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.promoted_to_entrepreneur', true)
            ->assertJsonPath('data.demoted_to_guest', false);

        $autoPathId = $approvalResponse->json('data.incubation_path_id');
        $this->assertNotNull($autoPathId);
        $this->assertDatabaseHas('incubation_paths', ['id' => $autoPathId, 'venture_id' => $ventureId]);
        $this->assertSame('entrepreneur', $student->fresh()->role);
        Notification::assertSentTo($student, WorkspaceAlert::class);
        Notification::assertSentTo($admin, WorkspaceAlert::class);

        // Approval reversal safeguard: reversing the student's ONLY approved venture cleans up the un-graduated path and demotes back to 'guest'.
        $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$ventureId}", [
                'decision' => 'rejected',
                'note' => 'Reversed after verification issue.',
                'expected_status' => 'approved',
                'review_version' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.demoted_to_guest', true);

        $this->assertSame('guest', $student->fresh()->role);
        $this->assertDatabaseMissing('incubation_paths', ['id' => $autoPathId]);

        // Re-approving restores entrepreneur + auto-launches; adding a 2nd approved venture protects entrepreneur role when 1st is later rejected.
        $this->actingAs($student->fresh())
            ->patchJson("/api/v1/workspace/ventures/{$ventureId}", [
                'cohort_id' => $cohortId,
                'name' => 'Smart Drip Kenya v3',
                'sector' => 'Agribusiness',
                'location' => 'Uasin Gishu · Soy',
                'description' => 'Existing proposal document preserved on resubmit without re-uploading.',
            ])
            ->assertOk();
        $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$ventureId}", [
                'decision' => 'approved',
                'expected_status' => 'pending',
                'review_version' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('data.promoted_to_entrepreneur', true);

        $cohortTwoId = DB::table('institution_cohorts')->insertGetId([
            'institution_id' => $instId,
            'name' => 'MAY-AUG 2026 Cohort',
            'term_code' => 'MAY-AUG',
            'starts_on' => now()->addMonths(4)->toDateString(),
            'ends_on' => now()->addMonths(8)->toDateString(),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondVentureId = $this->actingAs($student->fresh())
            ->post('/api/v1/workspace/ventures', [
                'cohort_id' => $cohortTwoId,
                'name' => 'ColdBox Kenya',
                'sector' => 'Agribusiness',
                'location' => 'Nairobi · Ruaraka',
                'description' => 'Modular cold storage units for urban fresh produce markets.',
                'proposal_document' => UploadedFile::fake()->create('coldbox.pdf', 80, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$secondVentureId}", [
                'decision' => 'approved',
                'expected_status' => 'pending',
                'review_version' => 0,
            ])
            ->assertOk();

        // Reversing first venture while second remains approved MUST keep entrepreneur role!
        $this->actingAs($coordinator)
            ->postJson("/api/v1/workspace/institutions/kca-university/reviews/ventures/{$ventureId}", [
                'decision' => 'rejected',
                'note' => 'Paused first idea to focus on second.',
                'expected_status' => 'approved',
                'review_version' => 6,
            ])
            ->assertOk()
            ->assertJsonPath('data.demoted_to_guest', false);
        $this->assertSame('entrepreneur', $student->fresh()->role);
    }

    public function test_high_school_facilitator_guide_is_never_public_and_restricted_to_active_high_school_admins(): void
    {
        config([
            'services.moodle.url' => 'https://lms.example.test',
            'services.moodle.token' => 'secret-token',
            'services.moodle.sso_secret' => 'sso-secret-key-123456',
        ]);
        Http::fake([
            'https://lms.example.test/webservice/rest/server.php*' => Http::response([['id' => 77]], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'guest']);
        $schoolAdmin = User::factory()->create(['role' => 'guest']);

        $schoolId = DB::table('institutions')->insertGetId([
            'name' => 'Alliance High School',
            'slug' => 'alliance-high',
            'kind' => 'high-school',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('institution_access')->insert([
            'institution_id' => $schoolId,
            'user_id' => $schoolAdmin->id,
            'access' => 'manage',
        ]);

        $guideId = DB::table('learning_courses')->insertGetId([
            'slug' => 'high-school-facilitator-guide',
            'title' => 'High School Facilitator Guide',
            'description' => 'Private teacher curriculum guide.',
            'level' => 'Facilitator',
            'price' => 0,
            'discount' => 0,
            'royalty_rate' => 0,
            'status' => 'approved',
            'placement' => 'institution',
            'moodle_course_id' => 901,
            'moodle_shortname' => 'YERH-SCHOOL-GUIDE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Admin cannot place the High School Guide into the public catalogue.
        $this->actingAs($admin)
            ->postJson("/api/v1/learning/authoring/{$guideId}/publish", [
                'price' => 0,
                'discount' => 0,
                'royalty_rate' => 0,
                'placements' => ['public'],
            ])
            ->assertStatus(422);

        // Publishing to institution succeeds, yet never leaks into /api/v1/learning or direct slug access.
        $this->actingAs($admin)
            ->postJson("/api/v1/learning/authoring/{$guideId}/publish", [
                'price' => 0,
                'discount' => 0,
                'royalty_rate' => 0,
                'placements' => ['institution'],
            ])
            ->assertOk();

        $this->actingAs($guest)->getJson('/api/v1/learning')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($guest)->getJson('/api/v1/learning/courses/high-school-facilitator-guide')->assertForbidden();
        $this->actingAs($guest)->postJson('/api/v1/learning/courses/high-school-facilitator-guide/enrolments')->assertForbidden();
        $this->actingAs($guest)->getJson('/api/v1/learning/moodle/launch?school_guide=1&format=json')->assertForbidden();

        // Active High School Admin launches it cleanly via ?school_guide=1.
        $this->actingAs($schoolAdmin)
            ->getJson('/api/v1/learning/moodle/launch?school_guide=1&format=json')
            ->assertOk()
            ->assertJsonStructure(['data' => ['url']]);
    }

    public function test_admin_demographics_geo_resolves_kenya_counties_subcounties_towns_and_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'location' => 'Nairobi · Westlands', 'gender' => 'male', 'age_range' => '25_34']);
        $u1 = User::factory()->create(['role' => 'entrepreneur', 'location' => 'Eldoret', 'gender' => 'female', 'age_range' => '18_24']);
        $u2 = User::factory()->create(['role' => 'guest', 'location' => 'Uasin Gishu · Soy', 'gender' => 'female', 'age_range' => '18_24']);
        $u3 = User::factory()->create(['role' => 'entrepreneur', 'location' => 'Thika', 'gender' => 'male', 'age_range' => '25_34']);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Rift Innovation Hub',
            'slug' => 'rift-hub',
            'kind' => 'hub',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ventures')->insert([
            [
                'owner_id' => $u1->id,
                'institution_id' => $instId,
                'name' => 'Eldo Greens',
                'sector' => 'Agribusiness',
                'location' => 'Eldoret',
                'description' => 'Hydroponic vegetables.',
                'status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'owner_id' => $u3->id,
                'institution_id' => $instId,
                'name' => 'Thika Cloud',
                'sector' => 'Technology',
                'location' => 'Kiambu · Thika Town',
                'description' => 'SME billing SaaS.',
                'status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Non-privileged roles (entrepreneur, guest, mentor) remain forbidden; partner and investor can view aggregated Geo data.
        $mentor = User::factory()->create(['role' => 'mentor']);
        $partner = User::factory()->create(['role' => 'partner']);
        $investor = User::factory()->create(['role' => 'investor']);
        $this->actingAs($u1)->getJson('/api/v1/workspace/demographics/geo')->assertForbidden();
        $this->actingAs($u2)->getJson('/api/v1/workspace/demographics/geo')->assertForbidden();
        $this->actingAs($mentor)->getJson('/api/v1/workspace/demographics/geo')->assertForbidden();
        $this->actingAs($partner)
            ->getJson('/api/v1/workspace/demographics/geo?metric=ventures')
            ->assertOk()
            ->assertJsonPath('data.summary.total_matched', 2);
        $this->actingAs($investor)
            ->getJson('/api/v1/workspace/demographics/geo?metric=ventures')
            ->assertOk()
            ->assertJsonPath('data.summary.total_matched', 2);

        // Admin national member view resolves legacy towns (Eldoret -> Uasin Gishu, Thika -> Kiambu) + structured locations.
        $membersGeo = $this->actingAs($admin)
            ->getJson('/api/v1/workspace/demographics/geo?metric=members')
            ->assertOk()
            ->json('data');

        $counties = collect($membersGeo['counties'])->keyBy('name');
        $this->assertSame(2, $counties['Uasin Gishu']['count']);
        $this->assertSame(1, $counties['Kiambu']['count']);
        $this->assertSame(1, $counties['Nairobi']['count']);
        $this->assertSame(3, $membersGeo['summary']['counties_covered']);
        $this->assertNotEmpty($counties['Uasin Gishu']['sub_counties']);
        $this->assertSame('Soy', $counties['Uasin Gishu']['constituencies'][0]['name']);
        $this->assertSame('Westlands', $counties['Nairobi']['constituencies'][0]['name']);

        // Filtering ventures by sector=Agribusiness & gender=female & age_range=18_24 returns only Eldo Greens in Uasin Gishu.
        $filteredVentures = $this->actingAs($admin)
            ->getJson('/api/v1/workspace/demographics/geo?metric=ventures&sector=Agribusiness&gender=female&age_range=18_24')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $filteredVentures['summary']['total_matched']);
        $this->assertSame('Uasin Gishu', $filteredVentures['summary']['top_county']['name']);
    }

    public function test_cms_media_sets_cdn_cache_headers_for_fast_hero_loading(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $uuid = $this->actingAs($admin)
            ->post('/api/v1/workspace/cms/media', [
                'file' => UploadedFile::fake()->image('hero-banner.png', 800, 450),
                'folder' => 'heroes',
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.uuid');

        $res = $this->get("/api/v1/cms/media/{$uuid}?w=1200", ['Accept' => 'image/webp,*/*'])
            ->assertOk();

        $this->assertStringContainsString('s-maxage=31536000', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=31536000', (string) $res->headers->get('CDN-Cache-Control'));
        $this->assertStringContainsString('max-age=31536000', (string) $res->headers->get('Vercel-CDN-Cache-Control'));
    }
}
