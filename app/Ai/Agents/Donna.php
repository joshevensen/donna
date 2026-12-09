<?php

namespace App\Ai\Agents;

use App\Ai\Bundles\CodeTaskBundle;
use App\Ai\Bundles\GitHubBundle;
use App\Ai\Bundles\ModelBundle;
use App\Ai\Contracts\TracksCost;
use App\Ai\DiscussionMode;
use App\Ai\EvalMode;
use App\Ai\Middleware\AnswerOnFinalStep;
use App\Ai\Tools\ActionLog;
use App\Ai\Tools\AppAction;
use App\Ai\Tools\CorrectFact;
use App\Ai\Tools\CostReport;
use App\Ai\Tools\CreateFile;
use App\Ai\Tools\DecideCharacterChange;
use App\Ai\Tools\DeleteFile;
use App\Ai\Tools\EditFile;
use App\Ai\Tools\EvalAdd;
use App\Ai\Tools\EvalLeave;
use App\Ai\Tools\EvalNext;
use App\Ai\Tools\EvalPairNext;
use App\Ai\Tools\EvalRecord;
use App\Ai\Tools\EvalReport;
use App\Ai\Tools\EvalRetire;
use App\Ai\Tools\EvalRun;
use App\Ai\Tools\FlagReply;
use App\Ai\Tools\ForgetFact;
use App\Ai\Tools\KeepFile;
use App\Ai\Tools\LinkFile;
use App\Ai\Tools\ListFiles;
use App\Ai\Tools\ProposeCharacterChange;
use App\Ai\Tools\ProposeProject;
use App\Ai\Tools\QueryCsv;
use App\Ai\Tools\ReadFile;
use App\Ai\Tools\Recall;
use App\Ai\Tools\Remember;
use App\Ai\Tools\RenameFile;
use App\Ai\Tools\RestoreFile;
use App\Ai\Tools\RevertFile;
use App\Ai\Tools\SavePerson;
use App\Ai\Tools\UpdateInterview;
use App\Ai\Tools\UpdateProject;
use App\Ai\Tools\ViewFile;
use App\Ai\Tools\WhatIKnow;
use App\Enums\Capability;
use App\Enums\CostPurpose;
use App\Files\Looks;
use App\Memory\Context\ReplyContext;
use App\Models\Message;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;

/**
 * Donna, replying to one message of Josh's with the context rebuilt for it.
 */
class Donna implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools, TracksCost
{
    use Promptable;

    /**
     * @param  Message  $message  The message of Josh's being answered.
     * @param  Message  $reply  The reply being written.
     * @param  Looks  $looks  The files she asks to be shown while writing it.
     */
    public function __construct(
        public ReplyContext $context,
        public Message $message,
        public Message $reply,
        public Looks $looks = new Looks,
    ) {}

    public function instructions(): string
    {
        return implode("\n\n", array_filter([$this->context->character, $this->context->profile, ...$this->modes()]));
    }

    /**
     * The recent conversation, verbatim.
     */
    public function messages(): iterable
    {
        return $this->context->turns;
    }

    /**
     * Everything Donna can do mid-reply. Each tool's work is plain code.
     *
     * Her core tools are always sent. An integration's tools come as a
     * bundle and are deferred: the model is told they can be searched for,
     * and a tool's definition is only loaded when it looks for it. Tool
     * definitions are most of her input tokens, and most messages have
     * nothing to do with GitHub.
     */
    public function tools(): iterable
    {
        $about = ['message' => $this->message];
        $writing = ['reply' => $this->reply];

        // One search covers every bundle: the API allows a single tool search per request.
        $bundled = [...GitHubBundle::tools(), ...CodeTaskBundle::tools($this->reply), ...ModelBundle::tools()];

        $tools = [
            resolve(Remember::class, $about),
            resolve(Recall::class, $about),
            resolve(WhatIKnow::class),
            resolve(CorrectFact::class, $about),
            resolve(ForgetFact::class),
            resolve(FlagReply::class, $about),
            resolve(SavePerson::class),
            resolve(ProposeProject::class),
            resolve(UpdateProject::class),
            resolve(ProposeCharacterChange::class, $about),
            resolve(DecideCharacterChange::class, $about),
            resolve(UpdateInterview::class),
            resolve(CostReport::class),
            resolve(ActionLog::class),
            resolve(AppAction::class, $writing),
            resolve(CreateFile::class, $writing),
            resolve(ReadFile::class),
            resolve(EditFile::class, $writing),
            resolve(QueryCsv::class),
            resolve(RenameFile::class, $writing),
            resolve(KeepFile::class, $writing),
            resolve(LinkFile::class, $about),
            resolve(DeleteFile::class, $writing),
            resolve(RestoreFile::class, $writing),
            resolve(RevertFile::class, $writing),
            resolve(ListFiles::class, $writing),
            resolve(ViewFile::class, ['looks' => $this->looks]),
            (new WebSearch)->max(config('donna.web_search.max_uses')),
            (new WebFetch)->max(config('donna.web_fetch.max_uses'))
                ->withProviderOptions(['max_content_tokens' => config('donna.web_fetch.max_content_tokens')]),
            ...($bundled === [] ? [] : [new ToolSearch($bundled)]),
        ];

        if ($this->evaluating()) {
            return $this->evalTools($tools);
        }

        return $this->discussing() ? $this->withoutChangingTools($tools) : $tools;
    }

