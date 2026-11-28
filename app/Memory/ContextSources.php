<?php

namespace App\Memory;

use App\Memory\Context\Memory;
use App\Memory\Context\RelatedChunk;
use App\Memory\Context\RelatedExchange;
use App\Memory\Context\RelatedFact;
use App\Memory\Context\RelatedPerson;
use App\Memory\Context\RelatedSource;
use App\Memory\Context\RelatedTopic;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Names what a reply's context held, for "What I looked at" in the app.
 * These are what Donna was shown, not proof of what she relied on. Picking
 * and labelling them is code; no model is asked.
 */
class ContextSources
{
    /**
     * The top of the memory block, each as a type and a label a person would
     * recognise. Facts and past messages are ranked by their retrieval score;
     * people and topics have none, so a couple of places are kept for them.
     *
     * A part of a kept file is named "File name › Heading" and carries the
     * file's ID, so tapping it opens the file. A part of synced repo text is
     * a `repo` source: "repo › doc or issue › heading", with its address on
     * the host and what the app opens for it.
     *
     * Each also carries why it was picked: its retrieval score, if it has
     * one, and how it matched. That is for tuning by query; the API leaves
     * it out.
     *
     * @return list<array{type: string, label: string, file_id?: int, url?: string, open?: array{type: string, id: int}, why: array{score?: float, matched: list<string>}}>
     */
    public function from(Memory $memory): array
    {
        $limit = config('donna.context.sources');

        $named = collect([
            ...$memory->people->map(fn (RelatedPerson $related): array => [
                'type' => 'person',
                'label' => $related->person->name.($related->person->relationship !== null ? " — {$related->person->relationship}" : ''),
                'why' => ['matched' => $related->why],
            ]),
            ...$memory->topics->map(fn (RelatedTopic $related): array => [
                'type' => 'topic',
                'label' => $related->topic->name,
                'why' => ['matched' => $related->why],
            ]),
        ]);

        $scored = collect([
            ...$memory->facts->map(fn (RelatedFact $related): array => [
                'score' => $related->score,
                'type' => 'fact',
                'label' => $related->fact->statement.' · '.$this->date($related->fact->created_at, $memory->now),
                'why' => $this->why($related->score, $related->why),
            ]),
            ...$memory->exchanges->map(fn (RelatedExchange $related): array => [
                'score' => $related->score,
                'type' => 'message',
                'label' => 'You, '.$this->date($related->message->created_at, $memory->now)
                    .' — "'.Str::limit(Str::before(trim($related->message->body), "\n"), 100).'"',
                'why' => $this->why($related->score, $related->why),
            ]),
            ...$memory->chunks->map(fn (RelatedChunk $related): array => [
                'score' => $related->score,
                'type' => 'file',
                'label' => $related->chunk->file->name.(filled($related->chunk->heading_path) ? " › {$related->chunk->heading_path}" : ''),
                'file_id' => $related->chunk->file_id,
                'why' => $this->why($related->score, $related->why),
            ]),
            ...$memory->sources->map(fn (RelatedSource $related): array => array_filter([
                'score' => $related->score,
                'type' => 'repo',
                'label' => $related->label(),
                'url' => $related->url(),
                'open' => $related->opens(),
                'why' => $this->why($related->score, $related->why),
            ], fn (mixed $value): bool => $value !== null)),
        ])
            ->sortByDesc('score')
            ->take($limit - min($named->count(), config('donna.context.sources_named')))
            ->map(fn (array $source): array => Arr::except($source, 'score'));

        return [...$scored->values(), ...$named->take($limit - $scored->count())];
    }

    /**
     * @param  list<string>  $matched
     * @return array{score: float, matched: list<string>}
     */
    private function why(float $score, array $matched): array
    {
        return ['score' => round($score, 4), 'matched' => $matched];
    }

    /**
     * A date in Josh's timezone, with the year only when it isn't this one.
     */
    private function date(CarbonInterface $moment, CarbonInterface $now): string
    {
        $local = $moment->copy()->timezone(config('donna.timezone'));

        return $local->format($local->year === $now->year ? 'M j' : 'M j, Y');
    }
}
