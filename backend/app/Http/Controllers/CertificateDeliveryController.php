<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\CertificateDeliveryUpdated;
use App\Support\WorkspaceNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CertificateDeliveryController extends Controller
{
    private const STATUSES = ['requested', 'printing', 'dispatched', 'delivered'];

    public function storeForCourse(Request $request, string $slug): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isActive() && $actor->hasVerifiedEmail(), 403);

        $course = DB::table('learning_courses')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first(['id', 'slug', 'title']) ?? abort(404);

        $enrolment = DB::table('learning_enrolments')
            ->where('course_id', $course->id)
            ->where('learner_id', $actor->id)
            ->first();
        abort_unless($enrolment && $enrolment->payment_status === 'confirmed', 403, 'Confirm your course enrolment before requesting physical certificate delivery.');

        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:40'],
            'county' => ['required', 'string', 'min:2', 'max:80'],
            'town_city' => ['required', 'string', 'min:2', 'max:100'],
            'delivery_address' => ['required', 'string', 'min:4', 'max:300'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'delivery_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $record = DB::transaction(function () use ($enrolment, $actor, $data) {
            $existing = DB::table('certificate_delivery_requests')
                ->where('enrolment_id', $enrolment->id)
                ->lockForUpdate()
                ->first();

            if ($existing && in_array($existing->status, ['dispatched', 'delivered'], true)) {
                abort(409, 'This physical certificate has already been dispatched and its address can no longer be edited.');
            }

            $payload = [
                'recipient_name' => trim($data['recipient_name']),
                'phone' => trim($data['phone']),
                'county' => trim($data['county']),
                'town_city' => trim($data['town_city']),
                'delivery_address' => trim($data['delivery_address']),
                'postal_code' => isset($data['postal_code']) && trim($data['postal_code']) !== '' ? trim($data['postal_code']) : null,
                'delivery_notes' => isset($data['delivery_notes']) && trim($data['delivery_notes']) !== '' ? trim($data['delivery_notes']) : null,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('certificate_delivery_requests')
                    ->where('id', $existing->id)
                    ->update($payload);
                $id = (int) $existing->id;
            } else {
                $id = DB::table('certificate_delivery_requests')->insertGetId($payload + [
                    'certificate_type' => 'course',
                    'enrolment_id' => $enrolment->id,
                    'user_id' => $actor->id,
                    'status' => 'requested',
                    'created_at' => now(),
                ]);
            }

            return DB::table('certificate_delivery_requests')->where('id', $id)->first();
        });

        $destination = "{$record->town_city}, {$record->county} ({$record->delivery_address})";
        $actor->notify(new CertificateDeliveryUpdated(
            $course->title,
            $record->status,
            $destination,
            $record->courier_name,
            $record->tracking_number,
            '/learn/'.$course->slug,
        ));

        WorkspaceNotifier::notifyAdmins(
            "{$actor->name} submitted a physical certificate delivery location for {$course->title} ({$record->town_city}, {$record->county}).",
            '/dashboard/certificates?view=deliveries',
        );

        return response()->json(['data' => $record], 201)->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $rows = DB::table('certificate_delivery_requests as req')
            ->join('users as learner', 'learner.id', '=', 'req.user_id')
            ->leftJoin('learning_enrolments as enrolment', 'enrolment.id', '=', 'req.enrolment_id')
            ->leftJoin('learning_courses as course', 'course.id', '=', 'enrolment.course_id')
            ->orderByRaw("CASE req.status WHEN 'requested' THEN 0 WHEN 'printing' THEN 1 WHEN 'dispatched' THEN 2 ELSE 3 END")
            ->orderByDesc('req.updated_at')
            ->get([
                'req.*',
                'learner.name as learner_name',
                'learner.email as learner_email',
                'course.title as course_title',
                'course.slug as course_slug',
                'enrolment.completed_at',
                'enrolment.certificate_id',
                'enrolment.issued_at',
            ]);

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'courier_name' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'admin_notes' => ['nullable', 'string', 'max:400'],
        ]);

        $updated = DB::transaction(function () use ($request, $id, $data) {
            $row = DB::table('certificate_delivery_requests')
                ->where('id', $id)
                ->lockForUpdate()
                ->first() ?? abort(404);

            $now = now();
            $changes = [
                'status' => $data['status'],
                'courier_name' => isset($data['courier_name']) && trim($data['courier_name']) !== '' ? trim($data['courier_name']) : $row->courier_name,
                'tracking_number' => isset($data['tracking_number']) && trim($data['tracking_number']) !== '' ? trim($data['tracking_number']) : $row->tracking_number,
                'admin_notes' => array_key_exists('admin_notes', $data) ? (trim((string) $data['admin_notes']) ?: null) : $row->admin_notes,
                'handled_by' => $request->user()->id,
                'updated_at' => $now,
            ];

            if ($data['status'] === 'printing' && ! $row->printed_at) {
                $changes['printed_at'] = $now;
            } elseif ($data['status'] === 'dispatched') {
                $changes['printed_at'] = $row->printed_at ?? $now;
                $changes['dispatched_at'] = $row->dispatched_at ?? $now;
            } elseif ($data['status'] === 'delivered') {
                $changes['printed_at'] = $row->printed_at ?? $now;
                $changes['dispatched_at'] = $row->dispatched_at ?? $now;
                $changes['delivered_at'] = $row->delivered_at ?? $now;
            }

            DB::table('certificate_delivery_requests')->where('id', $id)->update($changes);

            return DB::table('certificate_delivery_requests as req')
                ->leftJoin('learning_enrolments as enrolment', 'enrolment.id', '=', 'req.enrolment_id')
                ->leftJoin('learning_courses as course', 'course.id', '=', 'enrolment.course_id')
                ->where('req.id', $id)
                ->first([
                    'req.*',
                    'course.title as course_title',
                    'course.slug as course_slug',
                ]);
        });

        $learner = User::query()->find($updated->user_id);
        if ($learner) {
            $destination = "{$updated->town_city}, {$updated->county} ({$updated->delivery_address})";
            $learner->notify(new CertificateDeliveryUpdated(
                $updated->course_title ?: 'YERH Course',
                $updated->status,
                $destination,
                $updated->courier_name,
                $updated->tracking_number,
                $updated->course_slug ? '/learn/'.$updated->course_slug : '/learn',
            ));
        }

        return response()->json(['data' => $updated])->header('Cache-Control', 'no-store');
    }

    public function printSheet(Request $request, int $id): Response
    {
        abort_unless($request->user()->role === 'admin', 403);

        $record = DB::table('certificate_delivery_requests as req')
            ->join('users as learner', 'learner.id', '=', 'req.user_id')
            ->leftJoin('learning_enrolments as enrolment', 'enrolment.id', '=', 'req.enrolment_id')
            ->leftJoin('learning_courses as course', 'course.id', '=', 'enrolment.course_id')
            ->where('req.id', $id)
            ->first([
                'req.*',
                'learner.name as learner_name',
                'learner.email as learner_email',
                'course.title as course_title',
                'enrolment.completed_at',
                'enrolment.certificate_id',
                'enrolment.issued_at',
            ]) ?? abort(404);

        return response()
            ->view('certificate-print-sheet', ['record' => $record])
            ->header('Cache-Control', 'private, no-store');
    }
}
