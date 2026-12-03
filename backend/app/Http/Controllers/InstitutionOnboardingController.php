<?php

namespace App\Http\Controllers;

use App\Domain\Schools\SchoolKind;
use App\Integrations\Moodle\IomadClient;
use App\Models\User;
use App\Notifications\InstitutionOnboardingDecision;
use App\Notifications\SchoolPrincipalWelcome;
use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class InstitutionOnboardingController extends Controller
{
    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution_name' => ['required', 'string', 'min:2', 'max:160'],
            'kind' => ['required', Rule::in(SchoolKind::ALL_KINDS)],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_email' => ['required', 'email', 'max:254'],
            'contact_phone' => ['required', 'string', 'min:6', 'max:40'],
            'website' => ['nullable', 'url:http,https', 'max:300'],
            'allowed_domains' => ['nullable'],
            'preferred_subdomain' => ['nullable', 'string', 'max:80'],
            'agreement_reference' => ['nullable', 'string', 'max:180'],
            'agreement' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $isSchool = SchoolKind::isSchool($data['kind']);
        $domains = $isSchool ? [] : $this->parseAndValidateDomains($data['allowed_domains'] ?? null);
        $name = trim($data['institution_name']);
        $slug = Str::slug($name);
        if ($slug === '' || $slug === 'yerh') {
            throw ValidationException::withMessages(['institution_name' => 'Enter a valid institution name.']);
        }

        $preferredSubdomain = null;
        if ($isSchool) {
            $rawSub = trim((string) ($data['preferred_subdomain'] ?? ''));
            $preferredSubdomain = $rawSub !== ''
                ? SchoolKind::normalizeSubdomain($rawSub)
                : SchoolKind::normalizeSubdomain(null, $name);
            if (! SchoolKind::isValidSubdomain($preferredSubdomain)) {
                throw ValidationException::withMessages([
                    'preferred_subdomain' => 'Enter a valid school subdomain (letters, numbers, and hyphens).',
                ]);
            }
            if (DB::table('institutions')->where('iomad_subdomain', $preferredSubdomain)->exists()) {
                throw ValidationException::withMessages([
                    'preferred_subdomain' => "The subdomain '{$preferredSubdomain}' is already taken.",
                ]);
            }
        }

        $agreementFile = $request->file('agreement');
        $storedPath = $agreementFile?->storeAs('onboarding-agreements', Str::uuid()->toString().'.pdf', 'local');
        abort_if($storedPath === false, 500, 'Could not store the agreement document.');
        $agreementName = $agreementFile ? mb_substr($agreementFile->getClientOriginalName(), 0, 180) : null;

        try {
            $id = DB::transaction(function () use ($data, $name, $slug, $domains, $preferredSubdomain, $storedPath, $agreementName) {
                if (DB::table('institutions')->where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['institution_name' => 'An institution with this name is already registered.']);
                }

                $pendingConflict = DB::table('institution_onboarding_applications')
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->get(['institution_name'])
                    ->contains(fn ($row) => Str::slug($row->institution_name) === $slug);

                if ($pendingConflict) {
                    throw ValidationException::withMessages(['institution_name' => 'A pending onboarding application already exists for this institution.']);
                }

                return DB::table('institution_onboarding_applications')->insertGetId([
                    'institution_name' => $name,
                    'kind' => $data['kind'],
                    'contact_name' => trim($data['contact_name']),
                    'contact_email' => Str::lower(trim($data['contact_email'])),
                    'contact_phone' => trim($data['contact_phone']),
                    'website' => isset($data['website']) && trim($data['website']) !== '' ? trim($data['website']) : null,
                    'allowed_domains' => $domains !== [] ? json_encode($domains, JSON_THROW_ON_ERROR) : null,
                    'preferred_subdomain' => $preferredSubdomain,
                    'agreement_reference' => isset($data['agreement_reference']) && trim($data['agreement_reference']) !== ''
                        ? trim($data['agreement_reference'])
                        : null,
                    'agreement_path' => $storedPath,
                    'agreement_name' => $agreementName,
                    'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, 3);
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        $contactName = trim($data['contact_name']);
        $contactEmail = Str::lower(trim($data['contact_email']));

        WorkspaceNotifier::notifyAdmins(
            "New institution onboarding request from {$name} ({$data['kind']}).",
            '/dashboard/workspace?tab=approvals&view=institutions',
            "New institution onboarding request: {$name}",
            'Review application',
        );

        WorkspaceNotifier::notifyExternalEmail(
            $contactEmail,
            $contactName,
            "Institution onboarding application received: {$name}",
            "Thank you for submitting the partner institution onboarding application for {$name}.\n\nOur administration team will review your institution details and agreement documentation and notify you at {$contactEmail} once a decision is made.",
            'Check YERH Hub',
            '/',
        );

        return response()->json(['data' => ['id' => $id, 'status' => 'pending']], 201);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $rows = DB::table('institution_onboarding_applications as app')
            ->leftJoin('institutions as inst', 'inst.id', '=', 'app.institution_id')
            ->select(
                'app.*',
                'inst.slug as institution_slug',
            )
            ->orderByRaw("CASE WHEN app.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('app.id')
            ->get()
            ->map(function ($row) {
                $row->allowed_domains = $this->decodeDomains($row->allowed_domains ?? null);
                $row->has_document = ! empty($row->agreement_path);
                unset($row->agreement_path);

                return $row;
            });

        return response()->json(['data' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function document(Request $request, int $id): StreamedResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $app = DB::table('institution_onboarding_applications')
            ->where('id', $id)
            ->first(['agreement_path', 'agreement_name']) ?? abort(404);

        abort_unless($app->agreement_path && Storage::disk('local')->exists($app->agreement_path), 404);

        return Storage::disk('local')->response($app->agreement_path, $app->agreement_name ?: 'onboarding-agreement.pdf', [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function review(Request $request, int $id, IomadClient $iomad): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1500'],
            'activate' => ['sometimes', 'boolean'],
            'provision_iomad' => ['sometimes', 'boolean'],
            'subdomain' => ['nullable', 'string', 'max:80'],
        ]);

        $actor = $request->user();
        $copiedAgreementPath = null;

        try {
            $outcome = DB::transaction(function () use ($actor, $id, $data, $iomad, &$copiedAgreementPath) {
                $app = DB::table('institution_onboarding_applications')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first() ?? abort(404);

                abort_unless($app->status === 'pending', 409, 'This onboarding application has already been decided.');

                $slug = null;
                $assignedUserId = null;
                $institutionId = null;
                $subdomain = null;
                $hostname = null;
                $isSchool = SchoolKind::isSchool($app->kind);

                if ($data['decision'] === 'approved') {
                    $slug = Str::slug($app->institution_name);
                    if ($slug === '' || $slug === 'yerh') {
                        throw ValidationException::withMessages(['decision' => 'The requested institution name cannot be provisioned.']);
                    }
                    if (DB::table('institutions')->where('slug', $slug)->exists()) {
                        throw ValidationException::withMessages(['decision' => 'An institution with this slug already exists.']);
                    }

                    $shortname = null;
                    if ($isSchool) {
                        $rawSub = trim((string) ($data['subdomain'] ?? $app->preferred_subdomain ?? ''));
                        $subdomain = $rawSub !== ''
                            ? SchoolKind::normalizeSubdomain($rawSub)
                            : SchoolKind::normalizeSubdomain(null, $app->institution_name);
                        if (! SchoolKind::isValidSubdomain($subdomain)) {
                            throw ValidationException::withMessages(['subdomain' => 'Enter a valid school subdomain.']);
                        }
                        if (DB::table('institutions')->where('iomad_subdomain', $subdomain)->exists()) {
                            throw ValidationException::withMessages(['subdomain' => "The subdomain '{$subdomain}' is already assigned to another school."]);
                        }
                        $shortname = SchoolKind::shortnameFromSubdomain($subdomain);
                        if (DB::table('institutions')->where('iomad_shortname', $shortname)->exists()) {
                            $shortname = substr($shortname, 0, 18).'_'.substr(sha1($slug), 0, 4);
                        }
                        $hostname = $iomad->hostnameFor($subdomain);
                    }

                    $active = (bool) ($data['activate'] ?? true);
                    $institutionId = DB::table('institutions')->insertGetId([
                        'slug' => $slug,
                        'name' => $app->institution_name,
                        'kind' => $app->kind,
                        'status' => $active ? 'active' : 'pending',
                        'agreement_reference' => $app->agreement_reference,
                        'allowed_domains' => $isSchool ? null : $app->allowed_domains,
                        'contact_email' => $app->contact_email,
                        'contact_phone' => $app->contact_phone,
                        'iomad_subdomain' => $subdomain,
                        'iomad_shortname' => $shortname,
                        'iomad_hostname' => $hostname,
                        'iomad_status' => $isSchool ? 'not_provisioned' : null,
                        'principal_name' => $isSchool ? $app->contact_name : null,
                        'principal_email' => $isSchool ? $app->contact_email : null,
                        'principal_phone' => $isSchool ? SchoolKind::normalizeKenyaPhone((string) $app->contact_phone) : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if (! empty($app->school_invitation_id)) {
                        DB::table('school_invitations')
                            ->where('id', $app->school_invitation_id)
                            ->update(['institution_id' => $institutionId, 'updated_at' => now()]);
                    }

                    if ($app->agreement_path && Storage::disk('local')->exists($app->agreement_path)) {
                        $copiedAgreementPath = 'institution-agreements/'.Str::uuid()->toString().'.pdf';
                        $copied = Storage::disk('local')->copy($app->agreement_path, $copiedAgreementPath);
                        abort_unless($copied, 500, 'Could not provision the uploaded agreement document.');
                        DB::table('institution_agreement_documents')->insert([
                            'institution_id' => $institutionId,
                            'uploaded_by' => $actor->id,
                            'reference' => $app->agreement_reference ?: 'Onboarding MOU',
                            'path' => $copiedAgreementPath,
                            'created_at' => now(),
                        ]);
                    }

                    if (! $isSchool) {
                        $coordinator = User::query()
                            ->whereRaw('LOWER(email) = ?', [Str::lower($app->contact_email)])
                            ->lockForUpdate()
                            ->first();

                        if ($coordinator
                            && $coordinator->role === 'guest'
                            && $coordinator->isActive()
                            && $coordinator->hasVerifiedEmail()
                            && ! DB::table('institution_memberships')->where('user_id', $coordinator->id)->exists()
                            && ! DB::table('institution_access')->where('user_id', $coordinator->id)->exists()
                            && ! DB::table('affiliation_applications')->where('pending_user_id', $coordinator->id)->exists()) {
                            DB::table('institution_access')->insert([
                                'institution_id' => $institutionId,
                                'user_id' => $coordinator->id,
                                'access' => 'manage',
                            ]);
                            $coordinator->forceFill(['role' => 'school_admin', 'requested_institution_id' => null])->save();
                            $assignedUserId = $coordinator->id;
                        }
                    }

                    DB::table('institution_onboarding_applications')->where('id', $id)->update([
                        'status' => 'approved',
                        'institution_id' => $institutionId,
                        'decision_note' => $data['note'] ?? null,
                        'reviewer_id' => $actor->id,
                        'reviewed_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('institution_onboarding_applications')->where('id', $id)->update([
                        'status' => 'rejected',
                        'decision_note' => $data['note'] ?? null,
                        'reviewer_id' => $actor->id,
                        'reviewed_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return [
                    'institution_id' => $institutionId,
                    'institution_name' => $app->institution_name,
                    'kind' => $app->kind,
                    'is_school' => $isSchool,
                    'contact_name' => $app->contact_name,
                    'contact_email' => $app->contact_email,
                    'contact_phone' => $app->contact_phone,
                    'slug' => $slug,
                    'subdomain' => $subdomain,
                    'hostname' => $hostname,
                    'assigned_user_id' => $assignedUserId,
                ];
            }, 3);
        } catch (Throwable $exception) {
            if ($copiedAgreementPath) {
                Storage::disk('local')->delete($copiedAgreementPath);
            }
            throw $exception;
        }

        $iomadProvisioned = false;
        $iomadPortalUrl = null;
        $iomadError = null;
        $temporaryPassword = null;

        if ($data['decision'] === 'approved'
            && $outcome['is_school']
            && $outcome['institution_id']
            && $outcome['subdomain']
            && (bool) ($data['provision_iomad'] ?? false)
            && $iomad->isConfigured()) {
            try {
                $provisioned = $iomad->provisionSchool(
                    schoolName: $outcome['institution_name'],
                    subdomain: $outcome['subdomain'],
                    principalName: $outcome['contact_name'],
                    principalEmail: $outcome['contact_email'],
                    principalPhone: $outcome['contact_phone'],
                );
                $iomadProvisioned = true;
                $iomadPortalUrl = $provisioned['portal_url'];
                $temporaryPassword = $provisioned['temporary_password'];

                DB::table('institutions')->where('id', $outcome['institution_id'])->update([
                    'iomad_company_id' => $provisioned['company_id'],
                    'iomad_shortname' => $provisioned['shortname'],
                    'iomad_subdomain' => $provisioned['subdomain'],
                    'iomad_hostname' => $provisioned['hostname'],
                    'iomad_status' => 'provisioned',
                    'iomad_provisioned_at' => now(),
                    'iomad_last_error' => null,
                    'principal_iomad_user_id' => $provisioned['principal_user_id'],
                    'principal_iomad_username' => $provisioned['principal_username'],
                    'updated_at' => now(),
                ]);

                Notification::route('mail', $outcome['contact_email'])->notify(
                    new SchoolPrincipalWelcome(
                        schoolName: $outcome['institution_name'],
                        kind: $outcome['kind'],
                        principalName: $outcome['contact_name'],
                        portalUrl: $provisioned['portal_url'],
                        username: $provisioned['principal_username'],
                        temporaryPassword: $provisioned['temporary_password'],
                    ),
                );
            } catch (Throwable $exception) {
                $iomadError = $exception->getMessage();
                Log::warning('Automatic IOMAD provisioning during school approval failed.', [
                    'institution_id' => $outcome['institution_id'],
                    'error' => $iomadError,
                ]);
                DB::table('institutions')->where('id', $outcome['institution_id'])->update([
                    'iomad_status' => 'error',
                    'iomad_last_error' => Str::limit($iomadError, 1000),
                    'updated_at' => now(),
                ]);
            }
        }

        if ($outcome['assigned_user_id']) {
            WorkspaceNotifier::notifyUser(
                $outcome['assigned_user_id'],
                "Your institution {$outcome['institution_name']} was approved and your coordinator portal is ready.",
                '/dashboard/workspace?tab=school&institution='.rawurlencode((string) $outcome['slug']),
            );
        }

        if (! $iomadProvisioned) {
            Notification::route('mail', $outcome['contact_email'])->notify(
                new InstitutionOnboardingDecision(
                    $outcome['institution_name'],
                    $data['decision'],
                    $data['note'] ?? null,
                    $outcome['slug'],
                    $outcome['kind'],
                    $outcome['subdomain'] ? $iomad->portalUrlFor($outcome['subdomain'], $outcome['hostname']) : null,
                ),
            );
        }

        return response()->json([
            'data' => [
                'status' => $data['decision'],
                'institution_slug' => $outcome['slug'],
                'iomad_provisioned' => $iomadProvisioned,
                'iomad_portal_url' => $iomadPortalUrl,
                'iomad_error' => $iomadError,
                'temporary_password' => $temporaryPassword,
            ],
        ]);
    }

    /**
     * @return list<string>
     */
    private function parseAndValidateDomains(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }

        $items = is_array($raw)
            ? $raw
            : preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach ($items as $item) {
            $clean = Str::lower(ltrim(trim((string) $item), '@'));
            if ($clean === '') {
                continue;
            }
            if (strlen($clean) > 120 || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $clean)) {
                throw ValidationException::withMessages([
                    'allowed_domains' => "Enter valid domain names (for example, students.example.edu), got '{$clean}'.",
                ]);
            }
            $normalized[] = $clean;
        }

        $unique = array_values(array_unique($normalized));
        if (count($unique) > 20) {
            throw ValidationException::withMessages(['allowed_domains' => 'You can list up to 20 domains.']);
        }

        return $unique;
    }

    /**
     * @return list<string>
     */
    private function decodeDomains(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? array_values($raw) : [];
    }
}
