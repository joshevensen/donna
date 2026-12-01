<?php

namespace App\Actions;

use App\Models\Repository;

/**
 * Something a tool just changed, as it goes into the log.
 */
final readonly class Change
{
    /**
     * @param  string  $message  What the tool tells the model.
     * @param  string  $summary  One line, written by code, for the log: "Renamed plan.md to launch-plan.md".
     * @param  array<string, mixed>  $payload  What was done, as ids and values. Never a second copy of a file's or a fact's text.
     * @param  Repository|null  $repository  The repo it is about, when it is about one.
     */
    public function __construct(
        public string $message,
        public string $summary,
        public array $payload = [],
        public ?Repository $repository = null,
    ) {}
}
