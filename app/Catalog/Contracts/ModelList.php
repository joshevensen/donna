<?php

namespace App\Catalog\Contracts;

/**
 * Anthropic's list of its models. Behind an interface so tests answer it
 * from a fixture, as the batch API is.
 */
interface ModelList
{
    /**
     * Every model, active, deprecated and retired, each as the Models API
     * returns it: `id`, `display_name`, `lifecycle`, `retires_at`, `capabilities`, …
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array;
}
