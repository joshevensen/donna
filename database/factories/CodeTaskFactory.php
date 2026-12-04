<?php

namespace Database\Factories;

use App\Enums\CodeTaskRisk;
use App\Enums\CodeTaskStatus;
use App\Enums\CodeTaskTier;
use App\Models\CodeTask;
use App\Models\File;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CodeTask>
 */
class CodeTaskFactory extends Factory
{
    /**
     * An idea in a repository that belongs to a project.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository_id' => fn (): int => Repository::factory()->create(['project_id' => Project::factory()])->id,
            'project_id' => fn (array $attributes): int => Repository::find($attributes['repository_id'])->project_id
                ?? tap(Project::factory()->create(), fn (Project $project) => Repository::whereKey($attributes['repository_id'])->update(['project_id' => $project->id]))->id,
            'title' => fake()->sentence(4),
            'tier' => CodeTaskTier::Normal,
            'risk' => CodeTaskRisk::Normal,
            'status' => CodeTaskStatus::Idea,
            'position' => fn (): int => ((int) CodeTask::query()->max('position')) + 1,
            'status_changed_at' => now(),
        ];
    }

    /**
     * In the given repository, which is put in a project if it isn't in one.
     */
    public function in(Repository $repository): static
    {
        return $this->state(['repository_id' => $repository->id]);
    }

    /**
     * With a spec, and the status given.
     */
    public function specced(string $spec = "## Goal\n\nShip it.\n\n## Acceptance criteria\n\n- AC-1: it works.\n", CodeTaskStatus $status = CodeTaskStatus::Draft): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status,
            'spec_file_id' => File::factory()->markdown($spec)->state(['name' => 'task-'.Str::slug($attributes['title'] ?? 'spec').'.md']),
        ]);
    }

    public function draft(): static
    {
        return $this->specced();
    }

    public function ready(): static
    {
        return $this->specced(status: CodeTaskStatus::Ready);
    }

    /**
     * Claimed by a run that is building it now.
     */
    public function building(): static
    {
        return $this->specced(status: CodeTaskStatus::Building)->state(fn (): array => [
            'run_id' => (string) Str::uuid(),
            'session_id' => 'session_'.Str::random(20),
            'session_url' => 'https://claude.ai/code/session_'.Str::random(20),
            'claimed_at' => now()->subMinutes(10),
            'last_activity_at' => now()->subMinutes(10),
        ]);
    }

    /**
     * Claimed earlier, and now in the status given.
     */
    public function started(CodeTaskStatus $status): static
    {
        return $this->building()->state(['status' => $status]);
    }
}
