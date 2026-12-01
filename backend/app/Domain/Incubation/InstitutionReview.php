<?php

namespace App\Domain\Incubation;

use App\Models\User;
use App\Support\WorkspaceNotifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class InstitutionReview
{
    public static function scope(User $actor, string $slug, bool $write = false): object
    {
        $query = DB::table('institutions')->where('slug', $slug)->where('status', 'active')
            ->whereIn('kind', ['university', 'hub']);
        $institution = ($write ? $query->lockForUpdate() : $query)->first() ?? abort(404);
        $institution->access = 'manage';
        if ($actor->role !== 'admin') {
            $access = DB::table('institution_access')->where('institution_id', $institution->id)
                ->where('user_id', $actor->id);
            $grant = ($write ? $access->lockForUpdate() : $access)->first();
            $institution->access = $grant?->access;
        }
        abort_unless(in_array($institution->access, $write ? ['manage'] : ['view', 'manage'], true), 403);

        return $institution;
    }

    public static function reviewers(string $institutionColumn): Builder
    {
        return DB::table('institution_access as grant')
            ->join('users as reviewer', 'reviewer.id', '=', 'grant.user_id')
            ->whereColumn('grant.institution_id', $institutionColumn)
            ->where('grant.access', 'manage')->whereNull('reviewer.suspended_at')
            ->whereNotNull('reviewer.email_verified_at');
    }

    public static function notify(int $institutionId, string $message, string $view): void
    {
        $institution = DB::table('institutions')->where('id', $institutionId)->first(['slug', 'status']);
        if (! $institution || $institution->status !== 'active') {
            return;
        }
        $ids = DB::table('institution_access as grant')->join('users as reviewer', 'reviewer.id', '=', 'grant.user_id')
            ->where('grant.institution_id', $institutionId)->where('grant.access', 'manage')
            ->whereNull('reviewer.suspended_at')->whereNotNull('reviewer.email_verified_at')->pluck('reviewer.id');
        if ($ids->isEmpty()) {
            WorkspaceNotifier::notifyAdmins($message, '/dashboard/workspace?tab=approvals&view='.$view);
        }
        foreach ($ids as $id) {
            WorkspaceNotifier::notifyUser((int) $id, $message,
                '/dashboard/workspace?tab=school&institution='.rawurlencode($institution->slug).'&view=reviews&review='.$view);
        }
    }
}
