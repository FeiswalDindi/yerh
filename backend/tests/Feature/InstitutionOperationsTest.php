<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CommunicationEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class InstitutionOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewers_see_their_institution_and_cannot_review_an_old_version_or_a_platform_hold(): void
    {
        Storage::fake('local');
        Notification::fake();
        [$manager, $viewer, $member] = $this->institution('demo-university', 'university');
        [$hubManager, , $hubMember] = $this->institution('demo-hub', 'hub');
        $platformAdmin = User::factory()->create(['role' => 'admin']);
        $ventureData = [
            'name' => 'New venture', 'sector' => 'Agribusiness', 'location' => 'Nairobi',
            'description' => 'This venture sells locally grown produce.',
        ];
        config(['yerh.mail_notifications' => false]);
        $uniCohort = $this->actingAs($manager)->postJson('/api/v1/workspace/institutions/demo-university/cohorts', [
            'name' => 'JAN-APR 2027', 'term_code' => 'jan-apr',
            'starts_on' => now()->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString(),
            'status' => 'open',
        ])->assertCreated()->json('data.id');
        $hubCohort = $this->actingAs($hubManager)->postJson('/api/v1/workspace/institutions/demo-hub/cohorts', [
            'name' => 'MAY-AUG 2027', 'term_code' => 'may-aug',
            'starts_on' => now()->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString(),
            'status' => 'open',
        ])->assertCreated()->json('data.id');
        $venture = $this->actingAs($member)->post('/api/v1/workspace/ventures', [
            ...$ventureData,
            'cohort_id' => $uniCohort,
            'proposal_document' => UploadedFile::fake()->create('uni-proposal.pdf', 40, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $hubVenture = $this->actingAs($hubMember)->post('/api/v1/workspace/ventures', [
            ...$ventureData,
            'cohort_id' => $hubCohort,
            'proposal_document' => UploadedFile::fake()->create('hub-proposal.pdf', 40, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $base = '/api/v1/workspace/institutions/demo-university/reviews';
        $decision = ['decision' => 'approved', 'review_version' => 0];
        $this->actingAs($viewer)->getJson($base.'/ventures')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($base.'/ventures/'.$venture, $decision)->assertForbidden();
        $this->actingAs($hubManager)->getJson($base.'/ventures')->assertForbidden();
        $this->postJson('/api/v1/workspace/institutions/demo-hub/reviews/ventures/'.$hubVenture, $decision)->assertOk();
        $this->actingAs($manager)->postJson($base.'/ventures/'.$hubVenture, $decision)->assertNotFound();
        $this->postJson($base.'/ventures/'.$venture, $decision)->assertOk();
        $this->actingAs($platformAdmin)->getJson('/api/v1/workspace/ventures?exceptions=1')
            ->assertOk()->assertJsonCount(0, 'data');

        $listing = ['venture_id' => $venture, 'name' => 'Basket', 'description' => 'A basket of local produce.', 'price' => 100];
        $product = $this->actingAs($member)->postJson('/api/v1/workspace/products', $listing)
            ->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/workspace/products/'.$product, [...$listing, 'price' => 200])->assertOk();
        $this->actingAs($manager)->postJson($base.'/products/'.$product, $decision)->assertConflict();
        $this->postJson($base.'/products/'.$product, [...$decision, 'review_version' => 1])->assertOk();
        $this->actingAs($platformAdmin)->postJson('/api/v1/workspace/products/'.$product.'/review/listing', [
            'expected_status' => 'approved', 'decision' => 'rejected', 'note' => 'Policy violation', 'platform_hold' => true,
        ])->assertOk();
        $this->actingAs($manager)->postJson($base.'/products/'.$product, [
            ...$decision, 'expected_status' => 'rejected', 'review_version' => 3,
        ])->assertConflict();
        $this->actingAs($member)->patchJson('/api/v1/workspace/products/'.$product, $listing)->assertConflict();

        DB::table('institution_access')->where('user_id', $manager->id)->delete();
        $this->actingAs($manager)->getJson($base.'/products')->assertForbidden();
        $this->actingAs($platformAdmin)->getJson('/api/v1/workspace/ventures?exceptions=1')
            ->assertOk()->assertJsonPath('data.0.id', $venture);
    }

    public function test_institution_email_studio_is_strictly_scoped_to_university_and_hub_members(): void
    {
        Notification::fake();
        [$manager, $viewer, $member] = $this->institution('demo-university', 'university');
        [$hubManager, , $hubMember] = $this->institution('demo-hub', 'hub');
        $outsider = User::factory()->create(['role' => 'guest']);

        $schoolId = DB::table('institutions')->insertGetId([
            'name' => 'Demo High', 'slug' => 'demo-high', 'kind' => 'high-school', 'status' => 'active',
        ]);
        $schoolAdmin = User::factory()->create(['role' => 'guest']);
        DB::table('institution_access')->insert([
            'institution_id' => $schoolId, 'user_id' => $schoolAdmin->id, 'access' => 'manage',
        ]);

        $base = '/api/v1/workspace/institutions/demo-university/communications';
        $hubBase = '/api/v1/workspace/institutions/demo-hub/communications';

        // View-only staff, cross-institution managers, and high schools are blocked.
        $this->actingAs($viewer)->getJson($base.'/audience')->assertForbidden();
        $this->actingAs($hubManager)->getJson($base.'/audience')->assertForbidden();
        $this->actingAs($schoolAdmin)->getJson('/api/v1/workspace/institutions/demo-high/communications/audience')->assertNotFound();

        // University manager sees ONLY their own institution's members.
        $this->actingAs($manager)->getJson($base.'/audience')
            ->assertOk()
            ->assertJsonPath('data.total_users', 1)
            ->assertJsonCount(1, 'data.users')
            ->assertJsonPath('data.users.0.id', $member->id);

        // Cannot broadcast to users outside their institution (422).
        $this->actingAs($manager)->postJson($base.'/broadcast', [
            'subject' => 'Welcome',
            'body' => 'See you on campus.',
            'channel' => 'both',
            'selection_mode' => 'selected',
            'user_ids' => [$member->id, $hubMember->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('user_ids');

        $this->actingAs($manager)->postJson($base.'/broadcast', [
            'subject' => 'Welcome',
            'body' => 'See you on campus.',
            'channel' => 'both',
            'selection_mode' => 'selected',
            'user_ids' => [$outsider->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('user_ids');

        // Institution manager can create/edit/delete their own templates, but CANNOT edit/delete shared starter templates.
        $templates = $this->actingAs($manager)->getJson($base.'/templates')->assertOk()->json('data');
        $starterId = $templates[0]['id'];
        $this->actingAs($manager)->patchJson($base."/templates/{$starterId}", [
            'name' => 'Hijacked Starter', 'category' => 'general', 'subject' => 'Hi', 'body' => 'Body text',
        ])->assertForbidden();
        $this->actingAs($manager)->deleteJson($base."/templates/{$starterId}")->assertForbidden();

        $ownTemplateId = $this->actingAs($manager)->postJson($base.'/templates', [
            'name' => 'KCA Cohort Welcome',
            'category' => 'incubation',
            'subject' => 'Welcome to {{institution}}, {{first_name}}',
            'body' => 'Orientation starts Monday at the innovation centre.',
            'action_label' => 'Open Portal',
            'action_url' => '/dashboard',
        ])->assertCreated()->json('data.id');

        // Another institution cannot edit or use this institution's private template.
        $this->actingAs($hubManager)->patchJson($hubBase."/templates/{$ownTemplateId}", [
            'name' => 'Cross Edit', 'category' => 'general', 'subject' => 'Hi', 'body' => 'Cross',
        ])->assertForbidden();

        // Broadcast to institution members succeeds and stays isolated from other institutions.
        $dispatchId = $this->actingAs($manager)->postJson($base.'/broadcast', [
            'subject' => 'Welcome {{first_name}}',
            'body' => 'See you on campus at {{institution}}.',
            'channel' => 'both',
            'selection_mode' => 'selected',
            'user_ids' => [$member->id],
            'template_id' => $ownTemplateId,
        ])->assertCreated()
            ->assertJsonPath('data.recipient_count', 1)
            ->assertJsonPath('data.sent_count', 1)
            ->json('data.dispatch_id');

        Notification::assertSentToTimes($member, CommunicationEmail::class, 1);
        Notification::assertNotSentTo($hubMember, CommunicationEmail::class);
        Notification::assertNotSentTo($outsider, CommunicationEmail::class);

        // History & dispatch detail are strictly isolated per institution.
        $this->actingAs($manager)->getJson($base.'/history')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($manager)->getJson($base."/history/{$dispatchId}")->assertOk()->assertJsonCount(1, 'data.recipients');
        $this->actingAs($hubManager)->getJson($hubBase.'/history')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($hubManager)->getJson($hubBase."/history/{$dispatchId}")->assertNotFound();

        // Manager can delete their own institution template.
        $this->actingAs($manager)->deleteJson($base."/templates/{$ownTemplateId}")->assertOk();
    }

    private function institution(string $slug, string $kind): array
    {
        $id = DB::table('institutions')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'kind' => $kind, 'status' => 'active',
        ]);
        $manager = User::factory()->create(['role' => 'school_admin']);
        $viewer = User::factory()->create(['role' => 'school_admin']);
        $member = User::factory()->create(['role' => 'entrepreneur']);
        DB::table('institution_access')->insert([
            ['institution_id' => $id, 'user_id' => $manager->id, 'access' => 'manage'],
            ['institution_id' => $id, 'user_id' => $viewer->id, 'access' => 'view'],
        ]);
        DB::table('institution_memberships')->insert([
            'institution_id' => $id, 'user_id' => $member->id, 'location' => 'Nairobi', 'consented_at' => now(),
        ]);

        return [$manager, $viewer, $member];
    }
}
