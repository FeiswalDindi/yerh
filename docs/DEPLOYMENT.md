# VPS Deployment & SEO Indexing Guide

This document defines the clean, hierarchical directory structure, server configuration, and Search Engine Optimization (SEO) setup for deploying **YERH** (`yerh-laravel`) onto a production VPS.

## 1. Hierarchical Project Structure

```text
/var/www/yerh/
├── backend/                     # Laravel 12 API, Auth, CMS, Moodle Bridge, Server-side SEO
│   ├── app/
│   │   ├── Console/Commands/    # yerh:seed-content, yerh:bootstrap-admin
│   │   ├── Domain/              # Programme, incubation, learning, engagement rules
│   │   ├── Http/Controllers/    # FrontendController (SEO injector), SitemapController, APIs
│   │   ├── Integrations/Moodle/ # Moodle LMS bridge & progress sync
│   │   └── Services/            # SeoMetadataResolver, ImageOptimizer
│   ├── config/
│   ├── database/                # Migrations & seeders/data
│   ├── public/                  # VPS WEB ROOT (Nginx/Apache DocumentRoot)
│   │   ├── index.php
│   │   ├── robots.txt
│   │   └── ui/                  # Compiled React SPA assets (`npm run build:laravel`)
│   ├── routes/                  # Modular route groups (web, cms, community, engagement, learning, ...)
│   └── storage/                 # Private uploads, logs, caches (writable by www-data)
├── frontend/                    # React + TypeScript + Vite SPA source
│   ├── public/                  # Static brand & media assets
│   └── src/
│       ├── app/                 # Routing, providers, preloaders
│       ├── config/              # Brand, media, navigation config
│       ├── domain/              # Domain types & validation
│       ├── features/            # Feature modules (careers, benefits, community, home, platform/server/cms, ...)
│       ├── layout/              # Header, Footer, SiteLayout, MobileNavigationDrawer
│       ├── services/            # Typed Laravel API repositories
│       └── shared/              # PageIntro, Breadcrumb, SEO hooks, SmartImage
├── deploy/                      # Ready-to-use VPS templates
│   ├── nginx/yerh.conf          # HTTPS, gzip, trailing-slash canonicalization, /ui/ caching
│   ├── supervisor/yerh-worker.conf
│   └── cron/yerh-scheduler
├── docs/                        # Architecture, deployment, audit & testing documentation
└── scripts/                     # Local database & maintenance utilities
```

> **Note:** Legacy local archives (`archive/`) and transient caches (`dist/`, `.vite/`, `.runtime/`) are kept outside Git and outside the production web root. Keep private `.env` files, database dumps, and Composer auth tokens outside Git.

## 2. Production VPS Migration Steps

1. **Provision stack:** PHP 8.4+ (`fpm`, `mbstring`, `xml`, `curl`, `zip`, `gd`, `pdo_mysql`, `bcmath`, `intl`), MySQL/MariaDB 10.6+, Node.js 22+, Composer 2, Nginx, Supervisor, Certbot.
2. **Clone & configure environment:**
   ```bash
   git clone --branch yerh-laravel https://github.com/FeiswalDindi/yerh.git /var/www/yerh
   cd /var/www/yerh
   cp backend/.env.example backend/.env
   cp frontend/.env.example frontend/.env.production
   ```
   Set production values in `backend/.env` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, `SESSION_SECURE_COOKIE=true`, `DB_*`, `MAIL_*`, `MOODLE_*`, `GOOGLE_CLIENT_*`) and `VITE_ENABLE_LARAVEL_ACCOUNT_DIALOG=true` in `frontend/.env.production`.
3. **Install dependencies & compile the UI into `backend/public/ui`:**
   ```bash
   composer --working-dir=backend install --no-dev --optimize-autoloader
   npm --prefix frontend ci
   npm --prefix frontend run build:laravel
   ```
4. **Migrate, seed baseline CMS/content, and optimize caches:**
   ```bash
   cd /var/www/yerh/backend
   php artisan key:generate --force
   php artisan migrate --force
   php artisan yerh:seed-content
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. **Configure Nginx, Supervisor & Cron:**
   - Copy `deploy/nginx/yerh.conf` to `/etc/nginx/sites-available/yerh.conf`, update `server_name` and SSL certificate paths, symlink into `/etc/nginx/sites-enabled/`, and run `sudo nginx -t && sudo systemctl reload nginx`.
   - Copy `deploy/supervisor/yerh-worker.conf` to `/etc/supervisor/conf.d/yerh-worker.conf` and run `sudo supervisorctl reread && sudo supervisorctl update`.
   - Install `deploy/cron/yerh-scheduler` into `www-data`'s crontab.
   - Ensure `www-data` owns `backend/storage` and `backend/bootstrap/cache`.

## 3. Search Engine Optimization (SEO) & Clean Indexing

To ensure targeted searches such as **"YERH LMS"**, **"YERH Opportunities"**, **"YERH Partnerships"**, and individual courses or stories surface their exact page directly (rather than falling back to the homepage):

- **Server-side meta & JSON-LD injection:** `FrontendController` uses `SeoMetadataResolver` to inject route-specific `<title>`, `<meta name="description">`, `<meta name="keywords">`, `<link rel="canonical">`, Open Graph (`og:*`), Twitter Cards, `robots` directives (`noindex, nofollow` on `/dashboard`, `/account`, `/login`, `/register`, `/moodle/*`), JSON-LD structured data (`Organization`, `WebSite`, `Course`, `Event`, `Article`, `CollectionPage`, `BreadcrumbList`), and crawler-readable `<noscript>` headings directly into the HTML response before JavaScript executes.
- **Dedicated LMS visibility:** `/learn` is optimized for **"YERH LMS"** (with Course & EducationalOrganization structured data), and `/lms` issues a permanent `301` redirect to `/learn` to consolidate search authority.
- **Dynamic XML Sitemap & Robots:**
  - `/sitemap.xml` dynamically indexes all public hierarchical routes plus published courses, opportunities, events, stories, blogs, reports, groups, shop listings, and custom CMS pages.
  - `/robots.txt` allows public crawling, blocks private/auth routes, and advertises `Sitemap: <APP_URL>/sitemap.xml`.
- **Post-launch verification:** Submit `https://<your-domain>/sitemap.xml` in Google Search Console and Bing Webmaster Tools and verify rich results for `/`, `/learn`, `/opportunities`, and `/careers/*`.
