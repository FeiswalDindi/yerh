<?php

namespace App\Http\Controllers;

use App\Domain\Incubation\InstitutionReview;
use App\Jobs\DeliverInstitutionEmail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InstitutionCommunicationsController extends Controller
{
    public function index(Request $request, string $slug): JsonResponse
    {
        $institution = InstitutionReview::scope($request->user(), $slug);
        abort_unless($institution->access === 'manage', 403);

        return response()->json(['data' => [
            'members' => $this->members($institution->id)->orderBy('name')->get(['id', 'name', 'email']),
            'history' => DB::table('communication_dispatches')->where('institution_id', $institution->id)
                ->latest('id')->limit(50)->get(['id', 'subject', 'recipient_count', 'sent_count', 'failed_count', 'created_at']),
            'test_delivery' => in_array(config('mail.default'), ['log', 'array'], true),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $actor = $request->user();
        $institution = InstitutionReview::scope($actor, $slug, write: true);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:8000'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $recipients = $this->members($institution->id)->whereIntegerInRaw('id', $data['user_ids'])->get(['id', 'name', 'email']);
        if ($recipients->count() !== count($data['user_ids'])) {
            throw ValidationException::withMessages(['user_ids' => 'The audience has changed. Refresh the member list and try again.']);
        }

        $dispatchId = DB::table('communication_dispatches')->insertGetId([
            'institution_id' => $institution->id, 'kind' => 'broadcast', 'channel' => 'email',
            'subject' => $data['subject'], 'body' => $data['body'], 'recipient_count' => $recipients->count(),
            'sent_count' => 0, 'failed_count' => 0, 'sent_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($recipients as $recipient) {
            $recipientId = DB::table('communication_recipients')->insertGetId([
                'dispatch_id' => $dispatchId, 'user_id' => $recipient->id, 'email' => $recipient->email,
                'name' => $recipient->name, 'status' => 'queued', 'created_at' => now(),
            ]);
            DeliverInstitutionEmail::dispatch($recipientId)->afterCommit();
        }

        return response()->json(['data' => ['id' => $dispatchId, 'recipient_count' => $recipients->count()]], 202);
    }

    private function members(int $institutionId): Builder
    {
        return User::query()->whereIn('role', ['guest', 'entrepreneur'])->whereNotNull('email_verified_at')
            ->whereNull('suspended_at')->whereIn('id', DB::table('institution_memberships')
                ->where('institution_id', $institutionId)->select('user_id'));
    }
}
