<?php

namespace App\Enums;

use App\Catalog\Models;
use App\Models\AiModel;

/**
 * The jobs Donna gives a chat model, each with its own model, margin and
 * floor. They are the kinds 6.2 scores and the purposes costs are recorded
 * under, so a score, a cost and a setting all talk about the same thing.
 * The list grows only when a real job needs a measurement.
 */
enum Capability: string
{
    case Reply = 'reply';
    case Tagging = 'tagging';
    case Extraction = 'extraction';

    /**
     * The job in one sentence, for the call that proposes where a new model fits.
     */
    public function description(): string
    {
        return match ($this) {
            self::Reply => "Writing Donna's replies to Josh in her own voice, with tools, memory and pushback, where quality is what he notices most.",
            self::Tagging => 'Labelling each exchange with the one to three topics it is about, reusing existing topics: short, frequent and cheap.',
            self::Extraction => 'Reading a whole day of conversation once a night and pulling out the facts, people and changes worth keeping, as structured output.',
        };
    }

    /**
     * The model Donna uses for it now, from the catalog.
     */
    public function model(): AiModel
    {
        return app(Models::class)->for($this);
    }

    public function evalKind(): EvalKind
    {
        return EvalKind::from($this->value);
    }

    /**
     * The `config/donna.php` models entry that holds its other settings (effort, tokens, timeouts).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return config("donna.models.{$this->value}");
    }
}
