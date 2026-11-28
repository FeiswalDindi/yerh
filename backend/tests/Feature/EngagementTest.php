<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EngagementTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/engagement';

    public function test_event_drafts_booking_capacity_and_rescheduling(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 23)->startOfDay());
        $admin = User::factory()->create(['role' => 'admin']);
        $guest = User::factory()->create(['role' => 'guest']);
        $other = User::factory()->create(['role' => 'guest']);
        $root = self::API;
        $category = $this->actingAs($admin)->postJson($root.'/manage/event-categories', ['name' => 'Workshop'])
            ->assertOk()->json('data.id');
        $record = [
            'title' => 'Local workshop', 'summary' => 'Workshop details', 'venue' => 'Nairobi',
            'category_id' => $category, 'starts_at' => '2026-11-22T10:00', 'ends_at' => '2026-11-22T11:00',
            'status' => 'draft', 'capacity' => 1,
            'presenters' => [['name' => 'Test Host', 'profession' => 'Founder', 'role' => 'host']],
        ];
        $id = $this->postJson($root.'/manage/events', $record)->assertOk()->json('data.id');
        $this->getJson($root.'/events')->assertJsonCount(0, 'data.events');
        $this->getJson($root.'/manage/events')->assertJsonPath('data.events.0.archived', true);
        $record['starts_at'] = '2026-11-26T10:00';
        $record['ends_at'] = '2026-11-26T11:00';
        $record['status'] = 'published';
        $this->patchJson($root.'/manage/events/'.$id, $record)->assertOk();
        $published = $this->getJson($root.'/events')->assertJsonPath('data.events.0.archived', false)->json('data.events.0');
        $uri = $root.'/events/'.$published['slug'];
        $this->actingAs($guest)->getJson($root.'/manage/events')->assertForbidden();
        $this->postJson($uri.'/booking')->assertOk();
        $this->postJson($uri.'/booking')->assertOk();
        $this->getJson($uri)->assertJsonPath('data.booked', true)->assertJsonPath('data.presenters.0.name', 'Test Host');
        $this->actingAs($other)->postJson($uri.'/booking')->assertConflict();
        $this->actingAs($guest)->deleteJson($uri.'/booking')->assertOk();
        $this->actingAs($other)->postJson($uri.'/booking')->assertOk();
    }

    public function test_opportunity_applications_only_show_for_eligible_founders_and_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $founder = User::factory()->create(['role' => 'entrepreneur']);
        $other = User::factory()->create(['role' => 'entrepreneur']);
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Opportunity Hub', 'slug' => 'hub', 'kind' => 'hub', 'status' => 'active',
        ]);
        $venture = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id, 'institution_id' => $institution, 'name' => 'Test Venture',
            'sector' => 'Agriculture', 'location' => 'Nairobi', 'description' => 'Example', 'status' => 'approved',
        ]);
        $root = self::API;
        $this->actingAs($admin)->postJson($root.'/manage/opportunities', [
            'title' => 'Growth support', 'description' => 'A chance to grow', 'category' => 'Grant', 'organiser' => 'Test Hub',
            'status' => 'published',
        ])->assertOk();
        $item = $this->getJson($root.'/opportunities')->assertJsonPath('data.0.open', true)->json('data.0');
        $params = ['venture_id' => $venture, 'motivation' => 'We need training on customer discovery.'];
        $path = $root.'/opportunities/'.$item['slug'].'/applications';
        $this->postJson($path, $params)->assertForbidden();
        $this->actingAs($other)->postJson($path, $params)->assertNotFound();
        $application = $this->actingAs($founder)->postJson($path, $params)->assertCreated()->json('data.id');
        $this->postJson($path, $params)->assertConflict();
        $this->actingAs($other)->getJson($root.'/applications')->assertJsonCount(0, 'data');
        $this->actingAs($admin)->postJson($root.'/applications/'.$application.'/decision', ['decision' => 'rejected'])->assertUnprocessable();
        $this->postJson($root.'/applications/'.$application.'/decision', ['decision' => 'accepted'])->assertOk();
        $this->actingAs($founder)->getJson($root.'/applications')->assertJsonPath('data.0.status', 'accepted');
    }

    public function test_opportunity_engagement_tracking_sector_analytics_and_csv_export(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create(['role' => 'content_manager']);
        $founder = User::factory()->create(['role' => 'entrepreneur']);
        $institution = DB::table('institutions')->insertGetId([
            'name' => 'Agri Hub', 'slug' => 'agri-hub', 'kind' => 'hub', 'status' => 'active',
        ]);
        $venture = DB::table('ventures')->insertGetId([
            'owner_id' => $founder->id, 'institution_id' => $institution, 'name' => 'Green Harvest',
            'sector' => 'Agribusiness', 'location' => 'Nakuru', 'description' => 'Farm tech', 'status' => 'approved',
        ]);

        $root = self::API;
        $this->actingAs($admin)->postJson($root.'/manage/opportunities', [
            'title' => 'Agri Seed Grant',
            'description' => 'Grant for youth agribusinesses.',
            'category' => 'Grant',
            'sector' => 'Agribusiness',
            'organiser' => 'YERH Agri',
            'benefits' => 'KES 500,000 grant and coaching.',
            'eligibility' => 'Registered Kenyan youth ventures.',
            'featured' => true,
            'status' => 'published',
        ])->assertOk();

        $this->actingAs($admin)->postJson($root.'/manage/opportunities', [
            'title' => 'Tech Founder Fellowship',
            'description' => 'Support for SaaS founders.',
            'category' => 'Fellowship',
            'sector' => 'Technology',
            'organiser' => 'Nairobi Tech Hub',
            'external_url' => 'https://example.org/apply',
            'featured' => false,
            'status' => 'published',
        ])->assertOk();

        $listed = $this->getJson($root.'/opportunities')->assertOk()->json('data');
        $this->assertCount(2, $listed);
        // Featured item sorts first
        $this->assertSame('Agri Seed Grant', $listed[0]['title']);
        $this->assertTrue($listed[0]['featured']);

        $agriSlug = $listed[0]['slug'];
        $techSlug = $listed[1]['slug'];

        // Track card clicks and Apply clicks across sectors
        $this->postJson($root.'/opportunities/'.$agriSlug.'/track', ['event_type' => 'card_click'])->assertCreated();
        $this->postJson($root.'/opportunities/'.$agriSlug.'/track', ['event_type' => 'card_click'])->assertCreated();
        $this->actingAs($founder)->postJson($root.'/opportunities/'.$agriSlug.'/track', ['event_type' => 'apply_click'])->assertCreated();
        $this->actingAs($founder)->postJson($root.'/opportunities/'.$agriSlug.'/applications', [
            'venture_id' => $venture,
            'motivation' => 'We are scaling drought-resilient produce aggregation.',
        ])->assertCreated();

        $this->postJson($root.'/opportunities/'.$techSlug.'/track', ['event_type' => 'card_click'])->assertCreated();

        // Non-admin cannot view analytics or export CSV
        $this->actingAs($editor)->getJson($root.'/manage/opportunities/analytics')->assertForbidden();
        $this->actingAs($editor)->get($root.'/manage/opportunities/analytics/export')->assertForbidden();

        // Admin receives full summary, sector traction ranking, and per-opportunity breakdown
        $analytics = $this->actingAs($admin)->getJson($root.'/manage/opportunities/analytics')
            ->assertOk()
            ->assertJsonPath('data.summary.total_card_clicks', 3)
            ->assertJsonPath('data.summary.total_apply_clicks', 1)
            ->assertJsonPath('data.summary.total_submissions', 1)
            ->assertJsonPath('data.summary.top_sector', 'Agribusiness')
            ->assertJsonPath('data.by_sector.0.sector', 'Agribusiness')
            ->assertJsonPath('data.by_sector.0.card_clicks', 2)
            ->assertJsonPath('data.by_sector.0.apply_clicks', 1)
            ->assertJsonPath('data.by_sector.0.submissions', 1)
            ->json('data');
        $this->assertCount(2, $analytics['by_sector']);

        // Sector filter works
        $this->actingAs($admin)->getJson($root.'/manage/opportunities/analytics?sector=Technology')
            ->assertOk()
            ->assertJsonPath('data.summary.total_card_clicks', 1)
            ->assertJsonPath('data.summary.total_apply_clicks', 0);

        // CSV exports stream valid data for both opportunities and sectors
        $oppCsv = $this->actingAs($admin)->get($root.'/manage/opportunities/analytics/export?scope=opportunities')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('Agri Seed Grant', $oppCsv);
        $this->assertStringContainsString('Agribusiness', $oppCsv);

        $sectorCsv = $this->actingAs($admin)->get($root.'/manage/opportunities/analytics/export?scope=sectors')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('Sector,Opportunities,"Total Card Clicks"', $sectorCsv);
        $this->assertStringContainsString('Agribusiness,1,2,1,1', $sectorCsv);
    }

    public function test_opportunity_accepts_uploaded_cover_photo_and_serves_preview_asset(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $png = file_get_contents(base_path('../frontend/public/media/health-c8d73354.png'));

        $uploaded = $this->actingAs($admin)->post('/api/v1/workspace/cms/media', [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('opportunity-cover.png', $png),
            'alt_text' => 'Climate grant cover photo',
            'folder' => 'opportunities',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');

        $this->assertSame('opportunities', $uploaded['folder']);
        $this->get($uploaded['url'])->assertOk();

        $this->actingAs($admin)->postJson('/api/v1/engagement/manage/opportunities', [
            'title' => 'Green Venture Scale Fund',
            'category' => 'Grant',
            'sector' => 'Climate & Green Tech',
            'organiser' => 'YERH',
            'description' => 'Capital and coaching for youth-led climate enterprises.',
            'image' => $uploaded['url'],
            'featured' => true,
            'status' => 'published',
        ])->assertOk();

        $slug = DB::table('engagement_opportunities')->where('title', 'Green Venture Scale Fund')->value('slug');
        $this->getJson('/api/v1/engagement/opportunities/'.$slug)
            ->assertOk()
            ->assertJsonPath('data.image', $uploaded['url']);
    }
}
