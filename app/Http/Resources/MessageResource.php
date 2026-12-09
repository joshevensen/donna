<?php

namespace App\Http\Resources;

use App\Actions\Report;
use App\Conversation\Bubbles;
use App\Enums\ActionType;
use App\Enums\FileRole;
use App\Enums\MessageStatus;
use App\Models\Action;
use App\Models\File;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'author' => $this->author,
            'body' => $this->body,
            // Only Donna splits a reply into several texts; what Josh typed is one.
            'bubbles' => $this->isFromDonna() ? Bubbles::split($this->body) : array_filter([$this->body], filled(...)),
            'source' => $this->source,
            'status' => $this->status,
            'in_reply_to_id' => $this->in_reply_to_id,
            'error' => $this->error,
            'citations' => $this->meta['citations'] ?? [],
            'sources' => $this->sources(),
            'actions' => $this->meta['actions'] ?? [],
            'files' => $this->files(),
            // What waits on Josh's tap in this reply, or was decided in it: the cards under it.
            'approvals' => $this->approvals(),
            // What she had already done outside herself, under trust, before a reply that failed: there is no reply to say it.
            'did' => $this->status === MessageStatus::Failed ? Report::for($this->resource) : [],
            // The sending device's own key, so it can tell a send it wasn't sure of did arrive.
            'client_key' => $this->client_key,
            // Whether it was sent, or written, in discussion mode.
            'discussion' => (bool) ($this->meta['discussion'] ?? false),
            // Whether it was sent, or written, in eval mode, or is an eval run's report: drawn with a border.
            'eval' => $this->resource->isEval(),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * One card per file: what Josh attached, and what Donna created, edited
     * or opened in this reply. Each says whether the file is kept now, so a
     * keep is visible wherever the file appears.
     *
     * @return list<array<string, mixed>>
     */
    private function files(): array
    {
        $this->resource->loadMissing(['files', 'fileVersions' => fn ($query) => $query->select(['id', 'file_id', 'message_id', 'number', 'summary'])->orderBy('number')]);

        return $this->resource->files
            ->sortBy('id')
            ->groupBy('id')
            ->map(function (Collection $rows): array {
                /** @var File $file */
                $file = $rows->first();
                $role = $rows->map(fn (File $row): FileRole => FileRole::from($row->pivot->role))->sortByDesc(fn (FileRole $role): int => $role->weight())->first();
                $changes = $this->resource->fileVersions->where('file_id', $file->id)->pluck('summary');

                return [
                    'id' => $file->id,
                    'name' => $file->name,
                    'kind' => $file->kind,
                    'role' => $role,
                    'kept' => $file->isKept(),
                    'deleted' => $file->trashed(),
                    'size_bytes' => $file->size_bytes,
                    'meta' => (object) FileResource::publicMeta($file),
                    // What changed, for an edit's card. Written by code when the edit was made.
                    'note' => $role !== FileRole::Edited || $changes->isEmpty() ? null : ($changes->count() === 1 ? $changes->first() : $changes->count().' changes'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The actions of this reply that asked for Josh's tap, each as its card
     * shows it, and any trust taken back in it. What ran on its own inside
     * Donna has no card: it is in the log.
     *
     * @return list<array<string, mixed>>
     */
    private function approvals(): array
    {
        if (! $this->isFromDonna()) {
            return [];
        }

        $this->resource->loadMissing('actions.repository');

        return $this->resource->actions
            // One whose reply failed before he saw it is not a card: if the reply is tried again, the new proposal is.
            ->filter(fn (Action $action): bool => (! $action->autonomous || $action->type === ActionType::TrustRevoke) && ! $action->wasAbandoned())
            ->sortBy('id')
            ->map(fn (Action $action): array => (new ActionResource($action))->resolve())
            ->values()
            ->all();
    }

    /**
     * What the reply's context held, for "What I looked at": the web pages
     * she cited first, then the memory she was given.
     *
     * @return list<array{type: string, label: string, url?: string, file_id?: int, open?: array{type: string, id: int}}>
     */
    private function sources(): array
    {
        $web = array_map(fn (array $citation): array => [
            'type' => 'web',
            'label' => $citation['title'] ?? $citation['url'],
            'url' => $citation['url'],
        ], $this->meta['citations'] ?? []);

        // Why each was picked is for tuning by query, not for the app.
        $memory = array_map(fn (array $source): array => Arr::except($source, 'why'), $this->meta['sources'] ?? []);

        return array_slice([...$web, ...$memory], 0, config('donna.context.sources'));
    }
}
