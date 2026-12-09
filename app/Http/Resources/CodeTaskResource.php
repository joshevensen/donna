<?php

namespace App\Http\Resources;

use App\Models\CodeTask;
use App\Models\CodeTaskFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Code Task as the web app links to it from the chat. Read-only: every
 * change goes through Donna.
 *
 * @mixin CodeTask
 */
class CodeTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'code_task',
            'label' => $this->label(),
            'title' => $this->title,
            'tier' => $this->tier,
            'risk' => $this->risk,
            'status' => $this->status,
            'position' => $this->position,
            'project' => ['id' => $this->project->id, 'name' => $this->project->name],
            'repository' => Refs::repository($this->repository),
            'spec_file_id' => $this->spec_file_id,
            // The spec's markdown, for the read-only task view: only one task at a time carries it.
            // A deleted spec is gone, as it is everywhere else in the app.
            'spec' => $this->whenLoaded('specFile', fn (): ?string => $this->specFile === null || $this->specFile->trashed() ? null : $this->specFile->body()),
            // What was sent to the task (mockup pages, screenshots, notes), in the order it was sent.
            // A deleted file is left out, as it is everywhere else in the app.
            'attachments' => $this->whenLoaded('files', fn (): array => $this->files
                ->reject(fn (CodeTaskFile $attached): bool => $attached->file === null || $attached->file->trashed())
                ->map(fn (CodeTaskFile $attached): array => [
                    'id' => $attached->file->id,
                    'name' => $attached->file->name,
                    'kind' => $attached->file->kind,
                    'attached_as' => $attached->kind,
                ])
                ->values()
                ->all()),
            'pull_request' => $this->pullRequest === null ? null : [...Refs::pullRequest($this->pullRequest), 'url' => $this->pullRequest->url],
            'dependencies' => $this->dependencies->map(fn (CodeTask $dependency): array => [
                'id' => $dependency->id,
                'label' => $dependency->label(),
                'title' => $dependency->title,
                'status' => $dependency->status,
            ])->all(),
            'session_url' => $this->session_url,
            'status_changed_at' => $this->status_changed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
