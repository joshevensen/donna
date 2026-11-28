<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A doc from a repo, as written. One too large to store is listed with the
 * reason and no text.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $limit = config('donna.files.viewer_bytes');
        $long = $this->body !== null && strlen($this->body) > $limit;

        return [
            'id' => $this->id,
            'path' => $this->path,
            // The viewer is sent the same amount of a very long doc as of a very long file.
            'body' => $long ? mb_strcut($this->body, 0, $limit) : $this->body,
            'skipped_reason' => $this->skipped_reason,
            'truncated' => $long,
            'size_bytes' => $this->size_bytes,
            'url' => $this->url(),
            'updated_at' => $this->updated_at,
            'repository' => Refs::repository($this->repository),
        ];
    }
}
