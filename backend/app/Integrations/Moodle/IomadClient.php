<?php

namespace App\Integrations\Moodle;

use App\Domain\Schools\SchoolKind;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

final readonly class IomadClient
{
    public function __construct(
        private string $siteUrl,
        private string $token,
        private string $baseDomain = 'feiso.me',
        private string $scheme = 'https',
        private string $port = '',
        private string $userAuth = 'manual',
        private string $defaultCountry = 'KE',
        private string $defaultCity = 'Nairobi',
        private string $ssoSecret = '',
    ) {}

    public function isConfigured(): bool
    {
        return trim($this->siteUrl) !== '' && trim($this->token) !== '';
    }

    public function hasSsoSecret(): bool
    {
        return trim($this->ssoSecret) !== '';
    }

    public function signedAdminLaunchUrl(?int $companyId = null, string $destination = 'dashboard'): string
    {
        $dest = in_array($destination, ['dashboard', 'clone_blueprint'], true)
            ? $destination
            : 'dashboard';

        if (! $this->hasSsoSecret()) {
            return $dest === 'clone_blueprint'
                ? $this->siteUrl().'/local/yerhschools/clone_blueprint.php'.($companyId && $companyId > 0 ? '?target='.$companyId : '')
                : $this->siteUrl().'/my/';
        }

        $json = json_encode([
            'admin' => true,
            'company_id' => ($companyId && $companyId > 0) ? $companyId : 0,
            'dest' => $dest,
            'exp' => time() + 120,
            'nonce' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR);

        $payload = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $payload, trim($this->ssoSecret));

        return $this->siteUrl().'/local/yerhschools/sso.php?payload='.rawurlencode($payload).'&sig='.rawurlencode($sig);
    }

    public function siteUrl(): string
    {
        return rtrim(trim($this->siteUrl), '/');
    }

    public function baseDomain(): string
    {
        $domain = trim($this->baseDomain);
        $domain = preg_replace('#^https?://#i', '', $domain) ?? $domain;

        return trim(rtrim($domain, '/'), '.') ?: 'feiso.me';
    }

    public function hostnameFor(string $subdomain): string
    {
        return SchoolKind::buildHostname($subdomain, $this->baseDomain());
    }

    public function portalUrlFor(string $subdomain, ?string $hostname = null): string
    {
        $scheme = in_array(Str::lower(trim($this->scheme)), ['http', 'https'], true)
            ? Str::lower(trim($this->scheme))
            : 'https';
        $host = trim((string) ($hostname ?: $this->hostnameFor($subdomain)));
        $port = trim($this->port);
        if ($port !== '' && ! str_contains($host, ':')) {
            $host .= ':'.$port;
        }

        return $scheme.'://'.$host;
    }

    public function call(string $function, array $params = []): mixed
    {
        if (! $this->isConfigured()) {
            throw new LogicException('Configure IOMAD_URL and IOMAD_TOKEN before provisioning schools.');
        }

        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20)
            ->withoutRedirecting()
            ->post($this->siteUrl().'/webservice/rest/server.php', [
                ...$params,
                'wstoken' => $this->token,
                'wsfunction' => $function,
                'moodlewsrestformat' => 'json',
            ]);

        $payload = $response->json();

        if (! $response->successful()) {
            Log::warning('IOMAD REST request failed at HTTP layer.', [
                'wsfunction' => $function,
                'status' => $response->status(),
            ]);
            throw new RuntimeException('IOMAD web service request failed (HTTP '.$response->status().').');
        }

        if (is_array($payload) && (isset($payload['exception']) || isset($payload['errorcode']))) {
            Log::warning('IOMAD web service returned an error.', [
                'wsfunction' => $function,
                'errorcode' => $payload['errorcode'] ?? null,
                'message' => $payload['message'] ?? null,
            ]);
            $reason = is_string($payload['message'] ?? null) && trim($payload['message']) !== ''
                ? trim($payload['message'])
                : 'IOMAD rejected the web service request.';
            throw new RuntimeException($reason);
        }

        return $payload;
    }

    /**
     * Find an IOMAD company by shortname if it already exists.
     *
     * @return array<string, mixed>|null
     */
    public function findCompanyByShortname(string $shortname): ?array
    {
        try {
            $payload = $this->call('block_iomad_company_admin_get_companies', [
                'criteria' => [[
                    'key' => 'shortname',
                    'value' => $shortname,
                ]],
            ]);
        } catch (RuntimeException) {
            return null;
        }

        $companies = is_array($payload) && isset($payload['companies']) && is_array($payload['companies'])
            ? $payload['companies']
            : (is_array($payload) ? $payload : []);

        foreach ($companies as $company) {
            if (is_array($company) && is_numeric($company['id'] ?? null)) {
                return $company;
            }
        }

        return null;
    }

    public function createOrUpdateCompany(
        string $name,
        string $shortname,
        string $hostname,
        ?int $existingCompanyId = null,
        bool $suspended = false,
    ): int {
        $iomadName = Str::limit(trim($name), 50, '');
        $iomadShortname = Str::limit(trim($shortname), 25, '');

        if ($existingCompanyId !== null && $existingCompanyId > 0) {
            $this->call('block_iomad_company_admin_edit_companies', [
                'companies' => [[
                    'id' => $existingCompanyId,
                    'name' => $iomadName,
                    'shortname' => $iomadShortname,
                    'code' => $iomadShortname,
                    'city' => $this->defaultCity,
                    'country' => $this->defaultCountry,
                    'hostname' => $hostname,
                    'suspended' => $suspended ? 1 : 0,
                ]],
            ]);

            return $existingCompanyId;
        }

        $existing = $this->findCompanyByShortname($iomadShortname);
        if ($existing !== null && is_numeric($existing['id'] ?? null)) {
            $companyId = (int) $existing['id'];
            $this->call('block_iomad_company_admin_edit_companies', [
                'companies' => [[
                    'id' => $companyId,
                    'name' => $iomadName,
                    'shortname' => $iomadShortname,
                    'code' => $iomadShortname,
                    'city' => $this->defaultCity,
                    'country' => $this->defaultCountry,
                    'hostname' => $hostname,
                    'suspended' => $suspended ? 1 : 0,
                ]],
            ]);

            return $companyId;
        }

        $createPayload = [
            'companies' => [[
                'name' => $iomadName,
                'shortname' => $iomadShortname,
                'code' => $iomadShortname,
                'address' => '',
                'city' => $this->defaultCity,
                'region' => '',
                'postcode' => '',
                'country' => $this->defaultCountry,
                'hostname' => $hostname,
                'theme' => 'iomadboost',
                'maincolor' => '#192c57',
                'headingcolor' => '#192c57',
                'linkcolor' => '#192c57',
                'custom1' => '',
                'custom2' => '',
                'custom3' => '',
                'suspendafter' => 0,
                'suspended' => $suspended ? 1 : 0,
            ]],
        ];

        try {
            $created = $this->call('block_iomad_company_admin_create_companies', $createPayload);
        } catch (RuntimeException $exception) {
            // Upstream IOMAD 5.1 creates the company cleanly but its create_companies_returns()
            // still declares the removed `companyterminated` field as required, triggering
            // `Invalid response value detected` right after commit. Recover by fetching it.
            $recovered = $this->findCompanyByShortname($iomadShortname);
            if ($recovered !== null && is_numeric($recovered['id'] ?? null)) {
                return (int) $recovered['id'];
            }

            throw $exception;
        }

        $record = is_array($created) ? ($created[0] ?? $created) : null;
        if (! is_array($record) || ! is_numeric($record['id'] ?? null)) {
            throw new RuntimeException('IOMAD did not return a company identifier.');
        }

        return (int) $record['id'];
    }

    public function setCompanySuspended(int $companyId, bool $suspended): void
    {
        if ($companyId < 1 || ! $this->isConfigured()) {
            return;
        }

        $this->call('block_iomad_company_admin_edit_companies', [
            'companies' => [[
                'id' => $companyId,
                'suspended' => $suspended ? 1 : 0,
            ]],
        ]);
    }

    /**
     * Create or update the school Principal / Headteacher user in IOMAD.
     *
     * @return array{id: int, username: string, temporary_password: string|null, created: bool}
     */
    public function ensurePrincipalUser(
        string $fullName,
        string $email,
        ?string $phone,
        string $schoolShortname,
        ?string $temporaryPassword = null,
    ): array {
        $normalizedEmail = Str::lower(trim($email));
        $names = SchoolKind::splitName($fullName);
        $normalizedPhone = $phone !== null && trim($phone) !== ''
            ? SchoolKind::normalizeKenyaPhone($phone)
            : '';

        $existing = $this->call('core_user_get_users_by_field', [
            'field' => 'email',
            'values' => [$normalizedEmail],
        ]);

        if (is_array($existing) && isset($existing[0]['id']) && is_numeric($existing[0]['id'])) {
            $userId = (int) $existing[0]['id'];
            $username = is_string($existing[0]['username'] ?? null) && $existing[0]['username'] !== ''
                ? $existing[0]['username']
                : $normalizedEmail;

            $update = [
                'id' => $userId,
                'firstname' => $names['firstname'],
                'lastname' => $names['lastname'],
                'email' => $normalizedEmail,
                'suspended' => 0,
            ];
            if ($normalizedPhone !== '') {
                $update['phone1'] = $normalizedPhone;
            }
            if ($temporaryPassword !== null && $temporaryPassword !== '' && $this->userAuth === 'manual') {
                $update['auth'] = 'manual';
                $update['password'] = $temporaryPassword;
                $update['preferences'] = [
                    ['type' => 'auth_forcepasswordchange', 'value' => '1'],
                ];
            }

            $this->call('core_user_update_users', ['users' => [$update]]);

            return [
                'id' => $userId,
                'username' => $username,
                'temporary_password' => $temporaryPassword,
                'created' => false,
            ];
        }

        $username = $normalizedEmail;
        $byUsername = $this->call('core_user_get_users_by_field', [
            'field' => 'username',
            'values' => [$username],
        ]);
        if (is_array($byUsername) && isset($byUsername[0]['id'])) {
            $username = Str::lower($schoolShortname).'_principal_'.substr(sha1($normalizedEmail), 0, 6);
        }

        $password = ($temporaryPassword !== null && $temporaryPassword !== '')
            ? $temporaryPassword
            : self::generateTemporaryPassword();

        $payload = [
            'username' => $username,
            'auth' => $this->userAuth,
            'firstname' => $names['firstname'],
            'lastname' => $names['lastname'],
            'email' => $normalizedEmail,
            'idnumber' => 'principal_'.$schoolShortname,
            'city' => $this->defaultCity,
            'country' => $this->defaultCountry,
            'preferences' => [
                ['type' => 'auth_forcepasswordchange', 'value' => '1'],
            ],
        ];
        if ($normalizedPhone !== '') {
            $payload['phone1'] = $normalizedPhone;
        }
        if ($this->userAuth === 'manual') {
            $payload['password'] = $password;
        }

        $created = $this->call('core_user_create_users', [
            'users' => [$payload],
        ]);

        if (! is_array($created) || ! isset($created[0]['id']) || ! is_numeric($created[0]['id'])) {
            throw new RuntimeException('IOMAD did not return a created principal user identifier.');
        }

        return [
            'id' => (int) $created[0]['id'],
            'username' => $username,
            'temporary_password' => $this->userAuth === 'manual' ? $password : null,
            'created' => true,
        ];
    }

    public function assignCompanyManager(int $iomadUserId, int $companyId, int $departmentId = 0): void
    {
        $response = $this->call('block_iomad_company_admin_assign_users', [
            'users' => [[
                'userid' => $iomadUserId,
                'companyid' => $companyId,
                'departmentid' => $departmentId,
                'managertype' => 1,
                'educator' => 1,
            ]],
        ]);

        if (is_array($response) && isset($response['users'][0]['result']) && $response['users'][0]['result'] === false) {
            $reason = is_string($response['users'][0]['message'] ?? null) && trim($response['users'][0]['message']) !== ''
                ? trim($response['users'][0]['message'])
                : 'IOMAD could not assign the Principal as Company Manager.';
            throw new RuntimeException($reason);
        }
    }

    /**
     * Provision or sync a school Company and its Principal / Headteacher Company Manager in IOMAD.
     *
     * @return array{
     *     company_id: int,
     *     shortname: string,
     *     subdomain: string,
     *     hostname: string,
     *     portal_url: string,
     *     principal_user_id: int,
     *     principal_username: string,
     *     temporary_password: string|null,
     *     principal_created: bool
     * }
     */
    public function provisionSchool(
        string $schoolName,
        string $subdomain,
        string $principalName,
        string $principalEmail,
        ?string $principalPhone = null,
        ?int $existingCompanyId = null,
        bool $suspended = false,
        ?string $temporaryPassword = null,
    ): array {
        $shortname = SchoolKind::shortnameFromSubdomain($subdomain);
        $hostname = $this->hostnameFor($subdomain);
        $portalUrl = $this->portalUrlFor($subdomain, $hostname);

        $companyId = $this->createOrUpdateCompany(
            name: $schoolName,
            shortname: $shortname,
            hostname: $hostname,
            existingCompanyId: $existingCompanyId,
            suspended: $suspended,
        );

        $principal = $this->ensurePrincipalUser(
            fullName: $principalName,
            email: $principalEmail,
            phone: $principalPhone,
            schoolShortname: $shortname,
            temporaryPassword: $temporaryPassword,
        );

        $this->assignCompanyManager($principal['id'], $companyId);

        return [
            'company_id' => $companyId,
            'shortname' => $shortname,
            'subdomain' => $subdomain,
            'hostname' => $hostname,
            'portal_url' => $portalUrl,
            'principal_user_id' => $principal['id'],
            'principal_username' => $principal['username'],
            'temporary_password' => $principal['temporary_password'],
            'principal_created' => $principal['created'],
        ];
    }

    public static function generateTemporaryPassword(): string
    {
        return 'Yerh!'.Str::upper(Str::random(3)).random_int(100, 999).Str::lower(Str::random(3));
    }
}
