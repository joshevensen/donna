<?php

namespace App\Code\Tasks;

use App\Enums\CodeTaskFileKind;
use App\Enums\CodeTaskNoteKind;
use App\Enums\FileKind;
use App\Enums\MessageAuthor;
use App\Files\Encoding;
use App\Files\FileIntake;
use App\Files\FileWriter;
use App\Files\Sniffer;
use App\Files\UnsupportedFile;
use App\Models\CodeTask;
use App\Models\CodeTaskFile;
use App\Models\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What Donna's plugins send her for a task: the mockup set from
 * `/donna:update` (pages, their screenshots, a note), and the build
 * run's screenshots of what it built.
 *
 * Sending a mockup set again replaces the earlier one. A page sent again
 * under the same name, and the note, become a new version of the same
 * File, so nothing is lost; screenshots are replaced.
 */
class TaskFiles
{
    public function __construct(
        private FileIntake $intake,
        private FileWriter $writer,
        private Sniffer $sniffer,
        private CodeTasks $tasks,
    ) {}

    /**
     * Replace the task's mockup set. Its status was checked by the caller,
     * under the same lock.
     *
     * @param  list<array{kind: CodeTaskFileKind, name: string, bytes: string}>  $uploads
     *
     * @throws UnsupportedFile
     */
    public function replaceMockup(CodeTask $task, array $uploads): void
    {
        $this->checkAll($uploads);

        $existing = $task->files()->with('file')->get()->filter(fn (CodeTaskFile $attached): bool => $attached->kind->isMockupSet());
        $kept = [];

        foreach ($uploads as $upload) {
            $same = match ($upload['kind']) {
                CodeTaskFileKind::Mockup => $existing->first(fn (CodeTaskFile $attached): bool => $attached->kind === CodeTaskFileKind::Mockup && $attached->file->name === $this->pageName($upload['name'])),
                CodeTaskFileKind::Note => $existing->first(fn (CodeTaskFile $attached): bool => $attached->kind === CodeTaskFileKind::Note),
                default => null,
            };

            if ($same !== null && ! $same->file->trashed()) {
                $this->writer->write($same->file, $this->text($upload['bytes']), MessageAuthor::Josh, 'Sent again by /donna:update');
                $same->touch();
                $kept[] = $same->id;

                continue;
            }

            $this->attach($task, $upload);
        }

        // The rest of the earlier set is replaced.
        $existing->reject(fn (CodeTaskFile $attached): bool => in_array($attached->id, $kept, true))->each($this->letGo(...));

        $counts = collect($uploads)->countBy(fn (array $upload): string => $upload['kind']->value);

        $this->tasks->note($task, CodeTaskNoteKind::MockupArrived, "A mockup arrived for {$task->label()} \"{$task->title}\" from /donna:update: "
            .Str::plural('page', $counts->get('mockup', 0), prependCount: true).', '
            .Str::plural('screenshot', $counts->get('screenshot', 0), prependCount: true)
            .($counts->has('note') ? ', and a note of what was decided while tuning it' : '')
            .'. Next time the task comes up, read it with code_task_read, walk Josh through the note and fold it into the spec.');
    }

    /**
     * The build run's screenshots of what it built. A run's set replaces
     * the ones an earlier run sent.
     *
     * @param  list<array{kind: CodeTaskFileKind, name: string, bytes: string}>  $uploads
     *
     * @throws UnsupportedFile
     */
    public function addResults(CodeTask $task, array $uploads): void
    {
        $this->checkAll($uploads);

        $task->files()->with('file')->where('kind', CodeTaskFileKind::Result)->where('created_at', '<', $task->claimed_at)->get()
            ->each($this->letGo(...));

        foreach ($uploads as $upload) {
            $this->attach($task, $upload);
        }
    }

    /**
     * Take a file off the task and delete it. It is marked as the task's
     * first, so it stays out of Files and the files in play even if it is
     * brought back.
     */
    private function letGo(CodeTaskFile $attached): void
    {
        $attached->file->update(['meta' => [...($attached->file->meta ?? []), 'code_task_id' => $attached->code_task_id]]);
        $attached->delete();
        $attached->file->delete();
    }

    /**
     * Every file is checked before any is stored, so a bad one stores none.
     *
     * @param  list<array{kind: CodeTaskFileKind, name: string, bytes: string}>  $uploads
     *
     * @throws UnsupportedFile
     */
    private function checkAll(array $uploads): void
    {
        foreach ($uploads as $upload) {
            $name = $upload['name'];

            match ($upload['kind']) {
                CodeTaskFileKind::Mockup => $this->text($upload['bytes'], $name) !== '' && in_array(Str::lower(pathinfo($name, PATHINFO_EXTENSION)), ['html', 'htm'], true)
                    ?: throw new UnsupportedFile("{$name}: a mockup page is an .html file"),
                CodeTaskFileKind::Note => $this->text($upload['bytes'], $name),
                CodeTaskFileKind::Screenshot, CodeTaskFileKind::Result => $this->sniffer->sniff($upload['bytes'], $name)->kind === FileKind::Image
                    ?: throw new UnsupportedFile("{$name}: a screenshot is a PNG, JPEG, WebP or GIF image"),
            };
        }
    }

    /**
     * @param  array{kind: CodeTaskFileKind, name: string, bytes: string}  $upload
     */
    private function attach(CodeTask $task, array $upload): void
    {
        $file = match ($upload['kind']) {
            CodeTaskFileKind::Mockup => $this->textFile($this->pageName($upload['name']), FileKind::Html, 'text/html', $this->text($upload['bytes'])),
            CodeTaskFileKind::Note => $this->textFile($this->noteName($task), FileKind::Markdown, 'text/markdown', $this->text($upload['bytes'])),
            default => $this->intake->upload($upload['bytes'], $upload['name']),
        };

        $task->files()->create(['file_id' => $file->id, 'kind' => $upload['kind']]);
    }

    private function textFile(string $name, FileKind $kind, string $mime, string $body): File
    {
        return DB::transaction(function () use ($name, $kind, $mime, $body): File {
            $file = File::create(['name' => $name, 'kind' => $kind, 'mime' => $mime, 'size_bytes' => strlen($body)]);

            $this->writer->write($file, $body, MessageAuthor::Josh, 'Sent by /donna:update');

            return $file;
        });
    }

    /**
     * @throws UnsupportedFile
     */
    private function text(string $bytes, string $name = 'the file'): string
    {
        $text = $bytes === '' ? null : Encoding::toUtf8($bytes);

        return $text ?? throw new UnsupportedFile("{$name}: not text");
    }

    /**
     * A page's name is what matches it to the page sent last time.
     */
    private function pageName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name))));

        return Str::limit($name === '' ? 'mockup.html' : $name, 200, '');
    }

    private function noteName(CodeTask $task): string
    {
        return 'task-'.$task->id.'-mockup-note.md';
    }
}
