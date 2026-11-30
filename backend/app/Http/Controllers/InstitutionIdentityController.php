<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\InstitutionInvitationIssued;
use App\Notifications\WorkspaceAlert;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InstitutionIdentityController extends Controller
{
    public function access(Request $request, string $slug): JsonResponse
    {
        $institution = $this->institution($slug);
        $access = $this->staffAccess($request->user(), $institution->id);
        abort_unless(in_array($access, ['view', 'manage'], true), 403);

        return response()->json(['data' => [
            'institution' => $institution->slug,
            'access' => $access,
        ]])->header('Cache-Control', 'no-store');
    }

    public function preview(string $token): JsonResponse
    {
        $invite = DB::table('institution_invitations as invite')
            ->join('institutions as institution', 'institution.id', '=', 'invite.institution_id')
            ->where('invite.token_hash', hash('sha256', $token))
            ->first([
                'invite.name as invitee_name',
                'invite.expires_at',
                'invite.accepted_at',
                'invite.revoked_at',
                'institution.name as institution_name',
                'institution.slug as institution_slug',
                'institution.status as institution_status',
            ]);
        abort_unless($invite, 404);

        $expired = now()->greaterThanOrEqualTo($invite->expires_at);
        $valid = ! $expired
            && $invite->accepted_at === null
            && $invite->revoked_at === null
            && $invite->institution_status === 'active';

        return response()->json(['data' => [
            'invitee_name' => $invite->invitee_name,
            'institution_name' => $invite->institution_name,
            'institution_slug' => $invite->institution_slug,
            'valid' => $valid,
            'expired' => $expired,
            'accepted' => $invite->accepted_at !== null,
            'revoked' => $invite->revoked_at !== null,
        ]])->header('Cache-Control', 'no-store');
    }

    public function members(Request $request, string $slug): JsonResponse
    {
        $institution = $this->institution($slug);
        $access = $this->staffAccess($request->user(), $institution->id);
        abort_unless(in_array($access, ['view', 'manage'], true), 403);
        $members = DB::table('institution_memberships as membership')
            ->join('users', 'membership.user_id', '=', 'users.id')
            ->where('membership.institution_id', $institution->id)
            ->orderBy('users.name')->get(['users.id', 'users.name', 'membership.location', 'membership.created_at']);
        $ventures = DB::table('ventures')->where('institution_id', $institution->id)
            ->orderBy('name')->get(['id', 'owner_id', 'name', 'sector', 'status']);
        $invitations = $access === 'manage'
            ? DB::table('institution_invitations')->where('institution_id', $institution->id)->latest('id')
                ->get(['id', 'name', 'email', 'expires_at', 'accepted_at', 'revoked_at'])
            : [];
        $applications = in_array($institution->kind, ['university', 'hub'], true)
            ? DB::table('affiliation_applications as application')
                ->join('users as applicant', 'applicant.id', '=', 'application.user_id')
                ->where('application.institution_id', $institution->id)
                ->latest('application.id')
                ->get([
                    'application.id', 'application.status', 'application.location', 'application.details',
                    'application.document_path', 'application.document_name',
                    'application.decision_note', 'applicant.name as applicant', 'applicant.email as applicant_email',
                ])
                ->map(function ($row) {
                    $row->has_document = ! empty($row->document_path);
                    unset($row->document_path);

                    return $row;
                })
            : [];

        $paths = DB::table('incubation_paths as path')->join('ventures as venture', 'venture.id', '=', 'path.venture_id')
            ->where('venture.institution_id', $institution->id)->whereIn('venture.owner_id', $members->pluck('id'))
            ->get(['path.id', 'path.venture_id', 'path.graduated_at']);
        $stages = DB::table('incubation_stages')->whereIn('path_id', $paths->pluck('id'))
            ->get(['path_id', 'stage', 'score', 'passed', 'graded_at']);
        $payments = DB::table('programme_payments')->whereIn('path_id', $paths->pluck('id'))
            ->get(['path_id', 'purpose', 'status']);
        $credentials = DB::table('venture_credentials')->whereIn('path_id', $paths->pluck('id'))
            ->get(['path_id', 'kind', 'issued_at']);
        $agreement = $institution->agreement_reference;

        return response()->json(['data' => compact('access', 'members', 'ventures', 'invitations', 'applications', 'paths', 'stages', 'payments', 'credentials', 'agreement')])
            ->header('Cache-Control', 'no-store');
    }

    private function invitationScope(Request $request, string $slug, bool $lock = false): object
    {
        $institution = $this->institution($slug, $lock);
        abort_unless(in_array($institution->kind, ['university', 'hub'], true)
            && $this->staffAccess($request->user(), $institution->id) === 'manage', 403);

        return $institution;
    }

    private function eligibleInvitees()
    {
        return User::query()->where('role', 'guest')->whereNotNull('email_verified_at')->whereNull('suspended_at')
            ->whereNotExists(fn ($q) => $q->from('institution_access')->whereColumn('user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->from('institution_memberships')->whereColumn('user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->from('institution_invitations')->whereColumn('pending_email', 'users.email')->where('expires_at', '>', now()));
    }

    public function invitees(Request $request, string $slug): JsonResponse
    {
        $this->invitationScope($request, $slug);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        $like = '%'.addcslashes($search, '\\%_').'%';

        return response()->json(['data' => $this->eligibleInvitees()
            ->when($search !== '', fn ($builder) => $builder->where(
                fn ($nested) => $nested->whereLike('name', $like)->orWhereLike('email', $like)
            ))
            ->orderBy('name')->orderBy('id')->limit(50)->get(['id', 'name'])])->header('Cache-Control', 'no-store');
    }

    public function issue(Request $request, string $slug): JsonResponse
    {
        $this->invitationScope($request, $slug);
        $batch = $request->has('user_ids');
        $data = $request->validate($batch ? [
            'user_ids' => ['required', 'array', 'min:1', 'max:50'],
            'user_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ] : [
            'email' => ['required', 'email', 'max:254'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
        ]);
        try {
            $ids = DB::transaction(function () use ($slug, $request, $batch, $data) {
                $institution = $this->invitationScope($request, $slug, true);
                if ($batch) {
                    $recipients = $this->eligibleInvitees()->whereKey($data['user_ids'])->orderBy('id')->lockForUpdate()->get(['id', 'name', 'email']);
                    if ($recipients->count() !== count($data['user_ids'])) {
                        throw ValidationException::withMessages(['user_ids' => 'One or more accounts are no longer eligible. Refresh the list and try again.']);
                    }
                } else {
                    $email = Str::lower(trim($data['email']));
                    $existing = User::query()->where('email', $email)->lockForUpdate()->first();
                    if ($existing) {
                        if (! $existing->isActive()) {
                            throw ValidationException::withMessages(['email' => 'That account is suspended and cannot be invited.']);
                        }
                        if ($existing->role !== 'guest') {
                            throw ValidationException::withMessages(['email' => 'That email already belongs to a non-guest account and cannot be invited as a learner.']);
                        }
                        if (DB::table('institution_memberships')->where('user_id', $existing->id)->exists()
                            || DB::table('institution_access')->where('user_id', $existing->id)->exists()) {
                            throw ValidationException::withMessages(['email' => 'That account already belongs to an institution.']);
                        }
                    }
                    $recipients = [(object) [
                        'id' => $existing?->id,
                        'name' => $data['name'],
                        'email' => $email,
                        'verified' => (bool) $existing?->hasVerifiedEmail(),
                    ]];
                }
                $ids = [];
                foreach ($recipients as $recipient) {
                    $email = Str::lower(trim($recipient->email));
                    $token = bin2hex(random_bytes(32));
                    DB::table('institution_invitations')->where('pending_email', $email)
                        ->where('expires_at', '<=', now())->update(['pending_email' => null]);
                    $ids[] = DB::table('institution_invitations')->insertGetId([
                        'institution_id' => $institution->id, 'invited_by' => $request->user()->id,
                        'name' => $recipient->name, 'email' => $email, 'pending_email' => $email,
                        'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::afterCommit(function () use ($email, $institution, $token, $recipient, $batch): void {
                        Notification::route('mail', $email)
                            ->notify(new InstitutionInvitationIssued($institution->name, $token));
                        if ($batch || (! empty($recipient->id) && ! empty($recipient->verified))) {
                            $targetUser = User::query()->find($recipient->id);
                            $targetUser?->notify(new WorkspaceAlert(
                                "You were invited to join {$institution->name} on YERH. Open your account to accept.",
                                '/account#incubation',
                            ));
                        }
                    });
                }

                return $ids;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$batch ? 'user_ids' : 'email' => 'A recipient already has a pending invitation.']);
        }

        return response()->json(['data' => $batch ? ['ids' => $ids] : ['id' => $ids[0]]], 201)->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, string $slug, int $id): Response
    {
        $institution = $this->institution($slug);
        abort_unless($this->staffAccess($request->user(), $institution->id) === 'manage', 403);
        $changed = DB::table('institution_invitations')->where('id', $id)
            ->where('institution_id', $institution->id)->whereNotNull('pending_email')
            ->where('expires_at', '>', now())
            ->update(['pending_email' => null, 'revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($changed === 1, 404);

        return response()->noContent();
    }

    public function mine(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $actor->isActive() || ! $actor->hasVerifiedEmail() || $actor->role !== 'guest') {
            return response()->json(['data' => []])->header('Cache-Control', 'no-store');
        }

        if (DB::table('institution_memberships')->where('user_id', $actor->id)->exists()
            || DB::table('institution_access')->where('user_id', $actor->id)->exists()) {
            return response()->json(['data' => []])->header('Cache-Control', 'no-store');
        }

        $rows = DB::table('institution_invitations as invite')
            ->join('institutions as institution', 'institution.id', '=', 'invite.institution_id')
            ->where('invite.pending_email', Str::lower($actor->email))
            ->whereNull('invite.accepted_at')
            ->whereNull('invite.revoked_at')
            ->where('invite.expires_at', '>', now())
            ->where('institution.status', 'active')
            ->whereIn('institution.kind', ['university', 'hub'])
            ->orderByDesc('invite.id')
            ->get([
                'invite.id',
                'institution.name as institution_name',
                'institution.slug as institution_slug',
                'invite.expires_at',
                'invite.created_at',
            ]);

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store');
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/D'],
            'location' => ['required', 'string', 'max:120'],
            'consent' => ['accepted'],
        ]);

        $institution = $this->redeemInvitation($request, ['token_hash' => hash('sha256', $data['token'])], $data['location'], 'token');

        return response()->json(['data' => ['institution' => $institution, 'role' => 'entrepreneur']])
            ->header('Cache-Control', 'no-store');
    }

    public function acceptById(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'location' => ['required', 'string', 'max:120'],
            'consent' => ['accepted'],
        ]);

        $institution = $this->redeemInvitation($request, ['id' => $id], $data['location'], 'id');

        return response()->json(['data' => ['institution' => $institution, 'role' => 'entrepreneur']])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array<string, mixed>  $lookup
     */
    private function redeemInvitation(Request $request, array $lookup, string $location, string $errorField): string
    {
        return DB::transaction(function () use ($request, $lookup, $location, $errorField) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->hasVerifiedEmail() && $actor->isActive(), 403);

            $invite = DB::table('institution_invitations')->where($lookup)->lockForUpdate()->first();
            if (! $invite) {
                throw ValidationException::withMessages([$errorField => 'This invitation is invalid or no longer available.']);
            }
            if ($invite->accepted_at !== null) {
                throw ValidationException::withMessages([$errorField => 'This invitation has already been accepted.']);
            }
            if ($invite->revoked_at !== null) {
                throw ValidationException::withMessages([$errorField => 'This invitation has been revoked by the institution.']);
            }
            if (now()->greaterThanOrEqualTo($invite->expires_at)) {
                throw ValidationException::withMessages([$errorField => 'This invitation has expired. Ask your institution coordinator for a new one.']);
            }
            if ($invite->pending_email === null || Str::lower((string) $invite->pending_email) !== Str::lower($actor->email)) {
                throw ValidationException::withMessages([$errorField => 'This invitation was sent to a different email address. Sign in with the invited email address to accept it.']);
            }
            abort_unless($actor->role === 'guest', 403);

            $institution = DB::table('institutions')->where('id', $invite->institution_id)
                ->where('status', 'active')->whereIn('kind', ['university', 'hub'])->first();
            abort_unless($institution, 403);
            abort_if(DB::table('institution_access')->where('user_id', $actor->id)->exists(), 403);
            if (DB::table('institution_memberships')->where('user_id', $actor->id)->exists()) {
                throw ValidationException::withMessages([$errorField => 'This account already has an institution affiliation.']);
            }

            DB::table('institution_memberships')->insert([
                'institution_id' => $institution->id,
                'user_id' => $actor->id,
                'location' => $location,
                'consented_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $actor->forceFill([
                'role' => 'entrepreneur',
                'requested_institution_id' => null,
                'location' => $actor->location ?: $location,
            ])->save();
            DB::table('affiliation_applications')->where('pending_user_id', $actor->id)->update([
                'status' => 'withdrawn', 'pending_user_id' => null,
                'decision_note' => 'The learner joined an institution by invitation.', 'updated_at' => now(),
            ]);
            DB::table('institution_invitations')->where('id', $invite->id)->update([
                'pending_email' => null,
                'accepted_by' => $actor->id,
                'accepted_at' => now(),
                'updated_at' => now(),
            ]);

            return $institution->slug;
        }, 3);
    }

    private function institution(string $slug, bool $lock = false): object
    {
        $query = DB::table('institutions')->where('slug', $slug)->where('status', 'active');
        $institution = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($institution, 404);

        return $institution;
    }

    private function staffAccess(User $actor, int $institution): ?string
    {
        if (! $actor->isActive() || ! $actor->hasVerifiedEmail()) {
            return null;
        }

        return $actor->role === 'admin' ? 'manage' : DB::table('institution_access')
            ->where('institution_id', $institution)->where('user_id', $actor->id)->value('access');
    }
}
