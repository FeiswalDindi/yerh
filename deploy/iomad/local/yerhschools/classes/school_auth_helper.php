<?php
namespace local_yerhschools;

defined('MOODLE_INTERNAL') || die();

/**
 * Resolves IOMAD 5.1 school companies from subdomains and maps student admission numbers +
 * Kenyan parent phone numbers cleanly onto globally unique Moodle user accounts.
 */
final class school_auth_helper
{
    public static function company_table(): string
    {
        return 'local_iomad_companies';
    }

    public static function company_users_table(): string
    {
        return 'local_iomad_company_users';
    }

    public static function department_table(): string
    {
        return 'local_iomad_company_departments';
    }

    public static function company_courses_table(): string
    {
        return 'local_iomad_company_courses';
    }

    public static function normalize_kenya_phone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';

        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return '0' . substr($digits, 3);
        }
        if (str_starts_with($digits, '0254') && strlen($digits) === 13) {
            return '0' . substr($digits, 4);
        }
        if ((str_starts_with($digits, '7') || str_starts_with($digits, '1')) && strlen($digits) === 9) {
            return '0' . $digits;
        }

        return $digits !== '' ? $digits : trim($raw);
    }

    public static function clean_admission_number(string $admNo): string
    {
        $clean = strtolower(trim($admNo));
        $clean = preg_replace('/[^a-z0-9]+/', '', $clean) ?? '';
        return $clean;
    }

    public static function student_username(string $companyShortname, string $admNo): string
    {
        $prefix = preg_replace('/[^a-z0-9]+/', '', strtolower(trim($companyShortname))) ?? 'school';
        $adm = self::clean_admission_number($admNo);
        return substr($prefix, 0, 24) . '_' . substr($adm, 0, 40);
    }

    public static function student_placeholder_email(string $companyShortname, string $admNo): string
    {
        $prefix = preg_replace('/[^a-z0-9]+/', '', strtolower(trim($companyShortname))) ?? 'school';
        $adm = self::clean_admission_number($admNo);
        return $adm . '@' . $prefix . '.schools.yerh.local';
    }

    /**
     * Resolve the IOMAD company record from HTTP Host header or explicit ?school= / ?code= param.
     */
    public static function resolve_company(?string $host = null, ?string $schoolParam = null): ?\stdClass
    {
        global $DB;

        $table = self::company_table();

        if ($schoolParam !== null && trim($schoolParam) !== '') {
            $needle = strtolower(trim($schoolParam));
            $company = $DB->get_record_sql(
                "SELECT * FROM {{$table}} WHERE LOWER(shortname) = :s OR LOWER(code) = :c",
                ['s' => $needle, 'c' => $needle],
                IGNORE_MULTIPLE
            );
            if ($company) {
                return $company;
            }
        }

        $rawHost = $host ?? ($_SERVER['HTTP_X_YERH_SCHOOL_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');
        $cleanHost = strtolower(trim(explode(':', (string) $rawHost)[0]));
        if ($cleanHost === '' || $cleanHost === '127.0.0.1' || $cleanHost === 'localhost') {
            return null;
        }

        // Exact hostname match (e.g. alliance.schools.feiso.me or alliance.localhost)
        $company = $DB->get_record_sql(
            "SELECT * FROM {{$table}} WHERE LOWER(hostname) = :h",
            ['h' => $cleanHost],
            IGNORE_MULTIPLE
        );
        if ($company) {
            return $company;
        }

        // Fallback: first subdomain label matching company shortname (e.g. alliance.localhost or alliance.schools.feiso.me)
        $parts = explode('.', $cleanHost);
        if (count($parts) >= 2 && ! in_array($parts[0], ['www', 'schools', 'learn', 'api', 'localhost'], true)) {
            $label = preg_replace('/[^a-z0-9]+/', '', $parts[0]) ?? '';
            if ($label !== '') {
                $company = $DB->get_record_sql(
                    "SELECT * FROM {{$table}} WHERE LOWER(shortname) = :s OR LOWER(code) = :c",
                    ['s' => $label, 'c' => $label],
                    IGNORE_MULTIPLE
                );
                if ($company) {
                    return $company;
                }
            }
        }

        return null;
    }

    /**
     * Resolve candidate (username, password) pairs for a unified school login form:
     * - Principals, HODs, Teachers sign in with email or Moodle username + password.
     * - Students sign in with Admission Number + Parent Phone Number (auto-prefixed to <school>_<adm>).
     *
     * @return array{username: string, passwords: list<string>, user: \stdClass|null}
     */
    public static function resolve_login(\stdClass $company, string $identifier, string $rawPassword): array
    {
        global $DB;

        $trimmedId = trim($identifier);
        $lowerId = strtolower($trimmedId);
        $normalizedPhone = self::normalize_kenya_phone($rawPassword);
        $passwords = array_values(array_unique(array_filter([$rawPassword, $normalizedPhone], fn ($v) => $v !== '')));

        $user = null;
        if (str_contains($lowerId, '@')) {
            $user = $DB->get_record('user', ['email' => $lowerId, 'deleted' => 0], '*', IGNORE_MULTIPLE);
        }
        if (! $user) {
            $user = $DB->get_record('user', ['username' => $lowerId, 'deleted' => 0], '*', IGNORE_MULTIPLE);
        }
        if (! $user) {
            $studentUsername = self::student_username((string) $company->shortname, $trimmedId);
            $user = $DB->get_record('user', ['username' => $studentUsername, 'deleted' => 0], '*', IGNORE_MULTIPLE);
        }

        if (! $user) {
            return [
                'username' => $lowerId,
                'passwords' => $passwords,
                'user' => null,
            ];
        }

        // Enforce tenant isolation: user must belong to this IOMAD company (or be a site admin).
        if (! is_siteadmin($user->id)) {
            $belongs = $DB->record_exists(self::company_users_table(), [
                'companyid' => (int) $company->id,
                'userid' => (int) $user->id,
            ]);
            if (! $belongs) {
                return [
                    'username' => $lowerId,
                    'passwords' => [],
                    'user' => null,
                ];
            }
        }

        return [
            'username' => (string) $user->username,
            'passwords' => $passwords,
            'user' => $user,
        ];
    }

    /**
     * Find or create an IOMAD 5.1 department (Grade / Form / Stream) under the school's root department.
     */
    public static function ensure_department(int $companyId, string $className): int
    {
        global $DB;

        $deptTable = self::department_table();
        $root = $DB->get_record($deptTable, ['companyid' => $companyId, 'parentid' => 0], '*', IGNORE_MULTIPLE);
        $parentId = $root ? (int) $root->id : 0;

        $cleanName = trim($className);
        if ($cleanName === '') {
            return $parentId;
        }

        $existing = $DB->get_record_sql(
            "SELECT * FROM {{$deptTable}} WHERE companyid = :cid AND LOWER(name) = :name",
            ['cid' => $companyId, 'name' => strtolower($cleanName)],
            IGNORE_MULTIPLE
        );
        if ($existing) {
            return (int) $existing->id;
        }

        $shortname = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $cleanName) ?? 'class');
        $shortname = trim(substr($shortname, 0, 24), '_') ?: 'class';

        $dept = new \stdClass();
        $dept->name = $cleanName;
        $dept->shortname = $shortname;
        $dept->companyid = $companyId;
        $dept->parentid = $parentId;

        return (int) $DB->insert_record($deptTable, $dept);
    }
}
