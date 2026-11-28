<?php

namespace App\Integrations\GitHub;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * The one place that talks to GitHub's API. Read-only: every call is a GET,
 * apart from trading for a token and GraphQL queries, which are POSTs that
 * change nothing.
 *
 * It watches the rate limit as it goes and stops before the allowance runs
 * out, by throwing RateLimited; the job that was asking picks up again after
 * the reset.
 */
class GitHub
{
    public function __construct(private Tokens $tokens) {}

    /**
     * The App itself, to check that the saved ID and key are right.
     *
     * @param  string|null  $appId  Given, with the key, to check credentials that aren't saved yet.
     * @return array<string, mixed>
     */
    public function app(?string $appId = null, ?string $privateKey = null): array
    {
        return $this->tokens->asApp($appId, $privateKey)->get('/app')->throw()->json();
    }

    /**
     * Every account the App is installed on.
     *
     * @return list<array<string, mixed>>
     */
    public function installations(): array
    {
        return iterator_to_array($this->pages($this->tokens->asApp(...), '/app/installations', ['per_page' => 100]), false);
    }

    /**
     * GET one thing.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(int $installationId, string $path, array $query = []): array
    {
        return $this->send($installationId, fn (PendingRequest $request): Response => $request->get($path, $query))->json() ?? [];
    }

    /**
     * GET one thing that may not exist any more. Null when GitHub says 404.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    public function find(int $installationId, string $path, array $query = []): ?array
    {
        $response = $this->send($installationId, fn (PendingRequest $request): Response => $request->get($path, $query), missingIsFine: true);

        return $response->notFound() || $response->status() === 409 ? null : ($response->json() ?? []);
    }

    /**
     * GET a list, following GitHub's "next" links to the end. Yields items
     * as they come, so a long list is never held whole.
     *
     * @param  array<string, mixed>  $query
     * @param  string|null  $key  Where the items are, when the list is wrapped ("repositories", "check_runs").
     * @return Generator<int, array<string, mixed>>
     */
    public function list(int $installationId, string $path, array $query = [], ?string $key = null): Generator
    {
        $response = $this->send($installationId, fn (PendingRequest $request): Response => $request->get($path, ['per_page' => 100, ...$query]));

        while (true) {
            yield from $key === null ? $response->json() : ($response->json($key) ?? []);

            $next = $this->nextLink($response);

            if ($next === null) {
                return;
            }

            // The next link carries its own query. Passing one, even an empty one, would replace it,
            // and the same first page would come back for ever.
            $response = $this->send($installationId, fn (PendingRequest $request): Response => $request->get($next));
        }
    }

    /**
     * Run a GraphQL query. Only for what REST doesn't offer: the issues a
     * pull request closes.
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function graphql(int $installationId, string $query, array $variables = []): array
    {
        $response = $this->send($installationId, fn (PendingRequest $request): Response => $request->post('/graphql', [
            'query' => $query,
            'variables' => (object) $variables,
        ]));

        if (filled($response->json('errors'))) {
            throw new RuntimeException('GitHub GraphQL: '.($response->json('errors.0.message') ?? 'query failed'));
        }

        return $response->json('data') ?? [];
    }

    /**
     * Send one request as an installation, minding the rate limit.
     *
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(int $installationId, callable $call, bool $missingIsFine = false): Response
    {
        $this->waitIfSpent($installationId);

        // Twice more on a dropped connection or a 5xx; nothing here changes anything on GitHub.
        $request = Tokens::request()
            ->withToken($this->tokens->forInstallation($installationId))
            ->retry(3, 500, fn ($exception, PendingRequest $request): bool => ! $exception instanceof RequestException
                || $exception->response->serverError(), throw: false);

        $response = $call($request);

        $this->noteAllowance($installationId, $response);

        if ($response->status() === 401) {
            $this->tokens->forget($installationId);
        }

        if ($missingIsFine && ($response->notFound() || $response->status() === 409)) {
            return $response;
        }

        return $response->throw();
    }

    /**
     * Remember when the allowance is nearly gone, and stop on a response
     * that says it already is.
     */
    private function noteAllowance(int $installationId, Response $response): void
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        $reset = $response->header('X-RateLimit-Reset');
        $retryAfter = $response->header('Retry-After');

        $refused = in_array($response->status(), [403, 429], true) && ($remaining === '0' || $retryAfter !== '');

        if ($refused || ($remaining !== '' && (int) $remaining <= config('donna.github.rate_limit_floor'))) {
            $until = match (true) {
                $retryAfter !== '' => CarbonImmutable::now()->addSeconds((int) $retryAfter),
                $reset !== '' => CarbonImmutable::createFromTimestamp((int) $reset),
                default => CarbonImmutable::now()->addMinutes(5),
            };

            Cache::put($this->limitKey($installationId), $until->getTimestamp(), $until);

            if ($refused) {
                throw new RateLimited($until);
            }
        }
    }

    private function waitIfSpent(int $installationId): void
    {
        $until = Cache::get($this->limitKey($installationId));

        if (is_int($until) && $until > now()->getTimestamp()) {
            throw new RateLimited(CarbonImmutable::createFromTimestamp($until));
        }
    }

    private function limitKey(int $installationId): string
    {
        return "github:rate-limit:{$installationId}";
    }

    /**
     * Pages of an endpoint that is asked as the App, not as an installation.
     *
     * @param  callable(): PendingRequest  $as
     * @param  array<string, mixed>  $query
     * @return Generator<int, array<string, mixed>>
     */
    private function pages(callable $as, string $path, array $query): Generator
    {
        $response = $as()->get($path, $query)->throw();

        while (true) {
            yield from $response->json();

            $next = $this->nextLink($response);

            if ($next === null) {
                return;
            }

            $response = $as()->get($next)->throw();
        }
    }

    /**
     * The address of the next page, from the Link header.
     */
    private function nextLink(Response $response): ?string
    {
        return preg_match('/<([^>]+)>;\s*rel="next"/', $response->header('Link'), $match) === 1 ? $match[1] : null;
    }
}
