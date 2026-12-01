<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\CommunicationEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeliverInstitutionEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $recipientId) {}

    public function handle(): void
    {
        $recipient = DB::table('communication_recipients')->where('id', $this->recipientId);
        if ((clone $recipient)->where('status', 'queued')->update(['status' => 'sending']) !== 1) {
            return;
        }
        $row = $recipient->first();
        $dispatch = DB::table('communication_dispatches')->where('id', $row->dispatch_id)->first();
        $institution = DB::table('institutions')->where('id', $dispatch->institution_id)
            ->where('status', 'active')->whereIn('kind', ['university', 'hub'])->first();
        $sender = User::find($dispatch->sent_by);
        $member = User::find($row->user_id);
        $canSend = $institution && $sender?->isActive() && $sender->hasVerifiedEmail()
            && ($sender->role === 'admin' || DB::table('institution_access')->where('institution_id', $institution->id)
                ->where('user_id', $sender->id)->where('access', 'manage')->exists());
        $canReceive = $institution && $member?->isActive() && $member->hasVerifiedEmail()
            && in_array($member->role, ['guest', 'entrepreneur'], true) && $member->email === $row->email
            && DB::table('institution_memberships')->where('user_id', $member->id)
                ->where('institution_id', $institution->id)->exists();
        if (! $canSend || ! $canReceive) {
            $this->finish('failed', 'The sender or recipient is no longer eligible.');

            return;
        }

        $member->notify(new CommunicationEmail($dispatch->subject, $dispatch->body, 'email'));
        $this->finish('sent');
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed', 'The mail worker could not complete delivery.');
    }

    private function finish(string $status, ?string $error = null): void
    {
        DB::transaction(function () use ($status, $error): void {
            $query = DB::table('communication_recipients')->where('id', $this->recipientId);
            $row = (clone $query)->whereIn('status', ['queued', 'sending'])->lockForUpdate()->first();
            if ($row) {
                $query->update(['status' => $status, 'error_message' => $error]);
                DB::table('communication_dispatches')->where('id', $row->dispatch_id)
                    ->increment($status === 'sent' ? 'sent_count' : 'failed_count', 1, ['updated_at' => now()]);
            }
        });
    }
}
