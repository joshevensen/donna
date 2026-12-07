<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Enums\ActionType;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Evals\Freezer;
use App\Models\EvalCase;
use App\Models\Message;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class FlagReply implements Classified, Tool
{
    public function __construct(private Message $message, private Actions $actions, private Freezer $freezer) {}

    public static function changes(): array
    {
        return [ActionType::ReplyFlag];
    }

    public function name(): string
    {
        return 'flag_reply';
    }

    public function description(): string
    {
        return 'Flag your previous reply, the one before this message, as a good or a bad example for the eval set: it becomes a case replayed in every eval run. '
            .'Only when Josh says to flag it, or clearly says a reply was good or bad as an example. '
            .'Put what he said about why in the note.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'rating' => ['required', Rule::in([EvalVerdict::Good->value, EvalVerdict::Bad->value])],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        $reply = Message::query()
            ->where('author', MessageAuthor::Donna)
            ->where('status', MessageStatus::Complete)
            ->where('id', '<', $this->message->id)
            ->latest('id')
            ->first();

        if ($reply === null) {
            return 'There is no earlier reply of yours to flag.';
        }

        return $this->actions->once(ActionType::ReplyFlag, ['flag_reply', $reply->id, $input], function () use ($reply, $input): Change {
            // Into the set at once, as he judged it, with the request it was made from.
            $case = EvalCase::query()->firstOrNew(['kind' => EvalKind::Reply, 'message_id' => $reply->id]);

            $case->fill([
                ...($case->requests === null ? $this->freezer->reply($reply) : []),
                'status' => EvalCaseStatus::Active,
                'signal' => $case->exists ? $case->signal : EvalSignal::Flagged,
                'verdict' => $input['rating'],
                'note' => $input['note'] ?? null,
                'reviewed_at' => now(),
            ])->save();

            return new Change(
                message: "Flagged your reply #{$reply->id} as a {$input['rating']} example.",
                summary: "Flagged reply #{$reply->id} as a {$input['rating']} example",
                payload: ['flagged_message_id' => $reply->id, 'eval_case_id' => $case->id, 'rating' => $input['rating']],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rating' => $schema->string()->enum(['good', 'bad'])->description('Whether the reply was a good or a bad example.')->required(),
            'note' => $schema->string()->description("Why, in Josh's words. Leave out when he gave no reason."),
        ];
    }
}
