<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FrontendRoutesTest extends TestCase
{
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
            $home->assertSee('Youth Entrepreneurship Resource Hub', false);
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
