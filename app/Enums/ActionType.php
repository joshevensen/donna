<?php

namespace App\Enums;

/**
 * Every kind of thing Donna can change. A list in code, not a table:
 * nothing about a type changes at runtime, and it makes "every tool is
 * classified" something a test can check.
 */
enum ActionType: string
{
    case MemoryRemember = 'memory.remember';
    case MemoryCorrect = 'memory.correct';
    case MemoryForget = 'memory.forget';
    case PersonSave = 'person.save';
    case ProjectPropose = 'project.propose';
    case ProjectUpdate = 'project.update';
    case InterviewUpdate = 'interview.update';
    case CharacterPropose = 'character.propose';
    case CharacterDecide = 'character.decide';
    case ReplyFlag = 'reply.flag';
    case RepositoryLink = 'repository.link';
    case FileCreate = 'file.create';
    case FileEdit = 'file.edit';
    case FileRename = 'file.rename';
    case FileKeep = 'file.keep';
    case FileLink = 'file.link';
    case FileDelete = 'file.delete';
    case FileRestore = 'file.restore';
    case FileRevert = 'file.revert';
    case GitHubComment = 'github.comment';
    /** Retired in Phase 6: new work is a Code Task. Kept so old log rows still read. */
    case GitHubIssueCreate = 'github.issue.create';
    /** Retired in Phase 6, with Orc's labels. Kept so old log rows still read. */
    case GitHubLabel = 'github.label';
    case CodeTaskCreate = 'code_task.create';
    case CodeTaskUpdate = 'code_task.update';
    case CodeTaskReady = 'code_task.ready';
    case CodeTaskGo = 'code_task.go';
    case CodeTaskStop = 'code_task.stop';
    case CodeTaskStatus = 'code_task.status';
    case TrustGrant = 'trust.grant';
    case TrustRevoke = 'trust.revoke';
    /** Josh's verdict on a candidate, or his pick on a blind pair. */
    case EvalReview = 'eval.review';
    /** A case he wrote, or one he retired. */
    case EvalCase = 'eval.case';
    /** A comparison run he asked for: it spends his money. */
    case EvalRun = 'eval.run';
    /** Leaving eval mode. */
    case EvalMode = 'eval.mode';
    /** A model's price, on Josh's word. */
    case ModelPrice = 'model.price';
    /** Whether a model may be tried for a capability, on Josh's word. */
    case ModelFit = 'model.fit';
    /** Which model a capability runs on: on Josh's word, or a switch Donna suggests, which always waits for his tap. */
    case ModelSet = 'model.set';
    /** A capability's margin or floor, on Josh's word. */
    case CapabilitySet = 'capability.set';

    public function tier(): ActionTier
    {
        return match ($this) {
            // On Josh's word, unless the reply read text from outside: then his tap.
            // Josh's word on the queue: never offered for trust.
            // Which model she runs on is a change to how she works: his word, never trust.
            self::MemoryForget, self::CharacterDecide, self::CodeTaskReady, self::CodeTaskGo, self::CodeTaskStop, self::ModelSet => ActionTier::Permanent,
            self::GitHubComment, self::GitHubIssueCreate, self::GitHubLabel => ActionTier::External,
            self::TrustGrant, self::TrustRevoke => ActionTier::Trust,
            self::EvalRun => ActionTier::Spending,
            default => ActionTier::Internal,
        };
    }

    /**
     * Whether Donna may offer to stop asking for this after enough
     * approvals. Trust itself and permanent deletion never are.
     */
    public function canBeOffered(): bool
    {
        return $this->tier() === ActionTier::External;
    }

    /**
     * Whether trust can ever apply to this in a public repo. Her own words
     * posted where anyone can read them always wait for a tap; a label
     * carries no words of hers.
     */
    public function canBeTrustedInPublic(): bool
    {
        return $this === self::GitHubLabel;
    }

    /**
     * The kinds trust can be earned for, by the word Josh and Donna use for each.
     *
     * @return array<string, self>
     */
    public static function trustable(): array
    {
        return ['comment' => self::GitHubComment];
    }

    /**
     * What doing it is called, to finish "stop asking before …" or "ask before …".
     */
    public function doing(): string
    {
        return match ($this) {
            self::GitHubComment => 'commenting',
            self::GitHubIssueCreate => 'filing issues',
            self::GitHubLabel => 'changing labels',
            default => $this->value,
        };
    }

    /**
     * What ten of them are called: "your last ten comments".
     */
    public function plural(): string
    {
        return match ($this) {
            self::GitHubComment => 'comments',
            self::GitHubIssueCreate => 'new issues',
            self::GitHubLabel => 'label changes',
            default => $this->value,
        };
    }
}
