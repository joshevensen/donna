<?php

namespace App\Integrations\GitHub\Writes;

use App\Actions\ActionFailed;
use App\Actions\ActionUnclear;
use App\Actions\Contracts\Executor;
use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Importer;
use App\Integrations\GitHub\RateLimited;
use App\Models\Action;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Throwable;

/**
 * What Donna's writes to GitHub have in common: where a call goes, and how
 * GitHub's answer is put into plain words. Each write is sent once. When it
 * fails, nothing is thrown at Josh: the reason is kept short for the card.
 *
 * GitHub's answer to a write goes through the same importer the sync uses,
 * so her own copy is right straight away, without waiting for the webhook.
 */
abstract class Writer implements Executor
{
    public function __construct(
        protected GitHub $github,
        protected Importer $importer,
        protected Access $access,
    ) {}

    public function unknown(): string
    {
        return 'Unknown whether it was posted: check GitHub. I won\'t send it again.';
    }

    /**
     * Send one write for a repo and return what GitHub answered, or say
     * plainly why it didn't happen.
     *
     * @param  array<string, mixed>  $body
     * @param  list<int>  $fine  Statuses that aren't a failure for this call, besides 2xx.
     *
     * @throws ActionFailed
     */
    protected function send(Repository $repository, string $method, string $path, array $body = [], array $fine = []): Response
    {
        $installation = $this->access->installation($repository);

        // Everything that can go wrong before the request leaves is known to have sent nothing.
        try {
            $this->github->readyToWrite($installation);
        } catch (RateLimited $limited) {
            throw new ActionFailed('GitHub is rate-limiting Donna until '.$limited->until->timezone(config('donna.timezone'))->format('g:i A').'. Nothing was sent; ask me again after that.');
        } catch (Throwable) {
            throw new ActionFailed("I couldn't sign in to GitHub just now. Nothing was sent; ask me again in a moment.");
        }

        $response = $this->github->write($installation, $method, $this->path($repository).$path, $body);

        if ($response->successful() || in_array($response->status(), $fine, true)) {
            return $response;
        }

        $said = Str::limit(Str::squish((string) ($response->json('message') ?? '')), 200);
        $details = collect($response->json('errors') ?? [])
            ->map(fn (mixed $error): string => is_array($error) ? (string) ($error['message'] ?? implode(' ', array_filter([$error['field'] ?? null, $error['code'] ?? null]))) : (string) $error)
            ->filter()
            ->implode('; ');

        if ($response->status() === 403 && str_contains(strtolower($said), 'not accessible by integration')) {
            // The token may predate the permissions being accepted: the next try gets a fresh one.
            $this->github->forgetToken($installation);

            throw new ActionFailed($this->access->notAllowed($repository->owner));
        }

        throw match (true) {
            $response->redirect() => new ActionFailed('GitHub says that repo has moved or been renamed. Nothing was sent; ask me again once my copy has caught up.'),
            $response->status() === 403 => new ActionFailed("GitHub refused it: {$said}"),
            in_array($response->status(), [404, 410], true) => new ActionFailed('It no longer exists on GitHub.'),
            $response->status() === 422 => new ActionFailed('GitHub refused it: '.Str::limit(trim("{$said}. {$details}", '. '), 250).'.'),
            // GitHub answered, but not with a yes or a no: it may have gone through.
            default => new ActionUnclear("GitHub answered with a {$response->status()}, so I don't know whether it went through: check GitHub. I won't send it again."),
        };
    }

    /**
     * The repo's address in the API, as it is named now.
     */
    protected function path(Repository $repository): string
    {
        return '/repos/'.rawurlencode($repository->owner).'/'.rawurlencode($repository->name);
    }

    /**
     * The issue or pull request an action is about, as Donna has it synced.
     * Null when it is gone: deleted on GitHub, or moved out of this repo.
     */
    protected function target(Action $action): Issue|PullRequest|null
    {
        $target = $action->payload['target'] ?? null;

        $row = match ($target['type'] ?? null) {
            'issue' => Issue::query()->present()->find($target['id']),
            'pull_request' => PullRequest::query()->find($target['id']),
            default => null,
        };

        return $row !== null && $row->repository_id === $action->repository_id && $row->number === $action->payload['number'] ? $row : null;
    }

    /**
     * Why an action on an issue or pull request can't run any more, or null when it can.
     */
    protected function gone(Action $action): ?string
    {
        if ($action->repository === null) {
            return 'That repo is no longer one I can see.';
        }

        return $this->access->refusal($action->repository)
            ?? ($this->target($action) === null ? "#{$action->payload['number']} no longer exists on GitHub." : null);
    }
}
