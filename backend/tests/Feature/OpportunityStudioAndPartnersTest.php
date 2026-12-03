<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\WorkspaceAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OpportunityStudioAndPartnersTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/engagement';

    public function test_rich_html_sanitization_placements_documents_closed_and_draft_preview(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create(['role' => 'content_manager']);
        $guest = User::factory()->create(['role' => 'guest']);

        // Admin creates a draft with rich HTML containing XSS payloads, placements, award value, and attached PDF
        $draftId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Kenya Youth Innovation Grant 2026',
            'category' => 'Grant',
            'award_value' => 'Up to KES 1,000,000',
            'sector' => 'Technology',
            'organiser' => 'YERH Innovation Fund',
            'mode' => 'hybrid',
            'location' => 'Nairobi · Westlands',
            'summary' => 'Catalytic non-dilutive grant funding for Kenyan youth builders.',
            'body_html' => '<h2>Overview</h2><p>Apply for <strong>equity-free</strong> support.<script>alert(1)</script></p><ul><li>Seed capital</li><li><a href="javascript:evil()">Bad link</a> &amp; <a href="https://feiso.me/apply" onclick="steal()">Official Guide</a></li></ul>',
            'benefits_html' => '<ul><li>Up to KES 1M grant</li><li>6 months mentorship</li></ul>',
            'eligibility_html' => '<p>Kenyan youth aged <em>18–35</em>.</p>',
            'application_mode' => 'all_verified',
            'placements' => ['opportunities', 'homepage', 'homepage_sidebar', 'incubation'],
            'documents' => [
                [
                    'label' => 'Call for Applications PDF',
                    'href' => '/api/v1/cms/media/5ed053a0-42ea-46be-ae49-83ceb8f024f7',
                    'availableLocally' => true,
                    'mimeType' => 'application/pdf',
                    'fileName' => 'call-guidelines.pdf',
                    'sizeBytes' => 120400,
                ],
            ],
            'featured' => true,
            'status' => 'draft',
        ])->assertOk()->json('data.id');

        $slug = DB::table('engagement_opportunities')->where('id', $draftId)->value('slug');

        // Draft is hidden from public listing & guest direct URL (404), but previewable by admin & content manager
        $this->actingAs($guest)->getJson(self::API.'/opportunities')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($guest)->getJson(self::API.'/opportunities/'.$slug)->assertNotFound();

        $preview = $this->actingAs($editor)->getJson(self::API.'/opportunities/'.$slug)
            ->assertOk()
            ->assertJsonPath('data.is_preview', true)
            ->assertJsonPath('data.award_value', 'Up to KES 1,000,000')
            ->assertJsonPath('data.documents.0.fileName', 'call-guidelines.pdf')
            ->json('data');

        $this->assertStringNotContainsString('<script>', $preview['body_html']);
        $this->assertStringNotContainsString('javascript:', $preview['body_html']);
        $this->assertStringNotContainsString('onclick', $preview['body_html']);
        $this->assertStringContainsString('<h2>Overview</h2>', $preview['body_html']);
        $this->assertStringContainsString('<strong>equity-free</strong>', $preview['body_html']);
        $this->assertStringContainsString('href="https://feiso.me/apply"', $preview['body_html']);
        $this->assertStringContainsString('rel="noopener noreferrer"', $preview['body_html']);

        // Publish -> visible on all selected placements
        $this->actingAs($admin)->patchJson(self::API.'/manage/opportunities/'.$draftId, [
            'title' => 'Kenya Youth Innovation Grant 2026',
            'category' => 'Grant',
            'award_value' => 'Up to KES 1,000,000',
            'sector' => 'Technology',
            'organiser' => 'YERH Innovation Fund',
            'body_html' => $preview['body_html'],
            'application_mode' => 'all_verified',
            'placements' => ['opportunities', 'homepage', 'homepage_sidebar', 'incubation'],
            'featured' => true,
            'status' => 'published',
        ])->assertOk();

        foreach (['opportunities', 'homepage', 'homepage_sidebar', 'incubation'] as $placement) {
            $this->actingAs($guest)
                ->getJson(self::API.'/opportunities?placement='.$placement)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.slug', $slug);
        }

        // Closing keeps detail page accessible (200 OK, open=false) and visible in /opportunities directory,
        // while removing it from active homepage/incubation spotlight placements
        $this->actingAs($admin)->patchJson(self::API.'/manage/opportunities/'.$draftId, [
            'title' => 'Kenya Youth Innovation Grant 2026',
            'category' => 'Grant',
            'organiser' => 'YERH Innovation Fund',
            'body_html' => $preview['body_html'],
            'application_mode' => 'all_verified',
            'placements' => ['opportunities', 'homepage', 'incubation'],
            'status' => 'closed',
        ])->assertOk();

        $this->actingAs($guest)->getJson(self::API.'/opportunities/'.$slug)
            ->assertOk()
            ->assertJsonPath('data.open', false)
            ->assertJsonPath('data.status', 'closed');

        $this->actingAs($guest)->getJson(self::API.'/opportunities?placement=homepage')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($guest)->getJson(self::API.'/opportunities')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_application_modes_support_all_verified_members_and_approved_ventures_restriction(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'guest']);
        $founder = User::factory()->create(['role' => 'entrepreneur']);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Tech Hub', 'slug' => 'tech-hub', 'kind' => 'hub', 'status' => 'active',
        ]);
        $ventureId = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id,
            'institution_id' => $instId,
            'name' => 'Savannah Pay',
            'sector' => 'Technology',
            'location' => 'Nairobi',
            'description' => 'SME billing tools',
            'status' => 'approved',
        ]);

        // 1. Open to all verified members (default)
        $openId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'National Youth Hackathon',
            'category' => 'Fellowship',
            'organiser' => 'YERH',
            'description' => 'Open to every verified YERH member.',
            'application_mode' => 'all_verified',
            'status' => 'published',
        ])->assertOk()->json('data.id');
        $openSlug = DB::table('engagement_opportunities')->where('id', $openId)->value('slug');

        // Verified guest can apply without a venture_id
        $guestSubId = $this->actingAs($guest)->postJson(self::API.'/opportunities/'.$openSlug.'/applications', [
            'motivation' => 'I want to build a climate logistics prototype during the hackathon.',
        ])->assertCreated()->json('data.id');

        // Duplicate blocked
        $this->actingAs($guest)->postJson(self::API.'/opportunities/'.$openSlug.'/applications', [
            'motivation' => 'Second duplicate attempt for the same hackathon.',
        ])->assertConflict();

        // Guest sees their own application and can withdraw it
        $this->actingAs($guest)->getJson(self::API.'/applications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.venture', 'Individual applicant');

        $this->actingAs($guest)->postJson(self::API.'/applications/'.$guestSubId.'/decision', [
            'decision' => 'withdrawn',
        ])->assertOk();

        // Cannot delete opportunity once submissions exist
        $this->actingAs($admin)->deleteJson(self::API.'/manage/opportunities/'.$openId)->assertConflict();

        // 2. Restricted to approved ventures only
        $ventureOnlyId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Scale-Up Seed Fund',
            'category' => 'Seed Fund',
            'organiser' => 'YERH Capital',
            'description' => 'Only approved ventures may apply.',
            'application_mode' => 'approved_ventures',
            'status' => 'published',
        ])->assertOk()->json('data.id');
        $ventureOnlySlug = DB::table('engagement_opportunities')->where('id', $ventureOnlyId)->value('slug');

        // Guest gets 403
        $this->actingAs($guest)->postJson(self::API.'/opportunities/'.$ventureOnlySlug.'/applications', [
            'motivation' => 'Guest trying to apply to venture-only fund.',
        ])->assertForbidden();

        // Entrepreneur without venture_id gets 422
        $this->actingAs($founder)->postJson(self::API.'/opportunities/'.$ventureOnlySlug.'/applications', [
            'motivation' => 'Founder missing venture selection.',
        ])->assertUnprocessable();

        // Entrepreneur with approved venture succeeds
        $this->actingAs($founder)->postJson(self::API.'/opportunities/'.$ventureOnlySlug.'/applications', [
            'venture_id' => $ventureId,
            'motivation' => 'Savannah Pay is scaling across 400 Kenyan merchants.',
        ])->assertCreated();
    }

    public function test_partner_opportunity_submission_and_staff_approval_workflow(): void
    {
        Storage::fake('local');
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $contentManager = User::factory()->create(['role' => 'content_manager']);
        $partner = User::factory()->create(['role' => 'partner', 'name' => 'Green Growth Partners']);
        $otherPartner = User::factory()->create(['role' => 'partner']);

        // Partner can upload a PDF guide to the opportunities folder
        $pdfUpload = $this->actingAs($partner)->post('/api/v1/workspace/cms/media', [
            'file' => UploadedFile::fake()->create('partner-call.pdf', 120, 'application/pdf'),
            'folder' => 'opportunities',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame('opportunities', $pdfUpload['folder']);

        // Partner cannot self-publish (status 'published' is rejected with 422)
        $this->actingAs($partner)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Partner Self-Publish Attempt',
            'category' => 'Grant',
            'organiser' => 'Green Growth Partners',
            'description' => 'Trying to bypass approval.',
            'status' => 'published',
        ])->assertUnprocessable();

        // Partner submits for review -> notifies admin & content manager, featured forced false
        $oppId = $this->actingAs($partner)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Green Growth Climate Microgrant',
            'category' => 'Grant',
            'award_value' => 'KES 250,000',
            'sector' => 'Climate & Green Tech',
            'organiser' => 'Green Growth Partners',
            'body_html' => '<p>Supporting youth clean-energy founders across Kenya.</p>',
            'application_mode' => 'all_verified',
            'placements' => ['opportunities', 'homepage'],
            'documents' => [
                [
                    'label' => 'Grant Guidelines',
                    'href' => $pdfUpload['url'],
                    'availableLocally' => true,
                    'mimeType' => 'application/pdf',
                    'fileName' => 'partner-call.pdf',
                ],
            ],
            'featured' => true,
            'status' => 'pending_review',
        ])->assertOk()->json('data.id');

        $row = DB::table('engagement_opportunities')->where('id', $oppId)->first();
        $this->assertSame('pending_review', $row->status);
        $this->assertSame($partner->id, (int) $row->organizer_id);
        $this->assertFalse((bool) $row->featured);
        Notification::assertSentTo($admin, WorkspaceAlert::class);
        Notification::assertSentTo($contentManager, WorkspaceAlert::class);

        // Other partner cannot see, edit, or delete it
        $this->actingAs($otherPartner)->getJson(self::API.'/manage/opportunities')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($otherPartner)->patchJson(self::API.'/manage/opportunities/'.$oppId, [
            'title' => 'Hijack', 'category' => 'Grant', 'organiser' => 'Other', 'description' => 'Hijack attempt', 'status' => 'draft',
        ])->assertForbidden();
        $this->actingAs($otherPartner)->deleteJson(self::API.'/manage/opportunities/'.$oppId)->assertForbidden();

        // Content Manager rejects with feedback note -> partner notified
        $this->actingAs($contentManager)->postJson(self::API.'/manage/opportunities/'.$oppId.'/review', [
            'decision' => 'rejected',
            'note' => 'Please clarify eligibility age range and submission timeline.',
        ])->assertOk();
        $this->assertSame('rejected', DB::table('engagement_opportunities')->where('id', $oppId)->value('status'));
        Notification::assertSentTo($partner, WorkspaceAlert::class);

        // Partner revises and resubmits for review
        $this->actingAs($partner)->patchJson(self::API.'/manage/opportunities/'.$oppId, [
            'title' => 'Green Growth Climate Microgrant',
            'category' => 'Grant',
            'award_value' => 'KES 250,000',
            'sector' => 'Climate & Green Tech',
            'organiser' => 'Green Growth Partners',
            'body_html' => '<p>Updated call with full eligibility details for Kenyan youth aged 18–35.</p>',
            'application_mode' => 'all_verified',
            'placements' => ['opportunities', 'homepage', 'incubation'],
            'status' => 'pending_review',
        ])->assertOk();

        // Content Manager approves & publishes with placements + featured
        $this->actingAs($contentManager)->postJson(self::API.'/manage/opportunities/'.$oppId.'/review', [
            'decision' => 'published',
            'note' => 'Looks great — live on Homepage and Incubation Pathway.',
            'placements' => ['opportunities', 'homepage', 'incubation'],
            'featured' => true,
        ])->assertOk();

        $live = DB::table('engagement_opportunities')->where('id', $oppId)->first();
        $this->assertSame('published', $live->status);
        $this->assertTrue((bool) $live->featured);

        // Partner editing a published opportunity automatically re-queues to pending_review
        $this->actingAs($partner)->patchJson(self::API.'/manage/opportunities/'.$oppId, [
            'title' => 'Green Growth Climate Microgrant (Edited)',
            'category' => 'Grant',
            'organiser' => 'Green Growth Partners',
            'body_html' => '<p>Minor update requiring staff re-approval.</p>',
            'status' => 'pending_review',
        ])->assertOk();
        $this->assertSame('pending_review', DB::table('engagement_opportunities')->where('id', $oppId)->value('status'));

        // Partner can delete their own pending/draft opportunity when zero submissions exist
        $this->actingAs($partner)->deleteJson(self::API.'/manage/opportunities/'.$oppId)->assertOk();
        $this->assertDatabaseMissing('engagement_opportunities', ['id' => $oppId]);
    }

    public function test_external_links_enforce_eligibility_gates_and_never_leak_to_ineligible_users(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $unverified = User::factory()->unverified()->create(['role' => 'guest']);
        $verifiedGuest = User::factory()->create(['role' => 'guest']);
        $founderWithoutVenture = User::factory()->create(['role' => 'entrepreneur']);
        $founderWithVenture = User::factory()->create(['role' => 'entrepreneur']);

        $instId = DB::table('institutions')->insertGetId([
            'name' => 'Catalyst Hub', 'slug' => 'catalyst-hub', 'kind' => 'hub', 'status' => 'active',
        ]);
        DB::table('ventures')->insert([
            'owner_id' => $founderWithVenture->id,
            'institution_id' => $instId,
            'name' => 'SolarGrid KE',
            'sector' => 'Climate & Green Tech',
            'location' => 'Nairobi',
            'description' => 'Clean energy micro-grids',
            'status' => 'approved',
        ]);

        // 1. External link gated to All verified YERH members
        $verifiedOnlyId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Kenya Catalytic Jobs Fund (Members)',
            'category' => 'Grant',
            'organiser' => 'KCJF',
            'body_html' => '<p>Apply on the KCJF portal after signing in to YERH.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'all_verified',
            'external_url' => 'https://example.org/kcjf-members',
            'opens_at' => null,
            'deadline' => '2026-12-30T23:59',
            'status' => 'published',
        ])->assertOk()->json('data.id');
        $verifiedSlug = DB::table('engagement_opportunities')->where('id', $verifiedOnlyId)->value('slug');

        // 2. External link gated to Approved ventures only
        $ventureOnlyId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Approved Ventures Export Grant',
            'category' => 'Seed Fund',
            'organiser' => 'YERH Partners',
            'body_html' => '<p>Exclusive external portal for approved YERH ventures.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'approved_ventures',
            'external_url' => 'https://example.org/venture-only-apply',
            'status' => 'published',
        ])->assertOk()->json('data.id');
        $ventureSlug = DB::table('engagement_opportunities')->where('id', $ventureOnlyId)->value('slug');

        // 3. Public external link (no login required)
        $publicId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Open Public Innovation Call',
            'category' => 'Competition',
            'organiser' => 'Open Partner',
            'body_html' => '<p>Open to anyone.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'public',
            'external_url' => 'https://example.org/public-call',
            'status' => 'published',
        ])->assertOk()->json('data.id');
        $publicSlug = DB::table('engagement_opportunities')->where('id', $publicId)->value('slug');

        // Internal form cannot be set to public
        $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Invalid Public Internal Form',
            'category' => 'Grant',
            'organiser' => 'YERH',
            'body_html' => '<p>Invalid combo.</p>',
            'application_mode' => 'internal',
            'eligibility_audience' => 'public',
            'status' => 'draft',
        ])->assertUnprocessable();

        // Anonymous visitor: public URL visible, gated URLs strictly masked (null)
        auth()->logout();
        $this->getJson(self::API.'/opportunities/'.$publicSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', 'https://example.org/public-call')
            ->assertJsonPath('data.can_access_external_url', true);

        $this->getJson(self::API.'/opportunities/'.$verifiedSlug)
            ->assertOk()
            ->assertJsonPath('data.application_mode', 'external')
            ->assertJsonPath('data.eligibility_audience', 'all_verified')
            ->assertJsonPath('data.has_external_url', true)
            ->assertJsonPath('data.can_access_external_url', false)
            ->assertJsonPath('data.external_url', null);

        $this->getJson(self::API.'/opportunities/'.$ventureSlug)
            ->assertOk()
            ->assertJsonPath('data.has_external_url', true)
            ->assertJsonPath('data.can_access_external_url', false)
            ->assertJsonPath('data.external_url', null);

        // Unverified user: still masked
        $this->actingAs($unverified)->getJson(self::API.'/opportunities/'.$verifiedSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', null)
            ->assertJsonPath('data.can_access_external_url', false);

        // Verified guest: unlocks all_verified external link, still blocked from approved_ventures link
        $this->actingAs($verifiedGuest)->getJson(self::API.'/opportunities/'.$verifiedSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', 'https://example.org/kcjf-members')
            ->assertJsonPath('data.can_access_external_url', true);

        $this->actingAs($verifiedGuest)->getJson(self::API.'/opportunities/'.$ventureSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', null)
            ->assertJsonPath('data.can_access_external_url', false);

        // Internal application POST rejected on external-link opportunity
        $this->actingAs($verifiedGuest)->postJson(self::API.'/opportunities/'.$verifiedSlug.'/applications', [
            'motivation' => 'Trying to submit internal application to external opportunity.',
        ])->assertConflict();

        // Entrepreneur WITHOUT an approved venture: still masked on approved_ventures
        $this->actingAs($founderWithoutVenture)->getJson(self::API.'/opportunities/'.$ventureSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', null)
            ->assertJsonPath('data.can_access_external_url', false);

        // Entrepreneur WITH an approved venture: unlocks approved_ventures external link!
        $this->actingAs($founderWithVenture)->getJson(self::API.'/opportunities/'.$ventureSlug)
            ->assertOk()
            ->assertJsonPath('data.external_url', 'https://example.org/venture-only-apply')
            ->assertJsonPath('data.can_access_external_url', true);
    }

    public function test_resolving_pending_and_needs_revision_clears_queues_and_drafts_delete_cleanly(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $partner = User::factory()->create(['role' => 'partner', 'name' => 'Catalytic Partner']);

        // Partner can save a work-in-progress external draft even before adding external_url, then delete it cleanly
        $draftId = $this->actingAs($partner)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Work In Progress Draft',
            'category' => 'Grant',
            'organiser' => 'Catalytic Partner',
            'body_html' => '<p>Draft details.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'all_verified',
            'external_url' => null,
            'status' => 'draft',
        ])->assertOk()->json('data.id');

        $this->actingAs($partner)->deleteJson(self::API.'/manage/opportunities/'.$draftId)->assertOk();
        $this->assertDatabaseMissing('engagement_opportunities', ['id' => $draftId]);

        // Partner submits an opportunity -> appears in Admin approval summary count
        $oppId = $this->actingAs($partner)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Partner Review Lifecycle Test',
            'category' => 'Grant',
            'organiser' => 'Catalytic Partner',
            'body_html' => '<p>Initial submission.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'all_verified',
            'external_url' => 'https://example.org/partner-apply',
            'status' => 'pending_review',
        ])->assertOk()->json('data.id');

        $this->actingAs($admin)->getJson('/api/v1/workspace/summary')
            ->assertOk()
            ->assertJsonPath('data.metrics.partnerOpportunities', 1)
            ->assertJsonPath('data.metrics.approvals', 1);

        // Admin requests revisions -> leaves pending_review immediately and enters rejected with review_notes
        $this->actingAs($admin)->postJson(self::API.'/manage/opportunities/'.$oppId.'/review', [
            'decision' => 'rejected',
            'note' => 'Please clarify target counties.',
        ])->assertOk();

        $this->actingAs($admin)->getJson('/api/v1/workspace/summary')
            ->assertOk()
            ->assertJsonPath('data.metrics.partnerOpportunities', 0)
            ->assertJsonPath('data.metrics.approvals', 0);

        $rejectedRow = DB::table('engagement_opportunities')->where('id', $oppId)->first();
        $this->assertSame('rejected', $rejectedRow->status);
        $this->assertSame('Please clarify target counties.', $rejectedRow->review_notes);

        // Admin can directly resolve a rejected (Needs revision) opportunity via review -> published & clears review_notes
        $this->actingAs($admin)->postJson(self::API.'/manage/opportunities/'.$oppId.'/review', [
            'decision' => 'published',
            'note' => 'Looks good now!',
        ])->assertOk();

        $publishedRow = DB::table('engagement_opportunities')->where('id', $oppId)->first();
        $this->assertSame('published', $publishedRow->status);
        $this->assertNull($publishedRow->review_notes);

        // Admin can also delete a zero-submission draft cleanly
        $adminDraftId = $this->actingAs($admin)->postJson(self::API.'/manage/opportunities', [
            'title' => 'Admin Temp Draft',
            'category' => 'Grant',
            'organiser' => 'YERH',
            'body_html' => '<p>Temporary admin draft.</p>',
            'application_mode' => 'external',
            'eligibility_audience' => 'all_verified',
            'status' => 'draft',
        ])->assertOk()->json('data.id');

        $this->actingAs($admin)->deleteJson(self::API.'/manage/opportunities/'.$adminDraftId)->assertOk();
        $this->assertDatabaseMissing('engagement_opportunities', ['id' => $adminDraftId]);
    }
}
