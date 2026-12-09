<?php

namespace App\Catalog;

use Anthropic\Client;
use Anthropic\Models\ModelInfo;
use App\Catalog\Contracts\ModelList;

/**
 * Anthropic's Models API, through its official PHP SDK. Retired models are
 * only listed when asked for, so all three stages are asked for.
 */
class AnthropicModelList implements ModelList
{
    public function __construct(private Client $client) {}

    public function all(): array
    {
        $models = [];

        foreach ($this->client->models->list(lifecycle: ['active', 'deprecated', 'retired'], limit: 1000)->pagingEachItem() as $model) {
            /** @var ModelInfo $model */
            $models[] = (array) $model->jsonSerialize();
        }

        return $models;
    }
}
