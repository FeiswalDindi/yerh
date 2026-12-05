<?php

namespace App\Http\Controllers;

use App\Domain\Schools\SchoolKind;
use App\Integrations\Moodle\IomadClient;
use App\Notifications\SchoolInvitationSent;
use App\Notifications\SchoolPrincipalWelcome;
use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SchoolOnboardingController extends Controller
{
    public function iomadConfig(Request $request, IomadClient $iomad): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        return response()->json(['data' => [
            'configured' => $iomad->isConfigured(),
            'sso_enabled' => $iomad->hasSsoSecret(),
            'site_url' => $iomad->siteUrl(),
            'base_domain' => $iomad->baseDomain(),
            'scheme' => (string) config('services.iomad.scheme', 'https'),
            'port' => (string) config('services.iomad.port', ''),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function launchIomad(Request $request, IomadClient $iomad): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless($iomad->isConfigured(), 422, 'IOMAD integration is not configured.');

        $companyId = null;
        if ($request->filled('company_id') && ctype_digit((string) $request->query('company_id'))) {
            $parsed = (int) $request->query('company_id');
            if ($parsed > 0) {
                $companyId = $parsed;
            }
        } elseif ($request->filled('slug')) {
            $slug = trim((string) $request->query('slug'));
            $inst = DB::table('institutions')->where('slug', $slug)->first(['iomad_company_id']);
            if ($inst && ! empty($inst->iomad_company_id)) {
                $companyId = (int) $inst->iomad_company_id;
            }
        }

        $dest = trim((string) $request->query('dest', 'dashboard'));
        $url = $iomad->signedAdminLaunchUrl($companyId, $dest);

        if ($request->query('format') === 'json') {
            return response()
                ->json(['data' => ['url' => $url]])
                ->header('Cache-Control', 'no-store');
        }

        return redirect()->away($url);
    }

    public function invitations(Request $request, IomadClient $iomad): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $rows = DB::table('school_invitations as inv')
            ->leftJoin('users as inviter', 'inviter.id', '=', 'inv.invited_by')
            ->leftJoin('institution_onboarding_applications as app', 'app.id', '=', 'inv.application_id')
            ->leftJoin('institutions as inst', 'inst.id', '=', 'inv.institution_id')
            ->select(
                'inv.id',
                'inv.school_name',
                'inv.kind',
                'inv.email',
                'inv.contact_name',
                'inv.contact_phone',
                'inv.preferred_subdomain',
                'inv.note',
                'inv.expires_at',
                'inv.accepted_at',
                'inv.revoked_at',
                'inv.application_id',
                'inv.institution_id',
                'inv.created_at',
                'inviter.name as invited_by_name',
                'app.status as application_status',
                'inst.slug as institution_slug',
                'inst.iomad_subdomain as iomad_subdomain',
                'inst.iomad_hostname as iomad_hostname',
            )
            ->orderByDesc('inv.id')
            ->get()
            ->map(function ($row) use ($iomad) {
                $status = 'pending';
                if ($row->revoked_at !== null) {
                    $status = 'revoked';
                } elseif ($row->accepted_at !== null) {
                    $status = 'accepted';
                } elseif (now()->greaterThanOrEqualTo($row->expires_at)) {
                    $status = 'expired';
                }
                $row->status = $status;
                $activeSubdomain = $row->iomad_subdomain ?: $row->preferred_subdomain;
                if ($row->iomad_subdomain) {
                    $row->iomad_hostname = $iomad->hostnameFor((string) $row->iomad_subdomain);
                }
                $row->proposed_portal_url = $activeSubdomain
                    ? $iomad->portalUrlFor((string) $activeSubdomain)
                    : null;

                return $row;
            });

        return response()->json(['data' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function sendInvitation(Request $request, IomadClient $iomad): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $data = $request->validate([
            'school_name' => ['required', 'string', 'min:2', 'max:160'],
            'kind' => ['required', Rule::in(SchoolKind::K12_KINDS)],
            'email' => ['required', 'email', 'max:254'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'preferred_subdomain' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:1500'],
        ]);

        $schoolName = trim($data['school_name']);
        $email = Str::lower(trim($data['email']));
        $contactName = isset($data['contact_name']) && trim($data['contact_name']) !== ''
            ? trim($data['contact_name'])
            : null;
        $contactPhone = isset($data['contact_phone']) && trim($data['contact_phone']) !== ''
            ? trim($data['contact_phone'])
            : null;
        $note = isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null;

        $subdomainInput = trim((string) ($data['preferred_subdomain'] ?? ''));
        $preferredSubdomain = $subdomainInput !== ''
            ? SchoolKind::normalizeSubdomain($subdomainInput)
            : SchoolKind::normalizeSubdomain(null, $schoolName);

        if (! SchoolKind::isValidSubdomain($preferredSubdomain)) {
            throw ValidationException::withMessages([
                'preferred_subdomain' => 'Enter a valid subdomain (letters, numbers, and hyphens; cannot use a reserved name).',
            ]);
        }

        if (DB::table('institutions')->where('iomad_subdomain', $preferredSubdomain)->exists()) {
            throw ValidationException::withMessages([
                'preferred_subdomain' => "The subdomain '{$preferredSubdomain}' is already assigned to another school.",
            ]);
        }

        $rawToken = bin2hex(random_bytes(24));
        $inviteId = DB::table('school_invitations')->insertGetId([
            'school_name' => $schoolName,
            'kind' => $data['kind'],
            'email' => $email,
            'contact_name' => $contactName,
            'contact_phone' => $contactPhone,
            'preferred_subdomain' => $preferredSubdomain,
            'note' => $note,
            'token_hash' => hash('sha256', $rawToken),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inviteUrl = url('/schools/invite/'.$rawToken);

        Notification::route('mail', $email)->notify(
            new SchoolInvitationSent(
                schoolName: $schoolName,
                kind: $data['kind'],
                inviteUrl: $inviteUrl,
                contactName: $contactName,
                preferredSubdomain: $preferredSubdomain,
                note: $note,
            ),
        );

        return response()->json(['data' => [
            'id' => $inviteId,
            'invite_url' => $inviteUrl,
            'preferred_subdomain' => $preferredSubdomain,
            'proposed_portal_url' => $iomad->portalUrlFor($preferredSubdomain),
        ]], 201);
    }

    public function revokeInvitation(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $invite = DB::table('school_invitations')->where('id', $id)->first() ?? abort(404);
        abort_if($invite->accepted_at !== null, 409, 'Accepted school invitations cannot be revoked.');

        DB::table('school_invitations')->where('id', $id)->update([
            'revoked_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function previewInvitation(string $token, IomadClient $iomad): JsonResponse
    {
        $invite = DB::table('school_invitations')
            ->where('token_hash', hash('sha256', trim($token)))
            ->first();
        abort_unless($invite, 404);

        $expired = now()->greaterThanOrEqualTo($invite->expires_at);
        $valid = ! $expired && $invite->accepted_at === null && $invite->revoked_at === null;

        return response()->json(['data' => [
            'school_name' => $invite->school_name,
            'kind' => $invite->kind,
            'email' => $invite->email,
            'contact_name' => $invite->contact_name,
            'contact_phone' => $invite->contact_phone,
            'preferred_subdomain' => $invite->preferred_subdomain,
            'note' => $invite->note,
            'iomad_base_domain' => $iomad->baseDomain(),
            'valid' => $valid,
            'expired' => $expired,
            'accepted' => $invite->accepted_at !== null,
            'revoked' => $invite->revoked_at !== null,
        ]])->header('Cache-Control', 'no-store');
    }

    public function acceptInvitation(Request $request, string $token): JsonResponse
    {
        $hash = hash('sha256', trim($token));

        $data = $request->validate([
            'school_name' => ['required', 'string', 'min:2', 'max:160'],
            'kind' => ['required', Rule::in(SchoolKind::K12_KINDS)],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_email' => ['required', 'email', 'max:254'],
            'contact_phone' => ['required', 'string', 'min:6', 'max:40'],
            'preferred_subdomain' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url:http,https', 'max:300'],
            'agreement_reference' => ['nullable', 'string', 'max:180'],
            'agreement' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $schoolName = trim($data['school_name']);
        $slug = Str::slug($schoolName);
        if ($slug === '' || $slug === 'yerh') {
            throw ValidationException::withMessages(['school_name' => 'Enter a valid school name.']);
        }

        $subdomainRaw = trim((string) ($data['preferred_subdomain'] ?? ''));
        $subdomain = $subdomainRaw !== ''
            ? SchoolKind::normalizeSubdomain($subdomainRaw)
            : SchoolKind::normalizeSubdomain(null, $schoolName);

        if (! SchoolKind::isValidSubdomain($subdomain)) {
            throw ValidationException::withMessages([
                'preferred_subdomain' => 'Choose a valid school subdomain (letters, numbers, and hyphens).',
            ]);
        }

        $agreementFile = $request->file('agreement');
        $storedPath = $agreementFile?->storeAs('onboarding-agreements', Str::uuid()->toString().'.pdf', 'local');
        abort_if($storedPath === false, 500, 'Could not store the MOU document.');
        $agreementName = $agreementFile ? mb_substr($agreementFile->getClientOriginalName(), 0, 180) : null;

        try {
            $applicationId = DB::transaction(function () use ($hash, $data, $schoolName, $slug, $subdomain, $storedPath, $agreementName) {
                $invite = DB::table('school_invitations')
                    ->where('token_hash', $hash)
                    ->lockForUpdate()
                    ->first() ?? abort(404);

                abort_if($invite->revoked_at !== null, 410, 'This school onboarding invitation has been revoked.');
                abort_if($invite->accepted_at !== null, 409, 'This school onboarding invitation has already been accepted.');
                abort_if(now()->greaterThanOrEqualTo($invite->expires_at), 410, 'This school onboarding invitation has expired.');

                if (DB::table('institutions')->where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['school_name' => 'A school with this name is already registered.']);
                }

                if (DB::table('institutions')->where('iomad_subdomain', $subdomain)->exists()) {
                    throw ValidationException::withMessages(['preferred_subdomain' => "The subdomain '{$subdomain}' is already taken."]);
                }

                $appId = DB::table('institution_onboarding_applications')->insertGetId([
                    'institution_name' => $schoolName,
                    'kind' => $data['kind'],
                    'contact_name' => trim($data['contact_name']),
                    'contact_email' => Str::lower(trim($data['contact_email'])),
                    'contact_phone' => trim($data['contact_phone']),
                    'website' => isset($data['website']) && trim($data['website']) !== '' ? trim($data['website']) : null,
                    'allowed_domains' => null,
                    'preferred_subdomain' => $subdomain,
                    'school_invitation_id' => $invite->id,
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

                DB::table('school_invitations')->where('id', $invite->id)->update([
                    'accepted_at' => now(),
                    'application_id' => $appId,
                    'updated_at' => now(),
                ]);

                return $appId;
            }, 3);
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }

        $contactEmail = Str::lower(trim($data['contact_email']));
        $contactName = trim($data['contact_name']);

        WorkspaceNotifier::notifyAdmins(
            "Invited school {$schoolName} (".SchoolKind::label($data['kind']).') accepted its onboarding invitation.',
            '/dashboard/workspace?tab=approvals&view=institutions',
            "School invitation accepted: {$schoolName}",
            'Review & provision school',
        );

        WorkspaceNotifier::notifyExternalEmail(
            $contactEmail,
            $contactName,
            "School onboarding details received: {$schoolName}",
            "Thank you for accepting the YERH Schools onboarding invitation for {$schoolName}.\n\nOur administrators will finalize your MOU and provision your dedicated school portal. You will receive your Principal/Headteacher login details at {$contactEmail} as soon as provisioning is complete.",
            'Visit YERH',
            '/',
        );

        return response()->json(['data' => [
            'application_id' => $applicationId,
            'status' => 'pending',
            'preferred_subdomain' => $subdomain,
        ]], 201);
    }

    public function provisionIomad(Request $request, string $slug, IomadClient $iomad): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $school = DB::table('institutions')->where('slug', $slug)->first() ?? abort(404);
        abort_unless(SchoolKind::isSchool($school->kind), 422, 'IOMAD school provisioning applies only to primary and high schools.');

        $data = $request->validate([
            'principal_name' => ['required', 'string', 'min:2', 'max:120'],
            'principal_email' => ['required', 'email', 'max:254'],
            'principal_phone' => ['required', 'string', 'min:6', 'max:40'],
            'subdomain' => ['nullable', 'string', 'max:80'],
            'provision' => ['sometimes', 'boolean'],
            'send_welcome_email' => ['sometimes', 'boolean'],
            'reset_password' => ['sometimes', 'boolean'],
        ]);

        $shouldProvision = (bool) ($data['provision'] ?? true);
        $sendWelcomeEmail = (bool) ($data['send_welcome_email'] ?? true);
        $resetPassword = (bool) ($data['reset_password'] ?? false);

        $subdomainSource = isset($data['subdomain']) && trim((string) $data['subdomain']) !== ''
            ? (string) $data['subdomain']
            : ((string) ($school->iomad_subdomain ?? '') !== '' ? (string) $school->iomad_subdomain : $school->slug);

        $subdomain = SchoolKind::normalizeSubdomain($subdomainSource);
        if (! SchoolKind::isValidSubdomain($subdomain)) {
            throw ValidationException::withMessages([
                'subdomain' => 'Choose a valid subdomain (2–50 lowercase letters, numbers, or hyphens; reserved names are not allowed).',
            ]);
        }

        $subdomainTaken = DB::table('institutions')
            ->where('iomad_subdomain', $subdomain)
            ->where('id', '<>', $school->id)
            ->exists();
        if ($subdomainTaken) {
            throw ValidationException::withMessages([
                'subdomain' => "The subdomain '{$subdomain}' is already in use by another school.",
            ]);
        }

        $shortname = SchoolKind::shortnameFromSubdomain($subdomain);
        $shortnameTaken = DB::table('institutions')
            ->where('iomad_shortname', $shortname)
            ->where('id', '<>', $school->id)
            ->exists();
        if ($shortnameTaken) {
            $shortname = substr($shortname, 0, 18).'_'.$school->id;
        }

        $hostname = $iomad->hostnameFor($subdomain);
        $principalName = trim($data['principal_name']);
        $principalEmail = Str::lower(trim($data['principal_email']));
        $principalPhone = SchoolKind::normalizeKenyaPhone($data['principal_phone']);

        DB::table('institutions')->where('id', $school->id)->update([
            'principal_name' => $principalName,
            'principal_email' => $principalEmail,
            'principal_phone' => $principalPhone,
            'contact_email' => $school->contact_email ?: $principalEmail,
            'contact_phone' => $school->contact_phone ?: $principalPhone,
            'iomad_subdomain' => $subdomain,
            'iomad_shortname' => $shortname,
            'iomad_hostname' => $hostname,
            'iomad_status' => $school->iomad_company_id ? $school->iomad_status : 'not_provisioned',
            'updated_at' => now(),
        ]);

        if (! $shouldProvision) {
            return response()->json(['data' => [
                'provisioned' => (bool) $school->iomad_company_id,
                'iomad_status' => $school->iomad_company_id ? $school->iomad_status : 'not_provisioned',
                'iomad_subdomain' => $subdomain,
                'iomad_hostname' => $hostname,
                'portal_url' => $iomad->portalUrlFor($subdomain, $hostname),
                'principal_name' => $principalName,
                'principal_email' => $principalEmail,
                'principal_phone' => $principalPhone,
            ]]);
        }

        if (! $iomad->isConfigured()) {
            throw ValidationException::withMessages([
                'iomad' => 'IOMAD is not configured yet. Set IOMAD_URL and IOMAD_TOKEN in backend/.env (or start the local IOMAD sandbox) and try again. Principal details were saved.',
            ]);
        }

        $tempPassword = $resetPassword ? IomadClient::generateTemporaryPassword() : null;

        try {
            $result = $iomad->provisionSchool(
                schoolName: $school->name,
                subdomain: $subdomain,
                principalName: $principalName,
                principalEmail: $principalEmail,
                principalPhone: $principalPhone,
                existingCompanyId: $school->iomad_company_id ? (int) $school->iomad_company_id : null,
                suspended: $school->status === 'suspended',
                temporaryPassword: $tempPassword,
            );
        } catch (Throwable $exception) {
            DB::table('institutions')->where('id', $school->id)->update([
                'iomad_status' => 'error',
                'iomad_last_error' => Str::limit($exception->getMessage(), 1000),
                'updated_at' => now(),
            ]);

            return response()->json([
                'message' => 'Could not provision school on IOMAD: '.$exception->getMessage(),
            ], 502);
        }

        $nextStatus = $school->status === 'pending' ? 'active' : $school->status;
        $nextIomadStatus = $nextStatus === 'suspended' ? 'suspended' : 'provisioned';

        DB::table('institutions')->where('id', $school->id)->update([
            'status' => $nextStatus,
            'iomad_company_id' => $result['company_id'],
            'iomad_shortname' => $result['shortname'],
            'iomad_subdomain' => $result['subdomain'],
            'iomad_hostname' => $result['hostname'],
            'iomad_status' => $nextIomadStatus,
            'iomad_provisioned_at' => $school->iomad_provisioned_at ?: now(),
            'iomad_last_error' => null,
            'principal_iomad_user_id' => $result['principal_user_id'],
            'principal_iomad_username' => $result['principal_username'],
            'updated_at' => now(),
        ]);

        $welcomeSent = false;
        if ($sendWelcomeEmail) {
            Notification::route('mail', $principalEmail)->notify(
                new SchoolPrincipalWelcome(
                    schoolName: $school->name,
                    kind: $school->kind,
                    principalName: $principalName,
                    portalUrl: $result['portal_url'],
                    username: $result['principal_username'],
                    temporaryPassword: $result['temporary_password'],
                ),
            );
            $welcomeSent = true;
        }

        return response()->json(['data' => [
            'provisioned' => true,
            'status' => $nextStatus,
            'iomad_company_id' => $result['company_id'],
            'iomad_shortname' => $result['shortname'],
            'iomad_subdomain' => $result['subdomain'],
            'iomad_hostname' => $result['hostname'],
            'portal_url' => $result['portal_url'],
            'iomad_status' => $nextIomadStatus,
            'principal_name' => $principalName,
            'principal_email' => $principalEmail,
            'principal_phone' => $principalPhone,
            'principal_iomad_user_id' => $result['principal_user_id'],
            'principal_iomad_username' => $result['principal_username'],
            'temporary_password' => $result['temporary_password'],
            'principal_created' => $result['principal_created'],
            'welcome_email_sent' => $welcomeSent,
        ]]);
    }
}
