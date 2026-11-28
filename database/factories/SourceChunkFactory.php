<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\SourceChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceChunk>
 */
class SourceChunkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $body = fake()->paragraph();

        return [
            'chunkable_type' => 'document',
            'chunkable_id' => Document::factory(),
            'repository_id' => fn (array $attributes): int => Document::find($attributes['chunkable_id'])->repository_id,
            'position' => 0,
            'heading_path' => null,
            'body' => $body,
            'content_hash' => hash('sha256', "\n".$body),
        ];
    }
}
