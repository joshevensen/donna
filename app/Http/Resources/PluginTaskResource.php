<?php

namespace App\Http\Resources;

use App\Models\CodeTask;
use App\Models\CodeTaskFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Code Task as Donna's plugins read it (`/api/v1/plugins`): what to build,
 * where, against which mockup, and the PR once there is one. The run gets
 * attachments through Donna's own host, never from storage.
 *
 * @mixin CodeTask
 */
class PluginTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $repository = $this->repository;
        $pullRequest = $this->pullRequest;

        return [
            'id' => $this->id,
            'label' => $this->label(),
            'title' => $this->title,
            'tier' => $this->tier,
            'risk' => $this->risk,
            'status' => $this->status,
            'repository' => [
                'owner' => $repository->owner,
                'name' => $repository->name,
                'full_name' => "{$repository->owner}/{$repository->name}",
                'default_branch' => $repository->default_branch,
                'url' => $repository->url,
            ],
            'spec' => $this->specFile?->body(),
            'files' => $this->files->map(fn (CodeTaskFile $attached): array => [
                'id' => $attached->file_id,
                'kind' => $attached->kind,
                'name' => $attached->file->name,
                'mime' => $attached->file->mime,
                'size_bytes' => $attached->file->size_bytes,
                'version' => $attached->file->currentVersion?->number,
                'url' => route('api.v1.plugins.code-tasks.files.show', [$this->id, $attached->file_id]),
            ])->all(),
            'dependencies' => $this->dependencies->map(fn (CodeTask $dependency): array => [
                'id' => $dependency->id,
                'title' => $dependency->title,
                'status' => $dependency->status,
            ])->all(),
            'pull_request' => $this->pull_request_number === null ? null : [
                'number' => $this->pull_request_number,
                'url' => $pullRequest?->url ?? rtrim((string) $repository->url, '/')."/pull/{$this->pull_request_number}",
                'state' => $pullRequest?->state,
                'draft' => $pullRequest?->draft,
                'head_branch' => $pullRequest?->head_branch,
            ],
        ];
    }

    /**
     * Everything the resource reads, in one go.
     */
    public static function load(CodeTask $task): self
    {
        return new self($task->load(['repository', 'specFile.currentVersion', 'files.file.currentVersion', 'dependencies', 'pullRequest']));
    }
}
