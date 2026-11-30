<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Enums\ActionType;
use App\Enums\FileRole;
use App\Files\FileFinder;
use App\Files\FileLibrary;
use App\Models\Message;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class RenameFile implements Classified, Tool
{
    public function __construct(
        private Message $reply,
        private FileFinder $files,
        private FileLibrary $library,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::FileRename];
    }

    public function name(): string
    {
        return 'rename_file';
    }

    public function description(): string
    {
        return 'Give a file a new name.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'file' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:200', 'not_regex:#[/\\\\\x00-\x1F]#'],
        ]);

        $file = $this->files->find($input['file']);

        if (is_string($file)) {
            return $file;
        }

        return $this->actions->once(ActionType::FileRename, ['rename_file', $file->id, trim($input['name'])], function () use ($file, $input): Change|string {
            $old = $file->name;

            $this->library->rename($file, trim($input['name']));
            $this->library->touch($file, $this->reply, FileRole::Opened);

            if ($file->name === $old) {
                return "File #{$file->id} is already called \"{$old}\". Nothing changed.";
            }

            return new Change(
                message: "Renamed \"{$old}\" to \"{$file->name}\" (still file #{$file->id}).",
                summary: "Renamed {$old} to {$file->name} (file #{$file->id})",
                payload: ['file_id' => $file->id, 'from' => $old, 'to' => $file->name],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'file' => $schema->string()->description('The file\'s number (12) or current name.')->required(),
            'name' => $schema->string()->description('The new name, with its extension.')->required(),
        ];
    }
}
