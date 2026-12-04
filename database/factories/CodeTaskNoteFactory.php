<?php

namespace Database\Factories;

use App\Enums\CodeTaskNoteKind;
use App\Models\CodeTask;
use App\Models\CodeTaskNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CodeTaskNote>
 */
class CodeTaskNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code_task_id' => CodeTask::factory(),
            'kind' => CodeTaskNoteKind::Review,
            'body' => 'Task is ready for review.',
            'created_at' => now(),
        ];
    }
}
