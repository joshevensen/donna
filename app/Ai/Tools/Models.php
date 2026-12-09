<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Catalog\Catalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * The model catalog as /models shows it: what each capability uses, its
 * margin and floor, and every model's status, price and scores. A query,
 * formatted by code.
 */
class Models implements Classified, Tool
{
    public function __construct(private Catalog $catalog) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'models';
    }

    public function description(): string
    {
        return 'The model catalog: which model each capability (reply, tagging, extraction) uses, its margin and floor, '
            .'and every known model with its status, price, and where it is approved and how it scored. Answer questions about your models from it.';
    }

    public function handle(Request $request): string
    {
        return $this->catalog->text();
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
