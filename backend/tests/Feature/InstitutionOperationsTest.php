<?php

namespace Tests\Feature;

use App\Jobs\DeliverInstitutionEmail;
use App\Models\User;
use App\Notifications\CommunicationEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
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

    public function test_email_audience_and_history_are_scoped_and_queued_delivery_rechecks_membership(): void
    {
        Bus::fake([DeliverInstitutionEmail::class]);
        Notification::fake();
        [$manager, $viewer, $member] = $this->institution('demo-university', 'university');
        [$hubManager, , $hubMember] = $this->institution('demo-hub', 'hub');
        $path = '/api/v1/workspace/institutions/demo-university/emails';
        $message = ['subject' => 'Welcome', 'body' => 'See you on campus.', 'user_ids' => [$member->id]];
        $this->actingAs($viewer)->getJson($path)->assertForbidden();
        $this->postJson($path, $message)->assertForbidden();
        $this->actingAs($manager)->getJson($path)->assertOk()->assertJsonCount(1, 'data.members')
            ->assertJsonPath('data.members.0.id', $member->id);
        $this->postJson($path, [...$message, 'user_ids' => [$member->id, $hubMember->id]])->assertUnprocessable();
        $this->postJson($path, $message)->assertAccepted()->assertJsonPath('data.recipient_count', 1);
        $this->actingAs($hubManager)->getJson('/api/v1/workspace/institutions/demo-hub/emails')
            ->assertOk()->assertJsonCount(0, 'data.history');
        Bus::assertDispatchedTimes(DeliverInstitutionEmail::class, 1);
        $job = Bus::dispatched(DeliverInstitutionEmail::class)->sole();
        $job->handle();
        $job->handle();
        Notification::assertSentToTimes($member, CommunicationEmail::class, 1);
        Notification::assertNotSentTo($hubMember, CommunicationEmail::class);

        $this->actingAs($manager)->postJson($path, $message)->assertAccepted();
        DB::table('institution_memberships')->where('user_id', $member->id)->delete();
        Bus::dispatched(DeliverInstitutionEmail::class)->last()->handle();
        $this->getJson($path)->assertOk()->assertJsonPath('data.history.0.failed_count', 1);
        Notification::assertSentToTimes($member, CommunicationEmail::class, 1);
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
