<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\Document;

class DocumentController extends Controller
{
    /**
     * One doc from a repo, as written, for the viewer.
     */
    public function show(Document $document): DocumentResource
    {
        abort_if($document->removed_at !== null || ! $document->repository->isActive(), 404);

        return new DocumentResource($document);
    }
}
