<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Enums\ActionType;
use App\Files\FileFinder;
use App\Memory\SubjectResolver;
use App\Models\File;
use App\Models\Message;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LinkFile implements Classified, Tool
{
    /**
     * @param  Message  $message  Josh's message, which a newly named topic's embedding is charged to.
     */
    public function __construct(
        private Message $message,
        private FileFinder $files,
        private SubjectResolver $subjects,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::FileLink];
    }

    public function name(): string
    {
        return 'link_file';
    }

    public function description(): string
    {
        return 'Say who or what a file is about: people, projects or topics. A linked file comes up with them. '
            .'Use it when Josh says so ("that\'s the Houston vendor PDF") or it is plainly about one. Set unlink=true to take a link away.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'file' => ['required', 'string', 'max:255'],
            'subjects' => ['required', 'array', 'min:1'],
            'subjects.*.type' => ['required', Rule::in(['person', 'project', 'topic'])],
            'subjects.*.name' => ['required', 'string', 'max:255'],
            'unlink' => ['nullable', 'boolean'],
        ]);

        $file = $this->files->find($input['file']);

        if (is_string($file)) {
            return $file;
        }

        return $this->actions->once(ActionType::FileLink, ['link_file', $file->id, $input['subjects'], (bool) ($input['unlink'] ?? false)], fn (): Change|string => ($input['unlink'] ?? false)
            ? $this->unlink($file, $input['subjects'])
            : $this->link($file, $input['subjects']));
    }

    /**
     * @param  list<array{type: string, name: string}>  $named
     */
    private function unlink(File $file, array $named): Change|string
    {
        $removed = collect($named)
            ->map(fn (array $subject): ?Model => match ($subject['type']) {
                'person' => $this->subjects->person($subject['name']),
                'project' => $this->subjects->project($subject['name']),
                default => $this->subjects->topic($subject['name']),
            })
            ->filter()
            ->filter(fn (Model $subject): bool => DB::table('file_subjects')
                ->where(['file_id' => $file->id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey()])
                ->delete() > 0);

        if ($removed->isEmpty()) {
            return "{$file->name} wasn't linked to any of those.";
        }

        return new Change(
            message: "{$file->name} is no longer linked to ".$removed->pluck('name')->implode(', ').'.',
            summary: "Unlinked {$file->name} (file #{$file->id}) from ".$removed->pluck('name')->implode(', '),
            payload: ['file_id' => $file->id, 'unlinked' => $this->refs($removed)],
        );
    }

    /**
     * @param  list<array{type: string, name: string}>  $named
     */
    private function link(File $file, array $named): Change|string
    {
        [$subjects, $missing] = $this->subjects->resolve($named, $this->message);

        $added = collect($subjects)->filter(fn (Model $subject): bool => DB::table('file_subjects')->insertOrIgnore([
            'file_id' => $file->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]) > 0);

        $message = ($subjects === [] ? "{$file->name} wasn't linked to anything." : "{$file->name} is linked to ".collect($subjects)->pluck('name')->implode(', ').'.')
            .($missing === [] ? '' : ' Not linked to '.implode(', ', $missing).': no such project is tracked.');

        // Already linked to all of them: nothing changed, so nothing to log.
        if ($added->isEmpty()) {
            return $message;
        }

        return new Change(
            message: $message,
            summary: "Linked {$file->name} (file #{$file->id}) to ".$added->pluck('name')->implode(', '),
            payload: ['file_id' => $file->id, 'linked' => $this->refs($added)],
        );
    }

    /**
     * @param  Collection<int, Model>  $subjects
     * @return list<array{type: string, id: int}>
     */
    private function refs(Collection $subjects): array
    {
        return $subjects->map(fn (Model $subject): array => ['type' => $subject->getMorphClass(), 'id' => $subject->getKey()])->values()->all();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'file' => $schema->string()->description('The file\'s number (12) or name.')->required(),
            'subjects' => $schema->array()->items($schema->object([
                'type' => $schema->string()->enum(['person', 'project', 'topic'])->required(),
                'name' => $schema->string()->required(),
            ]))->description('Who or what the file is about.')->required(),
            'unlink' => $schema->boolean()->description('True to remove these links instead of adding them.'),
        ];
    }
}
