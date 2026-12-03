<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FrontendRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_social_link_previews_use_opportunity_cover_photo_and_team_member_profile_pic(): void
    {
        $originalPublicPath = public_path();
        $fixture = storage_path('framework/testing/frontend-og-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($fixture.'/ui');
        File::put(
            $fixture.'/ui/index.html',
            '<!doctype html><html><head><title>YERH</title><meta name="description" content="base"><meta property="og:image" content="https://feiso.me/media/yerh-logo.png" /><meta name="twitter:image" content="https://feiso.me/media/yerh-logo.png" /></head><body><div id="root"></div></body></html>',
        );
        $this->app->usePublicPath($fixture);

        try {
            $oppMediaUuid = '11111111-2222-3333-4444-555555555555';
            $teamMediaUuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
            $now = now();

            DB::table('cms_media')->insert([
                [
                    'uuid' => $oppMediaUuid,
                    'disk' => 'local',
                    'path' => 'cms/opp.jpg',
                    'original_name' => 'opp.jpg',
                    'mime_type' => 'image/jpeg',
                    'size_bytes' => 12345,
                    'width' => 1200,
                    'height' => 630,
                    'alt_text' => 'KCJF Cover',
                    'folder' => 'opportunities',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'uuid' => $teamMediaUuid,
                    'disk' => 'local',
                    'path' => 'cms/feiswal.jpg',
                    'original_name' => 'feiswal.jpg',
                    'mime_type' => 'image/jpeg',
                    'size_bytes' => 12345,
                    'width' => 800,
                    'height' => 800,
                    'alt_text' => 'Feiswal Dindi Onyango',
                    'folder' => 'team',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            DB::table('engagement_opportunities')->insert([
                'slug' => 'kcjf-grant',
                'title' => 'Kenya Catalytic Jobs Fund',
                'category' => 'Grant',
                'sector' => 'Enterprise',
                'organiser' => 'KCJF Kenya',
                'summary' => 'Catalytic funding for job-creating youth ventures.',
                'description' => 'Catalytic funding for job-creating youth ventures across Kenya.',
                'image' => '/api/v1/cms/media/'.$oppMediaUuid,
                'status' => 'published',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('cms_documents')->insert([
                'section' => 'team',
                'published_payload' => json_encode([
                    'members' => [[
                        'id' => 'feiswal-dindi-onyango',
                        'name' => 'Feiswal Dindi Onyango',
                        'role' => 'Chief Executive Officer (CEO)',
                        'positioning' => 'Founder-CEO & Software Engineer',
                        'bio' => 'Leading Your Education Resource Hub.',
                        'image' => '/api/v1/cms/media/'.$teamMediaUuid,
                        'linkedinUrl' => 'https://www.linkedin.com/in/feiswal-dindi-onyango/',
                        'hidden' => false,
                        'vacant' => false,
                    ]],
                ], JSON_THROW_ON_ERROR),
                'published_version' => 1,
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $oppHtml = $this->get('/opportunities/kcjf-grant')->assertOk()->getContent();
            $this->assertStringContainsString('/api/v1/cms/media/'.$oppMediaUuid, $oppHtml);
            $this->assertStringNotContainsString('https://feiso.me/media/yerh-logo.png', $oppHtml);
            $this->assertSame(1, substr_count($oppHtml, 'property="og:image"'));
            $this->assertStringContainsString('property="og:image:width" content="1200"', $oppHtml);

            foreach (['/about/team/feiswal-dindi-onyango', '/team/feiswal-dindi-onyango'] as $teamPath) {
                $teamHtml = $this->get($teamPath)->assertOk()->getContent();
                $this->assertStringContainsString('/api/v1/cms/media/'.$teamMediaUuid, $teamHtml);
                $this->assertStringNotContainsString('https://feiso.me/media/yerh-logo.png', $teamHtml);
                $this->assertSame(1, substr_count($teamHtml, 'property="og:image"'));
                $this->assertStringContainsString('property="og:type" content="profile"', $teamHtml);
                $this->assertStringContainsString('Feiswal Dindi Onyango', $teamHtml);
            }
        } finally {
            $this->app->usePublicPath($originalPublicPath);
            File::deleteDirectory($fixture);
        }
    }

    public function test_spa_routes_use_the_built_entry_and_api_routes_stay_separate(): void
    {
        $originalPublicPath = public_path();
        $fixture = storage_path('framework/testing/frontend-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($fixture.'/ui');
        File::put(
            $fixture.'/ui/index.html',
            '<!doctype html><html><head><title>YERH test</title><meta name="description" content="base"></head><body><div id="root"></div></body></html>',
        );
        $this->app->usePublicPath($fixture);

        try {
            $home = $this->get('/')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
            $home->assertHeader('X-Robots-Tag', 'index, follow');
            $home->assertSee('Your Education Resource Hub', false);
            $home->assertSee('rel="canonical"', false);
            $home->assertSee('application/ld+json', false);

            // Targeted "YERH LMS" route injects LMS-specific metadata and Course/EducationalOrganization schema
            $lms = $this->get('/learn')->assertOk();
            $lms->assertHeader('X-Robots-Tag', 'index, follow');
            $lms->assertSee('YERH LMS', false);
            $lms->assertSee('EducationalOrganization', false);
            $lms->assertSee('/learn', false);

            // Canonical redirects for LMS aliases & Mentorships standalone URL
            $this->get('/lms')->assertStatus(301)->assertRedirect('/learn');
            $this->get('/yerh-lms')->assertStatus(301)->assertRedirect('/learn');
            $this->get('/careers/mentorship')->assertStatus(301)->assertRedirect('/careers/mentorships');

            // Standalone Careers pages receive dedicated indexable metadata
            $this->get('/careers/invest')->assertOk()->assertSee('Invest', false)->assertDontSee('Invest with Us', false);
            $this->get('/careers/mentorships')->assertOk()->assertSee('Mentorships', false);

            // Private/dashboard routes must be marked noindex, nofollow
            $dash = $this->get('/dashboard/workspace?tab=approvals')->assertOk();
            $dash->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $dash->assertSee('content="noindex, nofollow"', false);

            // Sitemap & Robots endpoints
            $sitemap = $this->get('/sitemap.xml')->assertOk();
            $sitemap->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
            $sitemap->assertSee('<urlset', false);
            $sitemap->assertSee('/learn</loc>', false);
            $sitemap->assertSee('/opportunities</loc>', false);
            $sitemap->assertSee('/careers/institutions</loc>', false);
            $sitemap->assertSee('/careers/mentorships</loc>', false);
            $sitemap->assertSee('/careers/partnerships</loc>', false);
            $sitemap->assertSee('/careers/invest</loc>', false);

            $robots = $this->get('/robots.txt')->assertOk();
            $robots->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
            $robots->assertSee('Allow: /api/v1/cms/public', false);
            $robots->assertSee('Allow: /api/v1/editorial', false);
            $robots->assertSee('Disallow: /api/v1/workspace/', false);
            $robots->assertDontSee("Disallow: /api/\n", false);
            $robots->assertSee('Disallow: /dashboard', false);
            $robots->assertSee('Sitemap:', false);

            $this->get('/media/09/yerh-logo.webp')->assertRedirect('/ui/media/09/yerh-logo.webp');
            $this->getJson('/api/v1/status')->assertOk()->assertExactJson(['status' => 'ok']);
            $this->getJson('/api/v1/unknown')->assertNotFound();
            $this->get('/ui/unknown.js')->assertNotFound();
        } finally {
            $this->app->usePublicPath($originalPublicPath);
            File::deleteDirectory($fixture);
        }
    }
}