    /**
     * Eval mode: the tools that only read, and the eval tools, which are
     * given only here. No bundle and no provider tool: she can't call what
     * she isn't given.
     *
     * @param  list<object>  $tools
     * @return list<object>
     */
    private function evalTools(array $tools): array
    {
        return [
            ...array_values(array_filter($tools, EvalMode::allows(...))),
            resolve(EvalNext::class),
            resolve(EvalPairNext::class),
            resolve(EvalRecord::class),
            resolve(EvalAdd::class),
            resolve(EvalRetire::class),
            resolve(EvalReport::class),
            resolve(EvalRun::class),
            resolve(EvalLeave::class),
        ];
    }

    private function evaluating(): bool
    {
        return EvalMode::isOn($this->reply);
    }

    /**
     * Discussion mode: the tools that change a file or reach outside her are
     * left out, deferred bundles included, so she can't call what she isn't given.
     *
     * @param  list<object>  $tools
     * @return list<object>
     */
    private function withoutChangingTools(array $tools): array
    {
        return collect($tools)
            ->filter(DiscussionMode::allows(...))
            ->map(fn (object $tool): ?object => $tool instanceof ToolSearch ? $this->withoutChangingBundle($tool) : $tool)
            ->filter()
            ->values()
            ->all();
    }

    private function withoutChangingBundle(ToolSearch $search): ?ToolSearch
    {
        $allowed = array_values(array_filter($search->tools, DiscussionMode::allows(...)));

        return $allowed === [] ? null : new ToolSearch($allowed);
    }

    private function discussing(): bool
    {
        return DiscussionMode::isOn($this->reply);
    }

    /**
     * The lines for the modes the reply was started in, which change between
     * messages and so come after the cached blocks.
     *
     * @return list<string>
     */
    private function modes(): array
    {
        return array_values(array_filter([
            $this->discussing() ? DiscussionMode::INSTRUCTION : null,
            $this->evaluating() ? EvalMode::INSTRUCTION : null,
        ]));
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new AnswerOnFinalStep];
    }

    /**
     * On Anthropic the system prompt goes out as two cached blocks, stable
     * first: who Donna is, then who Josh is. Everything that changes per
     * message comes after both breakpoints.
     */
    public function providerOptions(Lab|string $provider): array
    {
        if ($provider !== Lab::Anthropic) {
            return [];
        }

        $cache = array_filter(['type' => 'ephemeral', 'ttl' => config('donna.models.reply.cache_ttl') === '1h' ? '1h' : null]);

        return [
            'system' => [
                ['type' => 'text', 'text' => $this->context->character, 'cache_control' => $cache],
                ['type' => 'text', 'text' => $this->context->profile, 'cache_control' => $cache],
                // After both breakpoints: the mode changes between messages, the two blocks above don't.
                ...array_map(fn (string $mode): array => ['type' => 'text', 'text' => $mode], $this->modes()),
            ],
            'output_config' => ['effort' => config('donna.models.reply.effort')],
            // Lets Anthropic retry a declined request on another model before it reaches Josh.
            ...(config('donna.models.reply.refusal_fallback') ? ['fallbacks' => 'default'] : []),
        ];
    }

    public function provider(): string
    {
        return Capability::Reply->model()->provider;
    }

    /**
     * The catalog's model for replies, read once for the whole reply.
     */
    public function model(): string
    {
        return Capability::Reply->model()->model_id;
    }

    public function maxSteps(): int
    {
        return config('donna.models.reply.max_steps');
    }

    public function maxTokens(): int
    {
        return config('donna.models.reply.max_tokens');
    }

    public function timeout(): int
    {
        return config('donna.models.reply.timeout');
    }

    public function costPurpose(): CostPurpose
    {
        return CostPurpose::Reply;
    }

    public function costTrigger(): Message
    {
        return $this->message;
    }
}
