<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $body = "# Notes\n\n".fake()->paragraph();

        return [
            'repository_id' => Repository::factory(),
            'path' => 'docs/'.fake()->unique()->slug(2).'.md',
            'blob_sha' => fake()->sha1(),
            'body' => $body,
            'size_bytes' => strlen($body),
        ];
    }
}
