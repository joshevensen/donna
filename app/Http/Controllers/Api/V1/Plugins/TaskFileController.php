<?php

namespace App\Http\Controllers\Api\V1\Plugins;

use App\Code\Tasks\TaskFiles;
use App\Enums\CodeTaskFileKind;
use App\Enums\CodeTaskStatus;
use App\Files\UnsupportedFile;
use App\Http\Controllers\Controller;
use App\Http\Resources\PluginTaskResource;
use App\Models\CodeTask;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A task's attachments, through Donna's own host: a mockup set sent by
 * `/donna:update`, and a build run's screenshots of what it built.
 */
class TaskFileController extends Controller
{
    /**
     * One attachment's bytes, as a download. Only files attached to this
     * task are served.
     */
    public function show(CodeTask $codeTask, File $file): Response
    {
        abort_unless($codeTask->files()->where('file_id', $file->id)->exists(), 404);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ];

        if ($file->kind->isStored()) {
            abort_unless($file->storage_path !== null && Storage::exists($file->storage_path), 404);

            return Storage::download($file->storage_path, $file->name, ['Content-Type' => $file->mime, ...$headers]);
        }

        $body = $file->body() ?? abort(404);

        return response()->streamDownload(function () use ($body): void {
            echo $body;
        }, $file->name, ['Content-Type' => "{$file->mime}; charset=UTF-8", ...$headers]);
    }

    /**
     * A mockup set (pages, screenshots, at most one note), accepted only
     * while the spec is being written, and replacing the earlier set. Or a
     * build run's `result` screenshots, accepted only from the run holding
     * the task. The two never mix in one call.
     */
    public function store(Request $request, CodeTask $codeTask, TaskFiles $files): PluginTaskResource
    {
        $validated = $request->validate([
            'run_id' => ['nullable', 'string'],
            'files' => ['required', 'array', 'min:1', 'max:'.config('donna.code.files_per_upload')],
            'files.*.kind' => ['required', Rule::enum(CodeTaskFileKind::class)],
            'files.*.file' => ['required', 'file', 'max:'.config('donna.files.max_kilobytes')],
        ]);

        $uploads = array_map(fn (array $upload): array => [
            'kind' => CodeTaskFileKind::from($upload['kind']),
            'name' => $upload['file']->getClientOriginalName(),
            'bytes' => (string) $upload['file']->get(),
        ], array_values($validated['files']));

        $results = array_filter($uploads, fn (array $upload): bool => $upload['kind'] === CodeTaskFileKind::Result);
        $notes = array_filter($uploads, fn (array $upload): bool => $upload['kind'] === CodeTaskFileKind::Note);

        if ($results !== [] && count($results) !== count($uploads)) {
            throw ValidationException::withMessages(['files' => "Send a run's result screenshots on their own, not with a mockup."]);
        }

        if (count($notes) > 1) {
            throw ValidationException::withMessages(['files' => 'A mockup has at most one note.']);
        }

        try {
            DB::transaction(function () use ($codeTask, $uploads, $results, $validated, $files): void {
                $task = CodeTask::query()->lockForUpdate()->findOrFail($codeTask->id);

                if ($results !== []) {
                    abort_unless($task->isHeldBy($validated['run_id'] ?? null), 409, "Only the run holding {$task->label()} sends result screenshots.");

                    $files->addResults($task, $uploads);

                    return;
                }

                abort_unless(in_array($task->status, [CodeTaskStatus::Idea, CodeTaskStatus::Draft], true), 409,
                    "{$task->label()} is {$task->status->value}: its spec is locked, so a mockup can't change now. Josh drafts it again first, by editing its spec with Donna.");

                $files->replaceMockup($task, $uploads);
            });
        } catch (UnsupportedFile $exception) {
            throw ValidationException::withMessages(['files' => $exception->getMessage()]);
        }

        return PluginTaskResource::load($codeTask->refresh());
    }
}
