<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class SeoMetadataResolver
{
    private const SITE_NAME = 'Your Education Resource Hub (YERH)';

    private const DEFAULT_IMAGE = '/media/yerh-logo.png';

    /**
     * Resolve per-route SEO metadata, canonical URL, Open Graph tags, JSON-LD, and crawlable summary.
     *
     * @return array{
     *   title: string,
     *   description: string,
     *   keywords: string,
     *   canonical: string,
     *   robots: string,
     *   og_type: string,
     *   image: string,
     *   heading: string,
     *   json_ld: array<int, array<string, mixed>>,
     *   noscript_links: array<int, array{href: string, label: string}>
     * }
     */
    public function resolve(Request $request): array
    {
        $baseUrl = $this->baseUrl($request);
        $rawPath = '/'.ltrim($request->path(), '/');
        $path = $rawPath === '/' ? '/' : rtrim($rawPath, '/');
        $lower = strtolower($path);

        if ($this->isPrivatePath($lower)) {
            return $this->finalize($baseUrl, $path, [
                'title' => 'Account & Workspace | YERH',
                'description' => 'Sign in to your Your Education Resource Hub (YERH) workspace.',
                'keywords' => 'YERH account, YERH workspace, Your Education Resource Hub',
                'robots' => 'noindex, nofollow',
                'og_type' => 'website',
                'heading' => 'YERH Workspace',
            ]);
        }

        // Dynamic detail routes
        if (preg_match('#^/learn/([^/]+)$#', $path, $m)) {
            $resolved = $this->resolveCourse($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/opportunities/([^/]+)$#', $path, $m)) {
            $resolved = $this->resolveOpportunity($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/events/([^/]+)$#', $path, $m) && strtolower($m[1]) !== 'archive') {
            $resolved = $this->resolveEvent($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/publications/(stories|blogs|reports)/([^/]+)$#', $path, $m)) {
            $kindMap = ['stories' => 'story', 'blogs' => 'article', 'reports' => 'publication'];
            $resolved = $this->resolveEditorial($baseUrl, $kindMap[$m[1]], $m[1], urldecode($m[2]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/marketplace/([^/]+)$#', $path, $m)) {
            $resolved = $this->resolveMarketplaceProduct($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/(?:about/)?team/([^/]+)$#i', $path, $m)) {
            $resolved = $this->resolveTeamMember($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        if (preg_match('#^/groups/([^/]+)$#', $path, $m)) {
            $resolved = $this->resolveGroup($baseUrl, urldecode($m[1]));
            if ($resolved !== null) {
                return $resolved;
            }
        }

        // Static & hierarchical routes (merged with CMS managed pages when available)
        $meta = $this->staticRouteMeta($lower);
        $cmsOverride = $this->lookupCmsPage($lower);
        if ($cmsOverride !== null) {
            if (! empty($cmsOverride['title']) && $lower !== '/learn') {
                $meta['heading'] = (string) $cmsOverride['title'];
            }
            if (! empty($cmsOverride['description']) && empty($meta['preserve_description'])) {
                $meta['description'] = Str::limit(trim((string) $cmsOverride['description']), 160);
            }
            if (! empty($cmsOverride['heroImage'])) {
                $meta['image'] = (string) $cmsOverride['heroImage'];
            }
        }

        if ($lower === '/learn') {
            $meta['json_ld'] = $this->lmsJsonLd($baseUrl);
        } elseif ($lower === '/') {
            $meta['json_ld'] = $this->homepageJsonLd($baseUrl);
        } else {
            $meta['json_ld'] = [
                $this->webPageJsonLd($baseUrl, $path, $meta['title'], $meta['description']),
                $this->breadcrumbsForPath($baseUrl, $path, $meta['heading'] ?? $meta['title']),
            ];
        }

        return $this->finalize($baseUrl, $path, $meta);
    }

    /**
     * Inject resolved SEO tags, canonical URL, JSON-LD, and semantic noscript fallback into SPA HTML.
     */
    public function injectIntoHtml(string $html, array $meta): string
    {
        $title = e($meta['title']);
        $description = e($meta['description']);
        $keywords = e($meta['keywords']);
        $canonical = e($meta['canonical']);
        $robots = e($meta['robots']);
        $ogType = e($meta['og_type']);
        $image = e($meta['image']);
        $imageAlt = e((string) ($meta['image_alt'] ?? $meta['title']));
        $imageType = isset($meta['image_type']) && $meta['image_type'] !== '' ? e((string) $meta['image_type']) : '';
        $imageWidth = isset($meta['image_width']) && (int) $meta['image_width'] > 0 ? (int) $meta['image_width'] : 0;
        $imageHeight = isset($meta['image_height']) && (int) $meta['image_height'] > 0 ? (int) $meta['image_height'] : 0;
        $siteName = e(self::SITE_NAME);

        // Replace existing <title> and strip static SEO/Open Graph/Twitter tags so social crawlers never read stale defaults first
        if (preg_match('/<title>.*?<\/title>/is', $html)) {
            $html = preg_replace('/<title>.*?<\/title>/is', "<title>{$title}</title>", $html, 1) ?? $html;
        }
        $html = preg_replace('/<meta\s+name=["\'](?:description|keywords|robots|twitter:[^"\']+)["\'][^>]*>\s*/is', '', $html) ?? $html;
        $html = preg_replace('/<meta\s+property=["\']og:[^"\']+["\'][^>]*>\s*/is', '', $html) ?? $html;
        $html = preg_replace('/<link\s+rel=["\']canonical["\'][^>]*>\s*/is', '', $html) ?? $html;

        $tags = [
            "<meta name=\"description\" content=\"{$description}\" />",
            "<meta name=\"keywords\" content=\"{$keywords}\" />",
            "<meta name=\"robots\" content=\"{$robots}\" />",
            "<link rel=\"canonical\" href=\"{$canonical}\" />",
            "<meta property=\"og:site_name\" content=\"{$siteName}\" />",
            "<meta property=\"og:type\" content=\"{$ogType}\" />",
            "<meta property=\"og:title\" content=\"{$title}\" />",
            "<meta property=\"og:description\" content=\"{$description}\" />",
            "<meta property=\"og:url\" content=\"{$canonical}\" />",
            "<meta property=\"og:image\" content=\"{$image}\" />",
        ];
        if (str_starts_with((string) $meta['image'], 'https://')) {
            $tags[] = "<meta property=\"og:image:secure_url\" content=\"{$image}\" />";
        }
        if ($imageType !== '') {
            $tags[] = "<meta property=\"og:image:type\" content=\"{$imageType}\" />";
        }
        if ($imageWidth > 0 && $imageHeight > 0) {
            $tags[] = "<meta property=\"og:image:width\" content=\"{$imageWidth}\" />";
            $tags[] = "<meta property=\"og:image:height\" content=\"{$imageHeight}\" />";
        }
        $tags[] = "<meta property=\"og:image:alt\" content=\"{$imageAlt}\" />";
        $tags[] = '<meta name="twitter:card" content="summary_large_image" />';
        $tags[] = "<meta name=\"twitter:title\" content=\"{$title}\" />";
        $tags[] = "<meta name=\"twitter:description\" content=\"{$description}\" />";
        $tags[] = "<meta name=\"twitter:image\" content=\"{$image}\" />";
        $tags[] = "<meta name=\"twitter:image:alt\" content=\"{$imageAlt}\" />";

        foreach ($meta['json_ld'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                $safeJson = str_replace('</script', '<\/script', $json);
                $tags[] = "<script type=\"application/ld+json\">{$safeJson}</script>";
            }
        }

        $headBlock = "\n    ".implode("\n    ", $tags)."\n  ";
        if (stripos($html, '</head>') !== false) {
            $html = preg_replace('/<\/head>/i', $headBlock.'</head>', $html, 1) ?? $html;
        }

        // Add semantic noscript content for crawlers that inspect raw HTML before JS execution
        if (stripos($html, '</body>') !== false && $meta['robots'] !== 'noindex, nofollow') {
            $heading = e($meta['heading']);
            $linksMarkup = '';
            foreach ($meta['noscript_links'] as $link) {
                $href = e($link['href']);
                $label = e($link['label']);
                $linksMarkup .= "<li><a href=\"{$href}\">{$label}</a></li>";
            }
            $navMarkup = $linksMarkup !== '' ? "<nav aria-label=\"Primary sections\"><ul>{$linksMarkup}</ul></nav>" : '';
            $noscript = "\n    <noscript><main><h1>{$heading}</h1><p>{$description}</p>{$navMarkup}</main></noscript>\n  ";
            $html = preg_replace('/<\/body>/i', $noscript.'</body>', $html, 1) ?? $html;
        }

        return $html;
    }

    public function baseUrl(Request $request): string
    {
        $configured = rtrim((string) config('app.url', ''), '/');
        if ($configured !== '' && ! str_contains($configured, 'localhost') && ! str_contains($configured, '127.0.0.1')) {
            return $configured;
        }

        return rtrim($request->getSchemeAndHttpHost(), '/');
    }

    private function isPrivatePath(string $lower): bool
    {
        foreach ([
            '/dashboard',
            '/account',
            '/login',
            '/register',
            '/reset-password',
            '/moodle',
            '/demo',
            '/local-account',
            '/saved',
            '/search',
            '/apply',
        ] as $prefix) {
            if ($lower === $prefix || str_starts_with($lower, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function staticRouteMeta(string $lower): array
    {
        $routes = [
            '/' => [
                'title' => 'YERH — Your Education Resource Hub Kenya',
                'heading' => 'Your Education Resource Hub (YERH)',
                'description' => 'Ideas, LMS courses, funding opportunities, mentorship, and real stories for Kenya’s next generation of entrepreneurs.',
                'keywords' => 'YERH, Your Education Resource Hub, YERH Kenya, youth entrepreneurship, YERH LMS, Kenyan startups',
            ],
            '/learn' => [
                'title' => 'YERH LMS — Online Entrepreneurship Courses & Learning Hub | YERH',
                'heading' => 'YERH LMS — Online Courses & Learning Pathways',
                'description' => 'Access the YERH LMS (Learning Management System) for structured Moodle entrepreneurship courses, venture incubation pathways, and verified certificates in Kenya.',
                'keywords' => 'YERH LMS, Your Education Resource Hub LMS, YERH Moodle, YERH courses, Kenya entrepreneurship courses, online business training',
                'preserve_description' => true,
            ],
            '/opportunities' => [
                'title' => 'Opportunities — Funding, Grants & Market Access | YERH',
                'heading' => 'Youth Venture Opportunities',
                'description' => 'Explore curated grants, seed funding, fellowships, and market access opportunities for Kenyan youth-led ventures on YERH.',
                'keywords' => 'YERH opportunities, youth grants Kenya, startup funding Kenya, entrepreneurship fellowships',
            ],
            '/events' => [
                'title' => 'Events, Workshops & Bootcamps | YERH',
                'heading' => 'YERH Events & Workshops',
                'description' => 'Reserve your seat for entrepreneurship workshops, bootcamps, pitch sessions, and webinars hosted across the YERH ecosystem.',
                'keywords' => 'YERH events, entrepreneurship workshops Kenya, startup bootcamps Nairobi',
            ],
            '/marketplace' => [
                'title' => 'YERH Shop — Youth-Led Products & Ventures in Kenya | YERH',
                'heading' => 'YERH Shop & Youth Venture Directory',
                'description' => 'Discover vetted youth-led businesses and Made-in-Kenya products incubated through the Your Education Resource Hub.',
                'keywords' => 'YERH Shop, YERH marketplace, Kenyan youth businesses, student startups Kenya',
            ],
            '/resources' => [
                'title' => 'Entrepreneurship Resources & Guides | YERH',
                'heading' => 'Entrepreneurship Learning Resources',
                'description' => 'Practical guides, startup checklists, funding preparation toolkits, and business planning resources from YERH.',
                'keywords' => 'YERH resources, startup guides Kenya, business plan templates',
            ],
            '/entrepreneurship/startups' => [
                'title' => 'New Start-Ups Pathway | YERH',
                'heading' => 'New Start-Ups Guide',
                'description' => 'Validate your business idea, understand customers, keep records, and launch your first startup with YERH.',
                'keywords' => 'new startups Kenya, idea validation, YERH startups',
            ],
            '/entrepreneurship/advanced' => [
                'title' => 'Intermediate & Advanced Business Pathway | YERH',
                'heading' => 'Intermediate & Advanced Business',
                'description' => 'Strengthen business operations, financial management, and growth strategy for scaling youth enterprises.',
                'keywords' => 'growing business Kenya, SME operations, YERH intermediate business',
            ],
            '/entrepreneurship/wellbeing' => [
                'title' => 'Founder Well-Being & Sustainable Habits | YERH',
                'heading' => 'General and Well-Being',
                'description' => 'Build resilient leadership and healthy working habits alongside your entrepreneurial journey.',
                'keywords' => 'entrepreneur wellbeing, founder mental health, YERH',
            ],
            '/entrepreneurship/funding' => [
                'title' => 'Startup Funding & Readiness Pathway | YERH',
                'heading' => 'Funding Preparation & Youth Funds',
                'description' => 'Navigate grants, investment readiness, compliance, and youth enterprise funds in Kenya.',
                'keywords' => 'startup funding Kenya, Youth Enterprise Development Fund, YERH funding',
            ],
            '/publications' => [
                'title' => 'Publications — Stories, Blogs & Reports | YERH',
                'heading' => 'YERH Publications',
                'description' => 'Read founder success stories, community blog articles, and youth entrepreneurship research reports.',
                'keywords' => 'YERH publications, entrepreneurship research Kenya, youth stories',
            ],
            '/publications/stories' => [
                'title' => 'Success Stories — Kenyan Youth Founders | YERH',
                'heading' => 'Entrepreneur Success Stories',
                'description' => 'Meet young Kenyan founders turning ambition into thriving enterprises across agribusiness, technology, and services.',
                'keywords' => 'YERH My Story, Kenyan entrepreneur stories, youth founders',
            ],
            '/publications/blogs' => [
                'title' => 'Blogs & Entrepreneurship Articles | YERH',
                'heading' => 'YERH Blogs & Insights',
                'description' => 'Practical perspectives, research insights, and entrepreneurship commentary from the YERH community.',
                'keywords' => 'YERH blog, entrepreneurship articles Kenya',
            ],
            '/publications/reports' => [
                'title' => 'Research Reports & Policy Briefs | YERH',
                'heading' => 'Reports & Advocacy Briefs',
                'description' => 'Download reports, research papers, and policy briefs on youth entrepreneurship in Kenya.',
                'keywords' => 'YERH reports, youth enterprise research briefs Kenya',
            ],
            '/forums' => [
                'title' => 'Community Forums — Ask Founders & Mentors | YERH',
                'heading' => 'YERH Community Forums',
                'description' => 'Ask questions, share experiences, and connect with entrepreneurs and mentors on the YERH public forums.',
                'keywords' => 'YERH forums, startup community Kenya, mentor Q&A',
            ],
            '/groups' => [
                'title' => 'Community Groups & WhatsApp Circles | YERH',
                'heading' => 'YERH Community Groups',
                'description' => 'Join curated founder circles and peer WhatsApp groups organized by industry and stage on YERH.',
                'keywords' => 'YERH groups, entrepreneur circles Kenya, startup peer groups',
            ],
            '/careers' => [
                'title' => 'Careers & Collaboration Pathways | YERH',
                'heading' => 'Collaborate with YERH',
                'description' => 'Explore dedicated pathways to register an institution, join as a mentor, become an ecosystem partner, or invest in vetted youth ventures.',
                'keywords' => 'YERH careers, partner with YERH, YERH mentorship, invest in youth startups Kenya',
            ],
            '/careers/institutions' => [
                'title' => 'Register Institution — High Schools, Universities & Hubs | YERH',
                'heading' => 'Register Your Institution on YERH',
                'description' => 'Onboard your high school, university, or innovation hub to unlock Moodle classrooms, verified student affiliation, cohort tracking, and certificates.',
                'keywords' => 'register institution YERH, university entrepreneurship portal, high school enterprise hub Kenya',
            ],
            '/careers/mentorships' => [
                'title' => 'Mentorships — Become a YERH Mentor | YERH',
                'heading' => 'YERH Mentorships',
                'description' => 'Coach incubated Kenyan founders across institutions with unified Moodle access, structured stage grading, and course royalty opportunities.',
                'keywords' => 'YERH mentorships, become a startup mentor Kenya, youth enterprise coaching',
            ],
            '/careers/partnerships' => [
                'title' => 'Partnerships — Co-Host Events & Programmes | YERH',
                'heading' => 'YERH Partnerships',
                'description' => 'Partner with YERH to host entrepreneurship workshops and bootcamps, propose training courses, and connect with youth-led ventures.',
                'keywords' => 'YERH partnerships, ecosystem partner Kenya, sponsor youth startups',
            ],
            '/careers/invest' => [
                'title' => 'Invest — Back Vetted Youth Enterprises | YERH',
                'heading' => 'Invest in YERH Ventures',
                'description' => 'Discover milestone-verified, incubation-ready youth enterprises across Kenya and co-design grants, fellowships, or seed investments with YERH.',
                'keywords' => 'invest in Kenyan youth startups, impact investing Kenya, YERH invest',
            ],
            '/institutions/apply' => [
                'title' => 'Register Institution — Partner Onboarding | YERH',
                'heading' => 'Onboard Your Institution',
                'description' => 'Apply to register your university, high school, or innovation hub on the Your Education Resource Hub.',
                'keywords' => 'institution onboarding YERH, partner school registration',
            ],
            '/about' => [
                'title' => 'About Us & Our Team | YERH',
                'heading' => 'About Your Education Resource Hub',
                'description' => 'Learn about the Your Education Resource Hub (YERH), our mission, partner institutions, and leadership team.',
                'keywords' => 'about YERH, KCA University YERH, University of Nottingham entrepreneurship',
            ],
            '/faq' => [
                'title' => 'Frequently Asked Questions (FAQ) | YERH',
                'heading' => 'Frequently Asked Questions',
                'description' => 'Answers to common questions about YERH LMS courses, incubation, mentorship, institutions, and opportunities.',
                'keywords' => 'YERH FAQ, YERH help, incubation questions',
            ],
            '/contact' => [
                'title' => 'Contact Us | YERH',
                'heading' => 'Contact YERH',
                'description' => 'Get in touch with the Your Education Resource Hub team in Nairobi, Kenya.',
                'keywords' => 'contact YERH, YERH Kenya support',
            ],
            '/privacy' => [
                'title' => 'Privacy Policy | YERH',
                'heading' => 'Privacy Policy',
                'description' => 'How the Your Education Resource Hub collects, protects, and uses personal information.',
                'keywords' => 'YERH privacy policy',
            ],
            '/terms' => [
                'title' => 'Terms and Conditions | YERH',
                'heading' => 'Terms and Conditions',
                'description' => 'Terms governing access to YERH courses, incubation pathways, marketplace listings, and community forums.',
                'keywords' => 'YERH terms and conditions',
            ],
            '/cookies' => [
                'title' => 'Cookie Policy | YERH',
                'heading' => 'Cookie Policy',
                'description' => 'Learn how YERH uses essential session cookies and browser storage.',
                'keywords' => 'YERH cookie policy',
            ],
        ];

        if (isset($routes[$lower])) {
            return $routes[$lower];
        }

        $leaf = ucwords(str_replace(['-', '_'], ' ', basename($lower)));

        return [
            'title' => ($leaf !== '' ? $leaf.' | ' : '').'YERH — Your Education Resource Hub',
            'heading' => $leaf !== '' ? $leaf : 'Your Education Resource Hub',
            'description' => 'Explore entrepreneurship courses, opportunities, stories, and community resources on YERH.',
            'keywords' => 'YERH, Your Education Resource Hub, Kenya entrepreneurship',
        ];
    }

    private function resolveCourse(string $baseUrl, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('learning_courses')) {
                return null;
            }
            $course = DB::table('learning_courses')
                ->where('slug', $slug)
                ->where('status', 'published')
                ->first(['title', 'slug', 'description', 'level', 'price', 'discount', 'cover_image']);
            if (! $course) {
                return null;
            }
            $title = "{$course->title} — YERH LMS Course | YERH";
            $description = Str::limit(trim((string) $course->description), 160);
            $path = '/learn/'.rawurlencode($course->slug);
            $canonical = $baseUrl.$path;
            $price = max(0, (float) $course->price - (float) $course->discount);

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $course->title,
                'description' => $description,
                'keywords' => "{$course->title}, YERH LMS, {$course->level}, entrepreneurship course Kenya",
                'image' => $course->cover_image ?: self::DEFAULT_IMAGE,
                'json_ld' => [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'Course',
                        'name' => $course->title,
                        'description' => $description,
                        'url' => $canonical,
                        'educationalLevel' => $course->level,
                        'provider' => [
                            '@type' => 'EducationalOrganization',
                            'name' => 'YERH LMS — Your Education Resource Hub',
                            'url' => $baseUrl.'/learn',
                        ],
                        'offers' => [
                            '@type' => 'Offer',
                            'price' => $price,
                            'priceCurrency' => 'KES',
                            'availability' => 'https://schema.org/InStock',
                            'url' => $canonical,
                        ],
                    ],
                    $this->breadcrumbsForPath($baseUrl, $path, $course->title),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveOpportunity(string $baseUrl, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('engagement_opportunities')) {
                return null;
            }
            $opp = DB::table('engagement_opportunities')
                ->where('slug', $slug)
                ->where('status', 'published')
                ->first();
            if (! $opp) {
                return null;
            }
            $sector = $opp->sector ?? $opp->category ?? 'Entrepreneurship';
            $title = "{$opp->title} — {$opp->category} Opportunity | YERH";
            $rawSummary = trim(strip_tags((string) ($opp->summary ?: $opp->description)));
            $description = Str::limit(preg_replace('/\s+/', ' ', $rawSummary) ?: $opp->title, 160);
            $path = '/opportunities/'.rawurlencode($opp->slug);
            $coverImage = trim((string) ($opp->image ?? ''));

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $opp->title,
                'description' => $description,
                'keywords' => "{$opp->title}, {$opp->organiser}, {$sector}, {$opp->category}, YERH opportunities",
                'image' => $coverImage !== '' ? $coverImage : self::DEFAULT_IMAGE,
                'image_alt' => trim("{$opp->title} — {$opp->organiser}", ' —'),
                'json_ld' => [
                    $this->webPageJsonLd($baseUrl, $path, $title, $description),
                    $this->breadcrumbsForPath($baseUrl, $path, $opp->title),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveEvent(string $baseUrl, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('engagement_events')) {
                return null;
            }
            $event = DB::table('engagement_events')
                ->where('slug', $slug)
                ->where('status', 'published')
                ->first(['title', 'slug', 'summary', 'venue', 'starts_at', 'ends_at']);
            if (! $event) {
                return null;
            }
            $title = "{$event->title} — Event | YERH";
            $description = Str::limit(trim((string) $event->summary), 160);
            $path = '/events/'.rawurlencode($event->slug);

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $event->title,
                'description' => $description,
                'keywords' => "{$event->title}, YERH events, {$event->venue}",
                'json_ld' => [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'Event',
                        'name' => $event->title,
                        'description' => $description,
                        'startDate' => $event->starts_at,
                        'endDate' => $event->ends_at,
                        'location' => [
                            '@type' => 'Place',
                            'name' => $event->venue,
                        ],
                        'organizer' => [
                            '@type' => 'Organization',
                            'name' => self::SITE_NAME,
                            'url' => $baseUrl,
                        ],
                    ],
                    $this->breadcrumbsForPath($baseUrl, $path, $event->title),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveEditorial(string $baseUrl, string $kind, string $segment, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('editorial_content')) {
                return null;
            }
            $row = DB::table('editorial_content')
                ->where('kind', $kind)
                ->where('slug', $slug)
                ->where('status', 'published')
                ->first(['payload', 'updated_at']);
            if (! $row) {
                return null;
            }
            $data = json_decode((string) $row->payload, true);
            if (! is_array($data) || empty($data['title'])) {
                return null;
            }
            $title = "{$data['title']} | YERH";
            $description = Str::limit(trim((string) ($data['excerpt'] ?? '')), 160);
            $path = "/publications/{$segment}/".rawurlencode($slug);
            $image = ! empty($data['image']) ? (string) $data['image'] : self::DEFAULT_IMAGE;

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => (string) $data['title'],
                'description' => $description !== '' ? $description : 'Read this story on YERH.',
                'keywords' => "{$data['title']}, ".($data['category'] ?? 'Entrepreneurship').', YERH',
                'og_type' => 'article',
                'image' => $image,
                'json_ld' => [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'Article',
                        'headline' => (string) $data['title'],
                        'description' => $description,
                        'image' => $this->absoluteUrl($baseUrl, $image),
                        'datePublished' => $data['publishedAt'] ?? $row->updated_at,
                        'publisher' => [
                            '@type' => 'Organization',
                            'name' => self::SITE_NAME,
                            'url' => $baseUrl,
                        ],
                    ],
                    $this->breadcrumbsForPath($baseUrl, $path, (string) $data['title']),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveMarketplaceProduct(string $baseUrl, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('venture_products')) {
                return null;
            }
            $product = DB::table('venture_products as p')
                ->join('ventures as v', 'v.id', '=', 'p.venture_id')
                ->where('p.slug', $slug)
                ->where('p.moderation', 'approved')
                ->first(['p.name', 'p.slug', 'p.summary', 'p.price', 'v.name as venture', 'v.sector']);
            if (! $product) {
                return null;
            }
            $title = "{$product->name} by {$product->venture} — YERH Shop | YERH";
            $description = Str::limit(trim((string) $product->summary), 160);
            $path = '/marketplace/'.rawurlencode($product->slug);

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $product->name,
                'description' => $description,
                'keywords' => "{$product->name}, {$product->venture}, {$product->sector}, YERH Shop",
                'json_ld' => [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'Product',
                        'name' => $product->name,
                        'description' => $description,
                        'brand' => ['@type' => 'Brand', 'name' => $product->venture],
                        'offers' => [
                            '@type' => 'Offer',
                            'price' => (float) $product->price,
                            'priceCurrency' => 'KES',
                            'url' => $baseUrl.$path,
                        ],
                    ],
                    $this->breadcrumbsForPath($baseUrl, $path, $product->name),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveTeamMember(string $baseUrl, string $memberId): ?array
    {
        try {
            $members = $this->loadPublishedTeamMembers();
            $needle = strtolower(trim($memberId));
            $member = null;
            foreach ($members as $entry) {
                if (! is_array($entry) || ! empty($entry['hidden'])) {
                    continue;
                }
                if (strtolower((string) ($entry['id'] ?? '')) === $needle) {
                    $member = $entry;
                    break;
                }
            }
            if ($member === null) {
                return null;
            }

            $vacant = ! empty($member['vacant']);
            $name = trim((string) ($member['name'] ?? ''));
            $role = trim((string) ($member['role'] ?? ''));
            $displayName = $vacant ? ($role !== '' ? $role : $name) : ($name !== '' ? $name : $role);
            $displayRole = $vacant ? 'Open Executive Role' : $role;
            $title = $displayRole !== '' && strcasecmp($displayName, $displayRole) !== 0
                ? "{$displayName} — {$displayRole} | YERH Team"
                : "{$displayName} | YERH Team";
            $rawDesc = trim((string) ($member['positioning'] ?: ($member['bio'] ?? '')));
            $description = Str::limit(preg_replace('/\s+/', ' ', strip_tags($rawDesc)) ?: $title, 160);
            $path = '/about/team/'.rawurlencode((string) $member['id']);
            $profileImage = ! $vacant ? trim((string) ($member['image'] ?? '')) : '';
            $image = $profileImage !== '' ? $profileImage : self::DEFAULT_IMAGE;

            $personSchema = [
                '@context' => 'https://schema.org',
                '@type' => 'Person',
                'name' => $displayName,
                'jobTitle' => $displayRole,
                'description' => $description,
                'url' => $baseUrl.$path,
                'image' => $this->absoluteUrl($baseUrl, $image),
                'worksFor' => [
                    '@type' => 'Organization',
                    'name' => self::SITE_NAME,
                    'url' => $baseUrl.'/',
                ],
            ];
            if (! empty($member['linkedinUrl']) && is_string($member['linkedinUrl'])) {
                $personSchema['sameAs'] = [$member['linkedinUrl']];
            }

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $displayName,
                'description' => $description,
                'keywords' => "{$displayName}, {$displayRole}, YERH team, Your Education Resource Hub",
                'og_type' => 'profile',
                'image' => $image,
                'image_alt' => $displayRole !== '' ? "{$displayName} — {$displayRole}" : $displayName,
                'json_ld' => [
                    $personSchema,
                    $this->breadcrumbsForPath($baseUrl, $path, $displayName),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadPublishedTeamMembers(): array
    {
        if (Schema::hasTable('cms_documents')) {
            $doc = DB::table('cms_documents')->where('section', 'team')->first(['published_payload']);
            if ($doc && ! empty($doc->published_payload)) {
                $decoded = json_decode((string) $doc->published_payload, true);
                if (is_array($decoded['members'] ?? null)) {
                    return $decoded['members'];
                }
            }
        }

        $fallback = database_path('seeders/data/team.json');
        if (is_file($fallback)) {
            $decoded = json_decode((string) file_get_contents($fallback), true);
            if (is_array($decoded['members'] ?? null)) {
                return $decoded['members'];
            }
        }

        return [];
    }

    private function resolveGroup(string $baseUrl, string $slug): ?array
    {
        try {
            if (! Schema::hasTable('community_groups')) {
                return null;
            }
            $group = DB::table('community_groups')
                ->where('slug', $slug)
                ->where('is_active', true)
                ->first(['name', 'slug', 'category', 'description']);
            if (! $group) {
                return null;
            }
            $path = '/groups/'.rawurlencode($group->slug);
            $title = "{$group->name} — Community Group | YERH";
            $description = Str::limit(trim((string) $group->description), 160);

            return $this->finalize($baseUrl, $path, [
                'title' => $title,
                'heading' => $group->name,
                'description' => $description,
                'keywords' => "{$group->name}, {$group->category}, YERH community groups",
                'json_ld' => [
                    $this->webPageJsonLd($baseUrl, $path, $title, $description),
                    $this->breadcrumbsForPath($baseUrl, $path, $group->name),
                ],
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lookupCmsPage(string $path): ?array
    {
        try {
            if (! Schema::hasTable('cms_documents')) {
                return null;
            }
            $raw = DB::table('cms_documents')->where('section', 'site')->value('published_payload');
            if (! is_string($raw) || $raw === '') {
                return null;
            }
            $site = json_decode($raw, true);
            $pages = is_array($site['pages'] ?? null) ? $site['pages'] : [];
            if (isset($pages[$path]) && is_array($pages[$path])) {
                return $pages[$path];
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function homepageJsonLd(string $baseUrl): array
    {
        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => self::SITE_NAME,
                'alternateName' => ['YERH', 'YERH Kenya', 'YERH LMS'],
                'url' => $baseUrl.'/',
                'logo' => $baseUrl.'/media/yerh-wordmark.webp',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressLocality' => 'Nairobi',
                    'addressCountry' => 'KE',
                ],
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => self::SITE_NAME,
                'alternateName' => 'YERH',
                'url' => $baseUrl.'/',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $baseUrl.'/search?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => 'Key YERH Sections',
                'itemListElement' => [
                    ['@type' => 'SiteNavigationElement', 'position' => 1, 'name' => 'YERH LMS & Courses', 'url' => $baseUrl.'/learn'],
                    ['@type' => 'SiteNavigationElement', 'position' => 2, 'name' => 'Opportunities', 'url' => $baseUrl.'/opportunities'],
                    ['@type' => 'SiteNavigationElement', 'position' => 3, 'name' => 'Events', 'url' => $baseUrl.'/events'],
                    ['@type' => 'SiteNavigationElement', 'position' => 4, 'name' => 'YERH Shop', 'url' => $baseUrl.'/marketplace'],
                    ['@type' => 'SiteNavigationElement', 'position' => 5, 'name' => 'Register Institution', 'url' => $baseUrl.'/careers/institutions'],
                    ['@type' => 'SiteNavigationElement', 'position' => 6, 'name' => 'Mentorships', 'url' => $baseUrl.'/careers/mentorships'],
                    ['@type' => 'SiteNavigationElement', 'position' => 7, 'name' => 'Partnerships', 'url' => $baseUrl.'/careers/partnerships'],
                    ['@type' => 'SiteNavigationElement', 'position' => 8, 'name' => 'Invest', 'url' => $baseUrl.'/careers/invest'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lmsJsonLd(string $baseUrl): array
    {
        $courses = [];
        try {
            if (Schema::hasTable('learning_courses')) {
                $rows = DB::table('learning_courses')
                    ->where('status', 'published')
                    ->orderBy('title')
                    ->limit(25)
                    ->get(['title', 'slug', 'description', 'level']);
                foreach ($rows as $idx => $row) {
                    $courses[] = [
                        '@type' => 'ListItem',
                        'position' => $idx + 1,
                        'item' => [
                            '@type' => 'Course',
                            'name' => $row->title,
                            'description' => Str::limit(trim((string) $row->description), 160),
                            'url' => $baseUrl.'/learn/'.rawurlencode($row->slug),
                            'provider' => [
                                '@type' => 'EducationalOrganization',
                                'name' => 'YERH LMS — Your Education Resource Hub',
                                'url' => $baseUrl.'/learn',
                            ],
                        ],
                    ];
                }
            }
        } catch (Throwable) {
            // Fall back to static LMS structured data when DB is unavailable.
        }

        $schemas = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => 'YERH LMS — Online Entrepreneurship Courses & Learning Hub',
                'alternateName' => ['YERH LMS', 'YERH Courses', 'YERH Moodle'],
                'url' => $baseUrl.'/learn',
                'description' => 'Official YERH LMS (Learning Management System) for entrepreneurship courses, Moodle classrooms, venture incubation, and verified certificates.',
                'isPartOf' => ['@type' => 'WebSite', 'name' => self::SITE_NAME, 'url' => $baseUrl.'/'],
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'EducationalOrganization',
                'name' => 'YERH LMS — Your Education Resource Hub',
                'alternateName' => 'YERH LMS',
                'url' => $baseUrl.'/learn',
                'sameAs' => [$baseUrl.'/'],
            ],
            $this->breadcrumbsForPath($baseUrl, '/learn', 'YERH LMS & Courses'),
        ];

        if ($courses !== []) {
            $schemas[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => 'YERH LMS Courses',
                'itemListElement' => $courses,
            ];
        }

        return $schemas;
    }

    /**
     * @return array<string, mixed>
     */
    private function webPageJsonLd(string $baseUrl, string $path, string $title, string $description): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $title,
            'description' => $description,
            'url' => $baseUrl.($path === '/' ? '/' : $path),
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => self::SITE_NAME,
                'url' => $baseUrl.'/',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function breadcrumbsForPath(string $baseUrl, string $path, string $currentLabel): array
    {
        $items = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Home',
                'item' => $baseUrl.'/',
            ],
        ];

        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $accum = '';
        foreach ($segments as $index => $segment) {
            $accum .= '/'.$segment;
            $isLast = $index === count($segments) - 1;
            $label = $isLast
                ? $currentLabel
                : ucwords(str_replace(['-', '_'], ' ', rawurldecode($segment)));
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 2,
                'name' => $label,
                'item' => $baseUrl.$accum,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *   title: string,
     *   description: string,
     *   keywords: string,
     *   canonical: string,
     *   robots: string,
     *   og_type: string,
     *   image: string,
     *   heading: string,
     *   json_ld: array<int, array<string, mixed>>,
     *   noscript_links: array<int, array{href: string, label: string}>
     * }
     */
    private function finalize(string $baseUrl, string $path, array $data): array
    {
        $canonical = $baseUrl.($path === '/' ? '/' : $path);
        $rawImage = (string) ($data['image'] ?? self::DEFAULT_IMAGE);
        $image = $this->absoluteUrl($baseUrl, $rawImage);
        $mediaMeta = $this->resolveCmsMediaMeta($rawImage);

        return [
            'title' => (string) ($data['title'] ?? self::SITE_NAME),
            'description' => (string) ($data['description'] ?? 'Your Education Resource Hub Kenya.'),
            'keywords' => (string) ($data['keywords'] ?? 'YERH, Your Education Resource Hub, YERH LMS'),
            'canonical' => $canonical,
            'robots' => (string) ($data['robots'] ?? 'index, follow'),
            'og_type' => (string) ($data['og_type'] ?? 'website'),
            'image' => $image,
            'image_alt' => (string) ($data['image_alt'] ?? $data['title'] ?? self::SITE_NAME),
            'image_type' => $mediaMeta['mime_type'],
            'image_width' => $mediaMeta['width'],
            'image_height' => $mediaMeta['height'],
            'heading' => (string) ($data['heading'] ?? $data['title'] ?? self::SITE_NAME),
            'json_ld' => is_array($data['json_ld'] ?? null) ? $data['json_ld'] : [],
            'noscript_links' => [
                ['href' => '/learn', 'label' => 'YERH LMS & Online Courses'],
                ['href' => '/opportunities', 'label' => 'Opportunities & Grants'],
                ['href' => '/events', 'label' => 'Events & Workshops'],
                ['href' => '/marketplace', 'label' => 'YERH Shop'],
                ['href' => '/publications', 'label' => 'Success Stories & Publications'],
                ['href' => '/forums', 'label' => 'Community Forums'],
                ['href' => '/groups', 'label' => 'Community Groups'],
                ['href' => '/careers/institutions', 'label' => 'Register Institution'],
                ['href' => '/careers/mentorships', 'label' => 'Mentorships'],
                ['href' => '/careers/partnerships', 'label' => 'Partnerships'],
                ['href' => '/careers/invest', 'label' => 'Invest'],
            ],
        ];
    }

    /**
     * @return array{mime_type: string, width: int, height: int}
     */
    private function resolveCmsMediaMeta(string $asset): array
    {
        if (preg_match('#/api/v1/cms/media/([0-9a-f-]{36})#i', $asset, $m)) {
            try {
                if (Schema::hasTable('cms_media')) {
                    $row = DB::table('cms_media')
                        ->where('uuid', strtolower($m[1]))
                        ->first(['mime_type', 'width', 'height']);
                    if ($row) {
                        return [
                            'mime_type' => (string) ($row->mime_type ?? ''),
                            'width' => (int) ($row->width ?? 0),
                            'height' => (int) ($row->height ?? 0),
                        ];
                    }
                }
            } catch (Throwable) {
                // Ignore metadata lookup errors.
            }
        }

        $lower = strtolower(parse_url($asset, PHP_URL_PATH) ?: $asset);
        $mime = match (true) {
            str_ends_with($lower, '.png') => 'image/png',
            str_ends_with($lower, '.jpg'), str_ends_with($lower, '.jpeg') => 'image/jpeg',
            str_ends_with($lower, '.webp') => 'image/webp',
            default => '',
        };

        return ['mime_type' => $mime, 'width' => 0, 'height' => 0];
    }

    private function absoluteUrl(string $baseUrl, string $asset): string
    {
        if (preg_match('#^https?://#i', $asset)) {
            return $asset;
        }
        if (str_starts_with($asset, '/ui/media/')) {
            return $baseUrl.substr($asset, 3);
        }

        return $baseUrl.'/'.ltrim($asset, '/');
    }
}
