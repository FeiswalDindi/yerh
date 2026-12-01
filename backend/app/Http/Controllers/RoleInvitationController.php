<?php

namespace App\Http\Controllers;

use App\Integrations\Moodle\MoodleClient;
use App\Models\User;
use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RoleInvitationController extends Controller
{
    public function preview(string $token): JsonResponse
    {
        $invite = DB::table('role_invitations')
            ->where('token_hash', hash('sha256', trim($token)))
            ->first(['id', 'role', 'name', 'expires_at', 'accepted_at', 'revoked_at']);
        abort_unless($invite, 404);

        $expired = now()->greaterThanOrEqualTo($invite->expires_at);
        $valid = ! $expired && $invite->accepted_at === null && $invite->revoked_at === null;

        return response()->json(['data' => [
            'role' => $invite->role,
            'invitee_name' => $invite->name,
            'valid' => $valid,
            'expired' => $expired,
            'accepted' => $invite->accepted_at !== null,
            'revoked' => $invite->revoked_at !== null,
        ]])->header('Cache-Control', 'no-store');
    }

    public function accept(Request $request, string $token, MoodleClient $moodle): JsonResponse
    {
        $hash = hash('sha256', trim($token));
        $actor = $request->user();
        $plainPassword = null;

        if (! $actor) {
            $data = $request->validate([
                'first_name' => ['sometimes', 'string', 'min:1', 'max:60'],
                'last_name' => ['sometimes', 'string', 'min:1', 'max:60'],
                'name' => ['sometimes', 'string', 'min:2', 'max:120'],
                'password' => ['required', 'string', 'min:8', 'max:128'],
            ]);
            $plainPassword = $data['password'];
        } else {
            $data = [];
        }

        $user = DB::transaction(function () use ($hash, $actor, $data) {
            $invite = DB::table('role_invitations')
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first() ?? abort(404);

            abort_if($invite->revoked_at !== null, 410, 'This role invitation has been revoked.');
            abort_if($invite->accepted_at !== null, 409, 'This role invitation has already been accepted.');
            abort_if(now()->greaterThanOrEqualTo($invite->expires_at), 410, 'This role invitation has expired.');

            $inviteEmail = Str::lower(trim((string) $invite->email));

            if ($actor) {
                $lockedActor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $lockedActor->isActive() && $lockedActor->hasVerifiedEmail(),
                    403,
                    'Verify your email address before accepting this invitation.',
                );
                abort_unless(
                    Str::lower($lockedActor->email) === $inviteEmail,
                    403,
                    'This invitation belongs to a different email address. Sign in with the invited email to continue.',
                );
                abort_unless(
                    $lockedActor->role === 'guest'
                    && ! DB::table('institution_memberships')->where('user_id', $lockedActor->id)->exists()
                    && ! DB::table('institution_access')->where('user_id', $lockedActor->id)->exists()
                    && ! DB::table('affiliation_applications')->where('user_id', $lockedActor->id)->where('status', 'pending')->exists(),
                    422,
                    'This account already has an active role or pending institution affiliation.',
                );

                $lockedActor->forceFill([
                    'role' => $invite->role,
                    'requested_institution_id' => null,
                ])->save();

                $targetUser = $lockedActor;
            } else {
                $existing = User::query()->whereRaw('LOWER(email) = ?', [$inviteEmail])->lockForUpdate()->first();
                if ($existing) {
                    throw ValidationException::withMessages([
                        'email' => 'An account with this email already exists. Please sign in first, then open this invitation link to accept.',
                    ]);
                }

                $firstName = trim((string) ($data['first_name'] ?? ''));
                $lastName = trim((string) ($data['last_name'] ?? ''));
                $fullName = trim((string) ($data['name'] ?? ''));
                if ($fullName === '') {
                    $fullName = trim($firstName.' '.$lastName) ?: (string) $invite->name;
                }
                if ($firstName === '' && $fullName !== '') {
                    $parts = preg_split('/\s+/', $fullName, 2);
                    $firstName = $parts[0] ?? $fullName;
                    $lastName = $parts[1] ?? '';
                }

                $targetUser = new User();
                $targetUser->forceFill([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'name' => $fullName,
                    'email' => $inviteEmail,
                    'password' => Hash::make($data['password']),
                    'role' => $invite->role,
                    'email_verified_at' => now(),
                ])->save();
            }

            DB::table('role_invitations')->where('id', $invite->id)->update([
                'accepted_at' => now(),
                'accepted_by' => $targetUser->id,
                'updated_at' => now(),
            ]);

            return $targetUser;
        }, 3);

        if (! $actor) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        if ($plainPassword !== null && $moodle->isConfigured()) {
            try {
                $moodle->ensureUser($user, $plainPassword);
            } catch (\Throwable) {
                // Non-blocking Moodle sync.
            }
        } else {
            $moodle->syncUserProfile($user);
        }

        $roleLabel = ucfirst((string) $user->role);
        WorkspaceNotifier::notifyUser(
            $user->id,
            "Welcome aboard! Your YERH {$roleLabel} workspace is now active.",
            '/dashboard',
        );

        return response()->json(['data' => [
            'role' => $user->role,
            'accepted' => true,
        ]]);
    }
}
