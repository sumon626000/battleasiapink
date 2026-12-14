<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * File uploads + static serving (parity with Node `api/src/routes/v1/files.ts`
 * and the `/uploads` + `/api/uploads` express.static mounts).
 */
class FileController extends Controller
{
    /** POST /api/v1/files/upload/{folder}  (multipart field: "file") */
    public function upload(Request $request, string $folder = 'support'): JsonResponse
    {
        $folder = UploadStorage::sanitizeFolder($folder);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return $this->fail('No file uploaded');
        }

        $result = $this->store($file, $folder, $request);
        if (is_string($result)) {
            return $this->fail($result, $this->lastStatus);
        }

        return response()->json(['status' => true, 'data' => $result], 201);
    }

    /** POST /api/v1/files/upload/{folder}/multi  (multipart field: "files[]", max 10) */
    public function uploadMulti(Request $request, string $folder = 'support'): JsonResponse
    {
        $folder = UploadStorage::sanitizeFolder($folder);
        $files = $request->file('files') ?? $request->file('files[]') ?? [];
        $files = array_values(array_filter(is_array($files) ? $files : [$files], fn ($f) => $f instanceof UploadedFile));
        if (! $files) {
            return $this->fail('No files uploaded');
        }

        $results = [];
        foreach (array_slice($files, 0, 10) as $file) {
            $result = $this->store($file, $folder, $request);
            if (is_array($result)) {
                $results[] = $result;
            }
        }
        if (! $results) {
            return $this->fail('No valid files uploaded');
        }

        return response()->json(['status' => true, 'data' => ['files' => $results]], 201);
    }

    /** DELETE /api/v1/files  body: { url: "/uploads/<folder>/<file>" }  (admin) */
    public function destroy(Request $request): JsonResponse
    {
        $url = (string) $request->input('url', '');
        if (! str_starts_with($url, '/uploads/') && ! str_starts_with($url, '/api/uploads/')) {
            return $this->fail('Invalid file url');
        }

        $target = UploadStorage::resolve($url);
        if ($target === null) {
            // Node returned 200 for a valid-but-missing path and 400 for an invalid one; we can't
            // distinguish without the file, so treat a well-formed path as already deleted.
            if (preg_match('#^/(api/)?uploads/[A-Za-z0-9_-]+/[A-Za-z0-9._-]+$#', $url)) {
                return response()->json(['status' => true, 'message' => 'File deleted']);
            }

            return $this->fail('Invalid file path');
        }

        try {
            @unlink($target);
        } catch (Throwable) {
            return response()->json(['status' => false, 'message' => 'Failed to delete file'], 500);
        }

        return response()->json(['status' => true, 'message' => 'File deleted']);
    }

    /** GET /api/uploads/{path}  and  GET /uploads/{path} */
    public function serve(Request $request, string $path): Response
    {
        $target = UploadStorage::resolve($path);
        $smallAlias = false;
        if ($target === null && preg_match('#^(.+)-sm\.webp$#', $path, $sm)) {
            // Module 13: the web feed + APK ask for "<name>-sm.webp" thumbnails (a static-asset convention). Uploads are
            // WebP now, so serve the 480w responsive variant of "<name>.webp" instead of a 404.
            $target = UploadStorage::resolve($sm[1].'.webp');
            $smallAlias = $target !== null;
        }
        if ($target === null) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        // Module 13: ?w=<px> → cached WebP variant at the nearest allowed responsive width (stills only; generated once).
        $w = (int) $request->query('w', $smallAlias ? 480 : 0);
        if ($w > 0 && strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'apk') {
            $variant = \App\Support\M13\MediaPipeline::variant($target, \App\Support\M13\MediaPipeline::snapWidth($w));
            if ($variant !== null) {
                $target = $variant;
            }
        }

        $response = new BinaryFileResponse($target, 200, [], true, null, true, true);
        $response->headers->set('Content-Type', UploadStorage::contentType($target));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'apk') {
            $response->setContentDisposition('attachment', basename($target));
            $response->headers->set('Cache-Control', 'public, max-age=3600');
        } else {
            $days = \App\Support\Settings::get('performance.media_cache_days');
            $seconds = $days !== null ? max(0, (int) $days * 86400) : max((int) config('battleasia.uploads.cache_seconds', 604800), 0);
            $response->headers->set('Cache-Control', 'public, max-age='.$seconds.($seconds > 0 ? ', immutable' : ''));
        }

        $response->isNotModified($request);

        return $response;
    }

    /** @return array<string,mixed>|string  file descriptor or error message */
    private function store(UploadedFile $file, string $folder, ?Request $request = null): array|string
    {
        if (! $file->isValid()) {
            return UploadStorage::uploadErrorMessage($file);
        }
        if ((int) $file->getSize() > UploadStorage::maxBytes($folder)) {
            return 'File too large';
        }
        if ($error = UploadStorage::validate($file)) {
            return $error;
        }

        // Module 13: signature/dimension validation, quota + disk guard, WebP re-encode to the folder's budget,
        // dedup, media_assets bookkeeping. Evidence folders keep the original bytes. Same response fields + additions.
        $user = $request?->attributes->get('authUser');
        try {
            $r = \App\Support\M13\MediaPipeline::store($file, $folder, $user instanceof \App\Models\User ? $user : null);
        } catch (\RuntimeException $e) {
            $this->lastStatus = in_array($e->getCode(), [413, 422, 429, 507], true) ? $e->getCode() : 400;

            return $e->getMessage() ?: 'Upload failed';
        } catch (Throwable) {
            return 'Upload failed';
        }

        return [
            'url' => $r['url'],
            'filename' => $r['filename'],
            'originalName' => $file->getClientOriginalName(),
            'size' => $r['size'],
            'mimetype' => $r['mimetype'],
            // M13 additions
            'width' => $r['width'],
            'height' => $r['height'],
            'originalSize' => $r['originalSize'],
            'optimized' => $r['optimized'],
        ];
    }

    /** M13: HTTP status for the last store() failure (quota 413/429, disk 507); legacy default 400. */
    private int $lastStatus = 400;

    private function fail(string $message, int $code = 400): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message], $code);
    }
}
