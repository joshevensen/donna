<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FileKind;
use App\Http\Controllers\Controller;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * A file's bytes, for showing an image, opening a PDF's original, or
 * downloading a text file. Always served by the app to a signed-in session,
 * never as a public storage link, and only ever as the type the content was
 * found to be when it arrived.
 */
class FileContentController extends Controller
{
    public function show(Request $request, File $file): Response
    {
        if ($file->kind === FileKind::Html && $request->query('variant') === 'page') {
            return $this->page($file);
        }

        if (! $file->kind->isStored()) {
            return $this->text($file);
        }

        // Images have a smaller copy for the thread and the viewer; the original is for "Open original".
        $preview = $request->query('variant') === 'preview' ? $file->previewPath() : null;
        $path = $preview ?? $file->storage_path;

        abort_unless($path !== null && Storage::exists($path), 404);

        return Storage::response($path, $file->name, [
            'Content-Type' => $preview !== null ? 'image/jpeg' : $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            // An image opened on its own is only ever an image. (A PDF needs the browser's own viewer, so it gets no such fence.)
            ...($file->kind === FileKind::Image ? ['Content-Security-Policy' => "default-src 'none'; sandbox"] : []),
            // What was uploaded never changes, so the browser can keep it. Only this browser: it is Josh's.
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /**
     * A mockup page, for the viewer's frame. It runs its own scripts (its
     * states are reachable by clicking), but sandboxed: an origin of its
     * own, so it can't read Donna's cookies or call her API, and it can load
     * nothing from anywhere. Only Donna's own page may frame it.
     */
    private function page(File $file): Response
    {
        $body = $file->body();

        abort_if($body === null, 404);

        return response($body, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * A text file is only ever a download: never a page the browser would run.
     */
    private function text(File $file): Response
    {
        $body = $file->body();

        abort_if($body === null, 404);

        return response()->streamDownload(
            function () use ($body): void {
                echo $body;
            },
            $file->name,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
