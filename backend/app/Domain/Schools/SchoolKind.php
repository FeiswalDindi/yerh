<?php

namespace App\Domain\Schools;

use Illuminate\Support\Str;

final class SchoolKind
{
    public const PRIMARY = 'primary-school';

    public const HIGH = 'high-school';

    public const UNIVERSITY = 'university';

    public const HUB = 'hub';

    /** @var list<string> */
    public const K12_KINDS = [self::PRIMARY, self::HIGH];

    /** @var list<string> */
    public const TERTIARY_KINDS = [self::UNIVERSITY, self::HUB];

    /** @var list<string> */
    public const ALL_KINDS = [self::PRIMARY, self::HIGH, self::UNIVERSITY, self::HUB];

    /** @var list<string> */
    public const RESERVED_SUBDOMAINS = [
        'www',
        'api',
        'admin',
        'learn',
        'schools',
        'school',
        'mail',
        'smtp',
        'imap',
        'pop',
        'webmail',
        'cpanel',
        'ftp',
        'cdn',
        'static',
        'assets',
        'yerh',
        'moodle',
        'iomad',
        'lms',
        'app',
        'auth',
        'sso',
        'portal',
        'dashboard',
        'status',
        'blog',
        'docs',
        'help',
        'support',
        'billing',
        'pay',
        'mpesa',
        'dev',
        'staging',
        'test',
        'ns1',
        'ns2',
        'mx',
        'localhost',
    ];

    public static function isSchool(?string $kind): bool
    {
        return is_string($kind) && in_array($kind, self::K12_KINDS, true);
    }

    public static function label(?string $kind): string
    {
        return match ($kind) {
            self::PRIMARY => 'Primary school',
            self::HIGH => 'High school',
            self::UNIVERSITY => 'University',
            self::HUB => 'Innovation hub',
            default => ucfirst((string) $kind),
        };
    }

    /**
     * Normalize a school subdomain label (lowercase alphanumeric & single hyphens, 2–50 chars).
     */
    public static function normalizeSubdomain(?string $raw, ?string $fallbackName = null): string
    {
        $source = trim((string) $raw);
        if ($source === '' && is_string($fallbackName)) {
            $source = $fallbackName;
        }

        // Strip scheme/domain suffixes if the admin pasted a full URL or hostname.
        $source = preg_replace('#^https?://#i', '', $source) ?? $source;
        $source = explode('/', $source)[0];
        $source = explode('.', $source)[0];

        $slug = Str::slug($source, '-');
        $slug = trim(substr($slug, 0, 50), '-');

        return $slug;
    }

    public static function isValidSubdomain(string $subdomain): bool
    {
        if (strlen($subdomain) < 2 || strlen($subdomain) > 50) {
            return false;
        }

        if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{0,48}[a-z0-9])?$/', $subdomain);
    }

    public static function shortnameFromSubdomain(string $subdomain): string
    {
        $clean = preg_replace('/[^a-z0-9]+/', '', Str::lower($subdomain)) ?? '';
        if ($clean === '') {
            $clean = 'school';
        }

        return substr($clean, 0, 24);
    }

    public static function buildHostname(string $subdomain, ?string $baseDomain = null): string
    {
        $domain = trim((string) ($baseDomain ?: config('services.iomad.base_domain', 'feiso.me')));
        $domain = preg_replace('#^https?://#i', '', $domain) ?? $domain;
        $domain = trim(rtrim($domain, '/'), '.');

        return $subdomain.'.'.$domain;
    }

    public static function buildPortalUrl(string $subdomain, ?string $hostname = null): string
    {
        $scheme = Str::lower(trim((string) config('services.iomad.scheme', 'https')));
        if (! in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'https';
        }

        $host = trim((string) ($hostname ?: self::buildHostname($subdomain)));
        $port = trim((string) config('services.iomad.port', ''));
        if ($port !== '' && ! str_contains($host, ':')) {
            $host .= ':'.$port;
        }

        return $scheme.'://'.$host;
    }

    /**
     * Normalize Kenyan phone numbers to standard local 10-digit 07XXXXXXXX / 01XXXXXXXX form.
     */
    public static function normalizeKenyaPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';

        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return '0'.substr($digits, 3);
        }

        if (str_starts_with($digits, '0254') && strlen($digits) === 13) {
            return '0'.substr($digits, 4);
        }

        if ((str_starts_with($digits, '7') || str_starts_with($digits, '1')) && strlen($digits) === 9) {
            return '0'.$digits;
        }

        return $digits !== '' ? $digits : trim($raw);
    }

    /**
     * Split a full name cleanly into Moodle firstname and lastname.
     *
     * @return array{firstname: string, lastname: string}
     */
    public static function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), 2, PREG_SPLIT_NO_EMPTY);
        $first = $parts[0] ?? 'School';
        $last = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : 'Administrator';

        return [
            'firstname' => Str::limit($first, 100, ''),
            'lastname' => Str::limit($last, 100, ''),
        ];
    }
}
