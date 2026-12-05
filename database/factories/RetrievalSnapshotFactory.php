<?php

namespace Database\Factories;

use App\Enums\MessageAuthor;
use App\Models\Message;
use App\Models\RetrievalSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RetrievalSnapshot>
 */
class RetrievalSnapshotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory()->state(['author' => MessageAuthor::Donna]),
            'data' => ['exchanges' => [], 'facts' => [], 'chunks' => [], 'sources' => []],
        ];
    }
}
