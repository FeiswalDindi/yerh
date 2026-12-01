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

class SecurityAndRoleLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_placements_enforce_access_control_multiselect_and_institution_scoping(): void
    {
        config([
            'services.moodle.url' => 'https://lms.example.test',
            'services.moodle.token' => 'moodle-secret',
        ]);

        Http::fake([
            'https://lms.example.test/webservice/rest/server.php*' => function ($request) {
                $fn = $request['wsfunction'] ?? '';
                if ($fn === 'core_course_get_courses_by_field') {
                    return Http::response([
                        'courses' => [
                            ['id' => 1, 'fullname' => 'YERH LMS', 'shortname' => 'site', 'format' => 'site'],
                            [
                                'id' => 201,
                                'fullname' => 'University Venture Lab',
                                'shortname' => 'UVL',
                                'categoryid' => 7,
                                'categoryname' => 'University Entrepreneurship',
                                'summary' => '<p>Lab modules</p>',
                                'visible' => 1,
                            ],
                        ],
                    ], 200);
                }
                if ($fn === 'core_course_get_contents') {
                    return Http::response([], 200);
                }
                if ($fn === 'core_user_get_users_by_field') {
                    return Http::response([['id' => 99]], 200);
                }

                return Http::response([], 200);
            },
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'guest']);
        $instA = DB::table('institutions')->insertGetId([
            'name' => 'Alpha University',
            'slug' => 'alpha-uni',
            'kind' => 'university',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $instB = DB::table('institutions')->insertGetId([
            'name' => 'Beta Hub',
            'slug' => 'beta-hub',
            'kind' => 'hub',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $memberA = User::factory()->create(['role' => 'entrepreneur']);
        DB::table('institution_memberships')->insert([
            'user_id' => $memberA->id,
            'institution_id' => $instA,
            'location' => 'Nairobi',
            'consented_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $memberB = User::factory()->create(['role' => 'entrepreneur']);
        DB::table('institution_memberships')->insert([
            'user_id' => $memberB->id,
            'institution_id' => $instB,
            'location' => 'Eldoret',
            'consented_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Sync Moodle course & category name.
        $this->actingAs($admin)->postJson('/api/v1/learning/moodle/sync')->assertOk();
        $course = DB::table('learning_courses')->where('moodle_course_id', 201)->first();
        $this->assertNotNull($course);
        $this->assertSame('University Entrepreneurship', $course->moodle_category_name);

        // Publish to incubation only -> direct slug bypass is blocked for guest & unaffiliated learners.
        $this->actingAs($admin)
            ->postJson('/api/v1/learning/authoring/'.$course->id.'/publish', [
                'price' => 0,
                'discount' => 0,
                'royalty_rate' => 0,
                'placements' => ['incubation'],
            ])
            ->assertOk();

        $this->actingAs($guest)->getJson('/api/v1/learning')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($guest)->getJson('/api/v1/learning/courses/'.$course->slug)->assertForbidden();
        $this->actingAs($guest)->postJson('/api/v1/learning/courses/'.$course->slug.'/enrolments')->assertForbidden();

        // Scope course to instA under 'institution' placement -> memberA sees & enrols, memberB and guest get 403.
        DB::table('learning_courses')->where('id', $course->id)->update(['institution_id' => $instA]);
        $this->actingAs($admin)
            ->postJson('/api/v1/learning/authoring/'.$course->id.'/publish', [
                'price' => 0,
                'discount' => 0,
                'royalty_rate' => 0,
                'placements' => ['institution'],
            ])
            ->assertOk();

        $this->actingAs($guest)->getJson('/api/v1/learning')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($memberB)->getJson('/api/v1/learning')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($memberB)->getJson('/api/v1/learning/courses/'.$course->slug)->assertForbidden();
        $this->actingAs($memberB)->postJson('/api/v1/learning/courses/'.$course->slug.'/enrolments')->assertForbidden();

        $this->actingAs($memberA)->getJson('/api/v1/learning')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($memberA)->getJson('/api/v1/learning/courses/'.$course->slug)->assertOk();
        $this->actingAs($memberA)->postJson('/api/v1/learning/courses/'.$course->slug.'/enrolments')->assertOk();

        // Multiselect publish to both public and incubation -> visible publicly and returns both placements.
        $this->actingAs($admin)
            ->postJson('/api/v1/learning/authoring/'.$course->id.'/publish', [
                'price' => 0,
                'discount' => 0,
                'royalty_rate' => 0,
                'placements' => ['public', 'incubation'],
            ])
            ->assertOk()
            ->assertJsonPath('data.placements', ['public', 'incubation']);

        auth()->logout();
        $this->getJson('/api/v1/learning')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.moodle_category_name', 'University Entrepreneurship')
            ->assertJsonPath('data.0.placements', ['public', 'incubation']);
    }

    public function test_careers_prevents_duplicates_account_takeover_and_uses_signed_role_invitations(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $victimGuest = User::factory()->create(['role' => 'guest', 'email' => 'victim@example.test']);
        $otherGuest = User::factory()->create(['role' => 'guest', 'email' => 'other@example.test']);

        // Unauthenticated submission using an existing guest's email.
        auth()->logout();
        $appId = $this->postJson('/api/v1/careers/apply', [
            'track' => 'mentorship',
            'applicant_name' => 'Victim Applicant',
            'applicant_email' => 'victim@example.test',
            'applicant_phone' => '+254700111222',
            'message' => 'Applying as a mentor while signed out.',
        ])->assertCreated()->json('data.id');

        // Duplicate pending submission for same track + email is rejected.
        $this->postJson('/api/v1/careers/apply', [
            'track' => 'mentorship',
            'applicant_name' => 'Victim Duplicate',
            'applicant_email' => 'VICTIM@example.test',
            'applicant_phone' => '+254700111222',
            'message' => 'Spamming duplicate application.',
        ])->assertStatus(422);

        // Queue flags requires_invite=true and can_promote=false for unauthenticated submission.
        $queue = $this->actingAs($admin)->getJson('/api/v1/workspace/career-applications')->assertOk()->json('data');
        $row = collect($queue)->firstWhere('id', $appId);
        $this->assertFalse($row['can_promote']);
        $this->assertTrue($row['requires_invite']);

        // Approving does NOT silently flip victimGuest's role; it issues a signed role invitation instead.
        $review = $this->actingAs($admin)
            ->postJson("/api/v1/workspace/career-applications/{$appId}/review", [
                'decision' => 'approved',
                'promote_account' => true,
            ])
            ->assertOk()
            ->json('data');

        $this->assertNull($review['promoted_role']);
        $this->assertTrue($review['invitation_sent']);
        $this->assertSame('guest', $victimGuest->fresh()->role);

        // Extract raw invite token by creating a controlled check via DB + preview/accept flow.
        $inviteRow = DB::table('role_invitations')->where('career_application_id', $appId)->first();
        $this->assertNotNull($inviteRow);
        $this->assertSame('mentor', $inviteRow->role);
        $this->assertSame('victim@example.test', $inviteRow->email);

        // Replace token_hash with a known raw token to exercise preview & accept endpoints end-to-end.
        $rawToken = str_repeat('a', 64);
        DB::table('role_invitations')->where('id', $inviteRow->id)->update([
            'token_hash' => hash('sha256', $rawToken),
        ]);

        // Public preview succeeds without leaking email/account enumeration.
        $this->getJson("/api/v1/identity/role-invitations/preview/{$rawToken}")
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.role', 'mentor')
            ->assertJsonMissingPath('data.email');

        // Another user cannot accept victim's role invitation.
        $this->actingAs($otherGuest)
            ->postJson("/api/v1/identity/role-invitations/{$rawToken}/accept", [])
            ->assertForbidden();

        // Matching verified guest accepts -> becomes mentor!
        $this->actingAs($victimGuest)
            ->postJson("/api/v1/identity/role-invitations/{$rawToken}/accept", [])
            ->assertOk()
            ->assertJsonPath('data.role', 'mentor');
        $this->assertSame('mentor', $victimGuest->fresh()->role);

        // Token cannot be replayed.
        $this->actingAs($victimGuest)
            ->postJson("/api/v1/identity/role-invitations/{$rawToken}/accept", [])
            ->assertStatus(409);

        // Brand-new unauthenticated partner applicant receives invite and creates account on accept.
        auth()->logout();
        $partnerAppId = $this->postJson('/api/v1/careers/apply', [
            'track' => 'partnership',
            'applicant_name' => 'New Partner Org',
            'applicant_email' => 'newpartner@example.test',
            'applicant_phone' => '+254733444555',
            'message' => 'We run regional innovation workshops.',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/workspace/career-applications/{$partnerAppId}/review", [
                'decision' => 'approved',
                'promote_account' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.invitation_sent', true);

        $partnerToken = str_repeat('b', 64);
        DB::table('role_invitations')->where('career_application_id', $partnerAppId)->update([
            'token_hash' => hash('sha256', $partnerToken),
        ]);

        auth()->logout();
        $this->postJson("/api/v1/identity/role-invitations/{$partnerToken}/accept", [
            'name' => 'New Partner Rep',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'location' => 'Nairobi',
        ])->assertOk()->assertJsonPath('data.role', 'partner');

        $createdPartner = User::where('email', 'newpartner@example.test')->first();
        $this->assertNotNull($createdPartner);
        $this->assertSame('partner', $createdPartner->role);
        $this->assertNotNull($createdPartner->email_verified_at);

        // Pending affiliation conflict blocks direct promotion even when authenticated.
        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Conflict Uni',
            'slug' => 'conflict-uni',
            'kind' => 'university',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pendingGuest = User::factory()->create(['role' => 'guest']);
        DB::table('affiliation_applications')->insert([
            'user_id' => $pendingGuest->id,
            'institution_id' => $instId,
            'status' => 'pending',
            'location' => 'Kisumu',
            'details' => 'Student ID 123',
            'consented_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $conflictAppId = $this->actingAs($pendingGuest)->postJson('/api/v1/careers/apply', [
            'track' => 'investor',
            'applicant_name' => $pendingGuest->name,
            'applicant_email' => $pendingGuest->email,
            'applicant_phone' => '+254799888777',
            'message' => 'Investor interest while affiliation is pending.',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/workspace/career-applications/{$conflictAppId}/review", [
                'decision' => 'approved',
                'promote_account' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.promoted_role', null)
            ->assertJsonPath('data.invitation_sent', true);
        $this->assertSame('guest', $pendingGuest->fresh()->role);
    }

    public function test_mentor_demotion_detaches_active_pathways_and_unenrols_moodle(): void
    {
        Notification::fake();

        config([
            'services.moodle.url' => 'https://lms.example.test',
            'services.moodle.token' => 'moodle-secret',
        ]);

        $calledFunctions = [];
        Http::fake([
            'https://lms.example.test/webservice/rest/server.php*' => function ($request) use (&$calledFunctions) {
                $calledFunctions[] = $request['wsfunction'] ?? '';

                return Http::response([], 200);
            },
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $mentor = User::factory()->create(['role' => 'mentor', 'moodle_user_id' => 55]);
        $founder = User::factory()->create(['role' => 'entrepreneur']);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Mentor Test Uni',
            'slug' => 'mentor-test-uni',
            'kind' => 'university',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activeVentureId = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id,
            'institution_id' => $instId,
            'name' => 'Active Farm Tech',
            'sector' => 'Agribusiness',
            'location' => 'Nakuru',
            'description' => 'Smart irrigation sensors.',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $gradVentureId = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id,
            'institution_id' => $instId,
            'name' => 'Graduated Solar',
            'sector' => 'Clean Energy',
            'location' => 'Eldoret',
            'description' => 'Solar dryers.',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activePathId = DB::table('incubation_paths')->insertGetId([
            'venture_id' => $activeVentureId,
            'mentor_id' => $mentor->id,
            'moodle_course_id' => 301,
            'moodle_group_id' => 88,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $gradPathId = DB::table('incubation_paths')->insertGetId([
            'venture_id' => $gradVentureId,
            'mentor_id' => $mentor->id,
            'moodle_course_id' => 301,
            'moodle_group_id' => 89,
            'graduated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mentor list reports active_pathways_count = 1 (excluding graduated).
        $mentors = $this->actingAs($admin)->getJson('/api/v1/workspace/mentors')->assertOk()->json('data');
        $mentorEntry = collect($mentors)->firstWhere('id', $mentor->id);
        $this->assertSame(1, $mentorEntry['active_pathways_count']);

        // Admin demotes mentor back to guest -> detaches active pathway, keeps graduated history, unenrols Moodle.
        $this->actingAs($admin)
            ->patchJson('/api/v1/workspace/users/'.$mentor->id, [
                'role' => 'guest',
                'suspended' => false,
            ])
            ->assertOk();

        $this->assertSame('guest', $mentor->fresh()->role);
        $this->assertNull(DB::table('incubation_paths')->where('id', $activePathId)->value('mentor_id'));
        $this->assertSame($mentor->id, (int) DB::table('incubation_paths')->where('id', $gradPathId)->value('mentor_id'));
        $this->assertContains('core_group_delete_group_members', $calledFunctions);
        $this->assertContains('enrol_manual_unenrol_users', $calledFunctions);
        Notification::assertSentTo($admin, WorkspaceAlert::class);
    }

    public function test_partner_media_quota_and_royalty_payout_ledger(): void
    {
        Storage::fake('public');
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $partner = User::factory()->create(['role' => 'partner']);
        $learner = User::factory()->create(['role' => 'guest']);

        // Fill partner media quota to 30 files, then verify 31st upload is blocked with 422.
        $mediaRows = [];
        for ($i = 1; $i <= 30; $i++) {
            $mediaRows[] = [
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'disk' => 'local',
                'path' => "cms-media/file-{$i}.png",
                'original_name' => "file-{$i}.png",
                'mime_type' => 'image/png',
                'size_bytes' => 1024,
                'alt_text' => '',
                'folder' => 'events',
                'in_site_library' => false,
                'uploaded_by' => $partner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('cms_media')->insert($mediaRows);

        $this->actingAs($partner)
            ->post('/api/v1/workspace/cms/media', [
                'file' => UploadedFile::fake()->image('over-quota.png', 100, 100),
                'folder' => 'events',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Partner royalty accrual and payout settlement ledger.
        $courseId = DB::table('learning_courses')->insertGetId([
            'slug' => 'partner-masterclass',
            'title' => 'Partner Masterclass',
            'description' => 'Sponsored masterclass',
            'level' => 'Intermediate',
            'price' => 4000,
            'discount' => 0,
            'royalty_rate' => 25,
            'author_id' => $partner->id,
            'status' => 'published',
            'placement' => 'public',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('learning_enrolments')->insert([
            'course_id' => $courseId,
            'learner_id' => $learner->id,
            'payment_status' => 'confirmed',
            'payment_reference' => 'MPESA-123',
            'price_paid' => 4000,
            'royalty_rate' => 25,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Accrued royalty = 25% of 4000 = 1000.
        $summary = $this->actingAs($partner)->getJson('/api/v1/workspace/summary')->assertOk()->json('data');
        $this->assertEquals(1000.0, (float) $summary['metrics']['accruedRoyalties']);

        // Admin records a partial payout of KES 600.
        $this->actingAs($admin)
            ->postJson('/api/v1/learning/royalty-payouts', [
                'author_id' => $partner->id,
                'amount' => 600,
                'reference' => 'MPESA-PAYOUT-001',
                'notes' => 'Q4 settlement batch',
            ])
            ->assertCreated();

        Notification::assertSentTo($partner, WorkspaceAlert::class);

        // Partner sees paid_royalties=600 and unpaid_balance=400.
        $earnings = $this->actingAs($partner)->getJson('/api/v1/learning/authoring')->assertOk()->json('data');
        $this->assertEquals(1000.0, (float) $earnings['earnings_summary']['accrued_royalties']);
        $this->assertEquals(600.0, (float) $earnings['earnings_summary']['paid_royalties']);
        $this->assertEquals(400.0, (float) $earnings['earnings_summary']['unpaid_balance']);
        $this->assertCount(1, $earnings['payouts']);

        // Over-paying beyond remaining unpaid balance (400) returns 422.
        $this->actingAs($admin)
            ->postJson('/api/v1/learning/royalty-payouts', [
                'author_id' => $partner->id,
                'amount' => 500,
                'reference' => 'MPESA-OVERPAY',
            ])
            ->assertStatus(422);
    }

    public function test_investor_deal_flow_funding_interest_and_admin_review(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $investor = User::factory()->create(['role' => 'investor']);
        $founder = User::factory()->create(['role' => 'entrepreneur', 'email' => 'private-founder@example.test']);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Deal Flow University',
            'slug' => 'deal-flow-uni',
            'kind' => 'university',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $approvedId = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id,
            'institution_id' => $instId,
            'name' => 'GreenCold Logistics',
            'sector' => 'Agribusiness',
            'location' => 'Eldoret',
            'description' => 'Solar-powered cold storage pods for smallholder farmers.',
            'status' => 'approved',
            'platform_hold' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ventures')->insert([
            'owner_id' => $founder->id,
            'institution_id' => $instId,
            'name' => 'Unapproved Draft',
            'sector' => 'Tech',
            'location' => 'Nairobi',
            'description' => 'Should not appear in deal flow.',
            'status' => 'pending',
            'platform_hold' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('incubation_paths')->insert([
            'venture_id' => $approvedId,
            'graduated_at' => now(),
            'moodle_progress' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Investor summary metrics work.
        $this->actingAs($investor)
            ->getJson('/api/v1/workspace/summary')
            ->assertOk()
            ->assertJsonPath('data.metrics.curatedVentures', 1)
            ->assertJsonPath('data.metrics.graduatedVentures', 1)
            ->assertJsonPath('data.metrics.myInterests', 0);

        // Deal-flow returns only approved non-held ventures and never exposes founder email.
        $dealFlow = $this->actingAs($investor)
            ->getJson('/api/v1/workspace/investor/deal-flow')
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $dealFlow);
        $this->assertSame('GreenCold Logistics', $dealFlow[0]['name']);
        $this->assertArrayNotHasKey('owner_email', $dealFlow[0]);
        $this->assertStringNotContainsString('private-founder@example.test', json_encode($dealFlow));

        // Investor expresses funding interest -> 201 + Admin notified.
        $interestId = $this->actingAs($investor)
            ->postJson('/api/v1/workspace/investor/interest', [
                'venture_id' => $approvedId,
                'interest_type' => 'funding',
                'ticket_range' => 'KES 1M - 3M',
                'message' => 'Interested in co-investing in the Eldoret cold-storage expansion.',
            ])
            ->assertCreated()
            ->json('data.id');
        Notification::assertSentTo($admin, WorkspaceAlert::class);

        // Duplicate active interest for same venture is blocked with 422.
        $this->actingAs($investor)
            ->postJson('/api/v1/workspace/investor/interest', [
                'venture_id' => $approvedId,
                'interest_type' => 'grant',
                'message' => 'Duplicate request.',
            ])
            ->assertStatus(422);

        // Admin reviews and marks interest as connected -> notifies investor.
        $this->actingAs($admin)
            ->getJson('/api/v1/workspace/investor/interests')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->patchJson("/api/v1/workspace/investor/interests/{$interestId}", [
                'status' => 'connected',
                'admin_notes' => 'Introduction call scheduled with venture coordinator.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'connected');

        Notification::assertSentTo($investor, WorkspaceAlert::class);

        // Admin can also demote investor safely back to guest.
        $this->actingAs($admin)
            ->patchJson('/api/v1/workspace/users/'.$investor->id, [
                'role' => 'guest',
                'suspended' => false,
            ])
            ->assertOk();
        $this->assertSame('guest', $investor->fresh()->role);
    }
}
