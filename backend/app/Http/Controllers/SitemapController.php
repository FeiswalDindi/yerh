<?php

namespace App\Http\Controllers;

use App\Services\SeoMetadataResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SitemapController extends Controller
{
    public function sitemap(Request $request, SeoMetadataResolver $seo): Response
    {
        $baseUrl = $seo->baseUrl($request);
        $entries = [
            ['loc' => '/', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['loc' => '/learn', 'priority' => '0.95', 'changefreq' => 'daily'],
            ['loc' => '/opportunities', 'priority' => '0.95', 'changefreq' => 'daily'],
            ['loc' => '/events', 'priority' => '0.9', 'changefreq' => 'daily'],
            ['loc' => '/marketplace', 'priority' => '0.85', 'changefreq' => 'daily'],
            ['loc' => '/resources', 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => '/entrepreneurship/startups', 'priority' => '0.75', 'changefreq' => 'monthly'],
            ['loc' => '/entrepreneurship/advanced', 'priority' => '0.75', 'changefreq' => 'monthly'],
            ['loc' => '/entrepreneurship/wellbeing', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/entrepreneurship/funding', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => '/publications', 'priority' => '0.85', 'changefreq' => 'weekly'],
            ['loc' => '/publications/stories', 'priority' => '0.85', 'changefreq' => 'weekly'],
            ['loc' => '/publications/blogs', 'priority' => '0.85', 'changefreq' => 'weekly'],
            ['loc' => '/publications/reports', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => '/forums', 'priority' => '0.8', 'changefreq' => 'daily'],
            ['loc' => '/groups', 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => '/careers/institutions', 'priority' => '0.85', 'changefreq' => 'monthly'],
            ['loc' => '/careers/mentorships', 'priority' => '0.85', 'changefreq' => 'monthly'],
            ['loc' => '/careers/partnerships', 'priority' => '0.85', 'changefreq' => 'monthly'],
            ['loc' => '/careers/invest', 'priority' => '0.85', 'changefreq' => 'monthly'],
            ['loc' => '/about', 'priority' => '0.75', 'changefreq' => 'monthly'],
            ['loc' => '/faq', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/contact', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => '/privacy', 'priority' => '0.4', 'changefreq' => 'yearly'],
            ['loc' => '/terms', 'priority' => '0.4', 'changefreq' => 'yearly'],
            ['loc' => '/cookies', 'priority' => '0.4', 'changefreq' => 'yearly'],
        ];

        $this->appendDynamicEntries($entries);

        $seen = [];
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($entries as $entry) {
            $locPath = $entry['loc'];
            if (isset($seen[$locPath])) {
                continue;
            }
            $seen[$locPath] = true;
            $loc = htmlspecialchars($baseUrl.$locPath, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lines[] = '  <url>';
            $lines[] = "    <loc>{$loc}</loc>";
            if (! empty($entry['lastmod'])) {
                $lastmod = htmlspecialchars((string) $entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $lines[] = "    <lastmod>{$lastmod}</lastmod>";
            }
            $lines[] = "    <changefreq>{$entry['changefreq']}</changefreq>";
            $lines[] = "    <priority>{$entry['priority']}</priority>";
            $lines[] = '  </url>';
        }
        $lines[] = '</urlset>';

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    public function robots(Request $request, SeoMetadataResolver $seo): Response
    {
        $baseUrl = $seo->baseUrl($request);
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Allow: /api/v1/cms/public',
            'Allow: /api/v1/cms/media/',
            'Allow: /api/v1/editorial',
            'Allow: /api/v1/engagement/',
            'Allow: /api/v1/learning/',
            'Allow: /api/v1/community/',
            'Allow: /api/v1/marketplace',
            'Allow: /api/v1/marketplace-sectors/',
            'Allow: /api/v1/institutions',
            'Disallow: /api/v1/auth/',
            'Disallow: /api/v1/workspace/',
            'Disallow: /api/v1/notifications/',
            'Disallow: /api/v1/identity/',
            'Disallow: /dashboard',
            'Disallow: /account',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /reset-password',
            'Disallow: /moodle/',
            'Disallow: /demo',
            'Disallow: /local-account',
            'Disallow: /saved',
            'Disallow: /search',
            '',
            "Sitemap: {$baseUrl}/sitemap.xml",
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * @param  array<int, array{loc: string, priority: string, changefreq: string, lastmod?: string}>  $entries
     */
    private function appendDynamicEntries(array &$entries): void
    {
        try {
            if (Schema::hasTable('learning_courses')) {
                foreach (DB::table('learning_courses')->where('status', 'published')->get(['slug', 'updated_at']) as $course) {
                    $entries[] = [
                        'loc' => '/learn/'.rawurlencode($course->slug),
                        'priority' => '0.9',
                        'changefreq' => 'weekly',
                        'lastmod' => $this->isoDate($course->updated_at),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('engagement_opportunities')) {
                foreach (DB::table('engagement_opportunities')->where('status', 'published')->get(['slug', 'updated_at']) as $opp) {
                    $entries[] = [
                        'loc' => '/opportunities/'.rawurlencode($opp->slug),
                        'priority' => '0.85',
                        'changefreq' => 'daily',
                        'lastmod' => $this->isoDate($opp->updated_at),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('engagement_events')) {
                foreach (DB::table('engagement_events')->where('status', 'published')->get(['slug', 'updated_at']) as $event) {
                    $entries[] = [
                        'loc' => '/events/'.rawurlencode($event->slug),
                        'priority' => '0.8',
                        'changefreq' => 'weekly',
                        'lastmod' => $this->isoDate($event->updated_at),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('editorial_content')) {
                $prefixByKind = [
                    'story' => '/publications/stories/',
                    'article' => '/publications/blogs/',
                    'publication' => '/publications/reports/',
                ];
                foreach (DB::table('editorial_content')->where('status', 'published')->whereIn('kind', array_keys($prefixByKind))->get(['kind', 'slug', 'updated_at']) as $post) {
                    $entries[] = [
                        'loc' => $prefixByKind[$post->kind].rawurlencode($post->slug),
                        'priority' => '0.75',
                        'changefreq' => 'monthly',
                        'lastmod' => $this->isoDate($post->updated_at),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('community_groups')) {
                foreach (DB::table('community_groups')->where('is_active', true)->get(['slug', 'updated_at']) as $group) {
                    $entries[] = [
                        'loc' => '/groups/'.rawurlencode($group->slug),
                        'priority' => '0.7',
                        'changefreq' => 'weekly',
                        'lastmod' => $this->isoDate($group->updated_at),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('cms_documents')) {
                $siteRaw = DB::table('cms_documents')->where('section', 'site')->value('published_payload');
                $site = is_string($siteRaw) ? json_decode($siteRaw, true) : null;
                $pages = is_array($site['pages'] ?? null) ? $site['pages'] : [];
                foreach (array_keys($pages) as $pagePath) {
                    if (is_string($pagePath) && str_starts_with($pagePath, '/pages/')) {
                        $entries[] = [
                            'loc' => $pagePath,
                            'priority' => '0.65',
                            'changefreq' => 'monthly',
                        ];
                    }
                }
            }
        } catch (Throwable) {
        }
    }

    private function isoDate(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return now()->toDateString();
        }
        $ts = strtotime($value);

        return $ts !== false ? gmdate('Y-m-d', $ts) : now()->toDateString();
    }
}
