<?php

namespace App\Catalog;

use App\Code\Tasks\CodeTasks;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CodeTaskNoteKind;
use App\Models\AiModel;
use App\Models\CapabilitySetting;
use App\Models\Person;
use App\Notifications\ModelLeaving;

/**
 * Tells Josh, once, that a model Donna uses is deprecated or retired: a
 * note for her next reply and a push, with the date when Anthropic gave
 * one. It changes nothing. Until he picks a replacement, the switch rule
 * treats the model as below its floor, so the next scores propose one.
 */
class Leaving
{
    public function __construct(private CodeTasks $tasks) {}

    public function tell(AiModel $model): void
    {
        $uses = CapabilitySetting::query()->where('ai_model_id', $model->id)->get()
            ->map(fn (CapabilitySetting $setting): string => $setting->capability->value)
            ->all();

        if ($uses === []) {
            return;
        }

        $when = $model->retires_at === null
            ? 'Anthropic gave no retirement date; Josh can tell Donna the date if he knows it'
            : ($model->status === AiModelStatus::Retired ? 'it was retired on ' : 'it retires on ').$model->retires_at->timezone(config('donna.timezone'))->format('F j, Y');

        $this->tasks->note(null, CodeTaskNoteKind::ModelLeaving, sprintf(
            '%s, the model Donna uses for %s, is now %s by Anthropic: %s. %s Nothing has changed: Josh decides what replaces it (for example, "use Sonnet 5.5 for %s"). '
            .'Until he does, the next eval scores will propose the cheapest model that clears the floor.',
            $model->name(),
            implode(' and ', $uses),
            $model->status->value,
            $when,
            $model->status === AiModelStatus::Retired ? 'Calls to it fail from now on.' : 'It still works until then.',
            $uses[0],
        ));

        $model->update(['leaving_noted_at' => now()]);

        $user = Person::josh()->user;

        rescue(fn () => $user?->notify(new ModelLeaving($model, $uses)));
    }

    /**
     * The capabilities whose current model is leaving.
     *
     * @return list<Capability>
     */
    public static function affected(): array
    {
        return CapabilitySetting::query()->with('model')->get()
            ->filter(fn (CapabilitySetting $setting): bool => $setting->model->status->isLeaving())
            ->map(fn (CapabilitySetting $setting): Capability => $setting->capability)
            ->values()
            ->all();
    }
}
