<?php

namespace App\Http\Controllers;

use App\Services\DocumentPreviewService;
use App\Services\ImageOptimizer;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

final class CmsMediaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->requireEditor($request);

        $rows = DB::table('cms_media as media')
            ->leftJoin('users as uploader', 'uploader.id', '=', 'media.uploaded_by')
            ->latest('media.id')
            ->limit(200)
            ->get([
                'media.id',
                'media.uuid',
                'media.original_name',
                'media.mime_type',
                'media.size_bytes',
                'media.width',
                'media.height',
                'media.alt_text',
                'media.folder',
                'media.in_site_library',
                'media.created_at',
                'uploader.name as uploaded_by',
            ])
            ->map(fn ($row) => [
                'id' => $row->id,
                'uuid' => $row->uuid,
                'url' => '/api/v1/cms/media/'.$row->uuid,
                'original_name' => $row->original_name,
                'mime_type' => $row->mime_type,
                'size_bytes' => (int) $row->size_bytes,
                'width' => $row->width !== null ? (int) $row->width : null,
                'height' => $row->height !== null ? (int) $row->height : null,
                'alt_text' => $row->alt_text ?? '',
                'folder' => $row->folder,
                'in_site_library' => (bool) $row->in_site_library,
                'uploaded_by' => $row->uploaded_by,
                'created_at' => $row->created_at,
            ]);

        return response()->json(['data' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ImageOptimizer $optimizer): JsonResponse
    {
        $user = $request->user();
        $isPartner = $user->role === 'partner';
        abort_unless($isPartner || in_array($user->role, ['admin', 'content_manager'], true), 403);

        $requestedFolder = Str::lower(trim((string) $request->input('folder', '')));
        $partnerOpportunityUpload = $isPartner && $requestedFolder === 'opportunities';

        $data = $request->validate([
            'file' => $isPartner
                ? ($partnerOpportunityUpload
                    ? ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif,pdf,doc,docx,ppt,pptx,xls,xlsx', 'max:10240']
                    : ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'])
                : [
                    'required',
                    'file',
                    'mimes:jpeg,jpg,png,webp,gif,pdf,doc,docx,ppt,pptx,xls,xlsx,odt,ods,odp,csv,txt,md',
                    'max:25600',
                ],
            'alt_text' => ['nullable', 'string', 'max:240'],
            'folder' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/i'],
            'in_site_library' => ['nullable', 'boolean'],
        ]);

        if ($isPartner) {
            $partnerStats = DB::table('cms_media')
                ->where('uploaded_by', $user->id)
                ->selectRaw('count(*) as total_files, coalesce(sum(size_bytes), 0) as total_bytes')
                ->first();
            $totalFiles = (int) ($partnerStats->total_files ?? 0);
            $totalBytes = (int) ($partnerStats->total_bytes ?? 0);
            $incomingSize = (int) ($request->file('file')?->getSize() ?? 0);
            abort_if($totalFiles >= 30, 422, 'Partner media upload limit (30 images) reached. Contact YERH staff to clean up unused files.');
            abort_if($totalBytes + $incomingSize > 50 * 1024 * 1024, 422, 'Partner storage quota (50 MB) exceeded.');
        }

        $file = $request->file('file');
        $disk = 'local';
        $path = $file->store('cms-media', $disk);
        abort_if($path === false, 500, 'Could not store the media file.');

        $uuid = (string) Str::uuid();
        $originalName = mb_substr($file->getClientOriginalName(), 0, 180);
        $mimeType = $this->resolveSafeMimeType($originalName, (string) ($file->getMimeType() ?: 'application/octet-stream'));
        $sizeBytes = (int) $file->getSize();
        $isImage = str_starts_with($mimeType, 'image/');
        $dimensions = $isImage ? $optimizer->inspectDimensions(Storage::disk($disk)->path($path)) : null;
        $width = $dimensions['width'] ?? null;
        $height = $dimensions['height'] ?? null;
        $folder = $isPartner
            ? ($partnerOpportunityUpload ? 'opportunities' : 'events')
            : (Str::lower(trim((string) ($data['folder'] ?? 'general'))) ?: 'general');
        $altText = isset($data['alt_text']) ? trim($data['alt_text']) : '';
        $inSiteLibrary = $isPartner ? false : $request->boolean('in_site_library', false);

        try {
            $id = DB::table('cms_media')->insertGetId([
                'uuid' => $uuid,
                'disk' => $disk,
                'path' => $path,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
                'alt_text' => $altText !== '' ? $altText : null,
                'folder' => $folder,
                'in_site_library' => $inSiteLibrary,
                'uploaded_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }

        if ($isImage) {
            foreach ([1200, 800, 480] as $targetWidth) {
                try {
                    $optimizer->prepareVariant($disk, $path, 'cms-'.$uuid, $targetWidth, true);
                } catch (Throwable) {
                    // Defer WebP conversion to request time if eager pre-warming fails.
                }
            }
        }

        return response()->json([
            'data' => [
                'id' => $id,
                'uuid' => $uuid,
                'url' => '/api/v1/cms/media/'.$uuid,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
                'alt_text' => $altText,
                'folder' => $folder,
                'in_site_library' => $inSiteLibrary,
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->requireEditor($request);
        $data = $request->validate([
            'alt_text' => ['nullable', 'string', 'max:240'],
            'folder' => ['sometimes', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/i'],
            'in_site_library' => ['sometimes', 'boolean'],
        ]);

        $record = DB::table('cms_media')->where('id', $id)->first() ?? abort(404);
        $updates = ['updated_at' => now()];
        if (array_key_exists('alt_text', $data)) {
            $updates['alt_text'] = $data['alt_text'] !== null && trim($data['alt_text']) !== ''
                ? trim($data['alt_text'])
                : null;
        }
        if (array_key_exists('folder', $data)) {
            $updates['folder'] = Str::lower(trim($data['folder'])) ?: 'general';
        }
        if (array_key_exists('in_site_library', $data)) {
            $updates['in_site_library'] = (bool) $data['in_site_library'];
        }
        DB::table('cms_media')->where('id', $record->id)->update($updates);

        return response()->json([
            'data' => [
                'id' => $record->id,
                'in_site_library' => array_key_exists('in_site_library', $updates)
                    ? (bool) $updates['in_site_library']
                    : (bool) $record->in_site_library,
            ],
        ]);
    }

    public function destroy(Request $request, int $id, ImageOptimizer $optimizer): Response
    {
        $this->requireEditor($request);
        $record = DB::table('cms_media')->where('id', $id)->first() ?? abort(404);
        DB::table('cms_media')->where('id', $record->id)->delete();
        Storage::disk($record->disk)->delete($record->path);
        $optimizer->purgeCache($record->disk, 'cms-'.$record->uuid);

        return response()->noContent();
    }

    public function show(Request $request, string $uuid, ImageOptimizer $optimizer): SymfonyResponse
    {
        $record = DB::table('cms_media')->where('uuid', $uuid)->first(['disk', 'path', 'original_name', 'mime_type']) ?? abort(404);
        abort_unless(Storage::disk($record->disk)->exists($record->path), 404);

        if ($request->boolean('download')) {
            return Storage::disk($record->disk)->download($record->path, $record->original_name, [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        }

        $safeMime = $this->resolveSafeMimeType((string) $record->original_name, (string) ($record->mime_type ?: 'application/octet-stream'));
        if (! str_starts_with($safeMime, 'image/')) {
            $absolutePath = Storage::disk($record->disk)->path($record->path);
            clearstatcache(true, $absolutePath);
            $mtime = @filemtime($absolutePath) ?: time();
            $size = @filesize($absolutePath) ?: 0;
            $safeFilename = preg_replace('/["\\\\\r\n]+/', '', basename((string) $record->original_name)) ?: 'document';

            $response = response()->file($absolutePath, [
                'Content-Type' => $safeMime === 'text/plain' ? 'text/plain; charset=UTF-8' : $safeMime,
                'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
            $response->setEtag(sha1($absolutePath.'|'.$mtime.'|'.$size));
            $response->setLastModified((new DateTimeImmutable)->setTimestamp($mtime));
            $response->isNotModified($request);

            return $response;
        }

        $preferWebp = str_contains(strtolower((string) $request->header('Accept', '')), 'image/webp');
        $requestedWidth = $request->integer('w') ?: null;
        $variant = $optimizer->prepareVariant($record->disk, $record->path, 'cms-'.$uuid, $requestedWidth, $preferWebp);

        return $optimizer->serveFile(
            $request,
            Storage::disk($record->disk)->path($variant['path']),
            $variant['mime'],
            true,
        );
    }

    public function preview(string $uuid, DocumentPreviewService $previewService): JsonResponse
    {
        $record = DB::table('cms_media')
            ->where('uuid', $uuid)
            ->first(['disk', 'path', 'original_name', 'mime_type', 'size_bytes']) ?? abort(404);
        abort_unless(Storage::disk($record->disk)->exists($record->path), 404);

        $safeMime = $this->resolveSafeMimeType((string) $record->original_name, (string) ($record->mime_type ?: 'application/octet-stream'));
        $payload = $previewService->extract(
            Storage::disk($record->disk)->path($record->path),
            $uuid,
            (string) $record->original_name,
            $safeMime,
            (int) $record->size_bytes,
        );

        return response()
            ->json(['data' => $payload])
            ->header('Cache-Control', 'public, max-age=300');
    }

    private function resolveSafeMimeType(string $originalName, string $detected): string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $byExtension = match ($ext) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'ppt' => 'application/vnd.ms-powerpoint',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'odt' => 'application/vnd.oasis.opendocument.text',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
            'odp' => 'application/vnd.oasis.opendocument.presentation',
            'csv' => 'text/csv',
            'txt', 'md', 'markdown' => 'text/plain',
            default => null,
        };

        if ($byExtension !== null) {
            return $byExtension;
        }

        $lower = strtolower($detected);
        if (str_contains($lower, 'html') || str_contains($lower, 'javascript') || str_contains($lower, 'svg')) {
            return 'application/octet-stream';
        }

        return $detected !== '' ? $detected : 'application/octet-stream';
    }

    private function requireEditor(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['admin', 'content_manager'], true), 403);
    }
}
