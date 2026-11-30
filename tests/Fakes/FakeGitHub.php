<?php

namespace Tests\Fakes;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * GitHub's API, answered from tests/Fixtures/github. It serves one account
 * (joshevensen) with a repo that has everything in it (fibermade-app) and
 * others that are empty. A test changes what an address answers with
 * `respond()`, and reads back what was asked with `requested()`.
 *
 * An address nothing answers is a 404, so a request the code shouldn't make shows up.
 */
class FakeGitHub
{
    private const string APP = '/repos/joshevensen/fibermade-app';

    /**
     * @var list<array{0: string, 1: array<mixed>|Closure, 2: int, 3: array<string, string>}>
     */
    private array $routes = [];

    /**
     * @var list<Request>
     */
    private array $requests = [];

    public function __construct()
    {
        // Everything a repo with nothing in it answers.
        $this->respond('/repos/*/*/milestones', []);
        $this->respond('/repos/*/*/issues', []);
        $this->respond('/repos/*/*/pulls', []);
        $this->respond('/repos/*/*/issues/comments', []);
        $this->respond('/repos/*/*/pulls/comments', []);
        $this->respond('/repos/*/*/pulls/*/reviews', []);
        $this->respond('/repos/*/*/commits/*/check-runs', ['total_count' => 0, 'check_runs' => []]);
        $this->respond('/repos/*/*/commits/*/statuses', []);
        $this->respond('/repos/*/*/git/trees/*', ['sha' => 'empty', 'tree' => [], 'truncated' => false]);
        $this->respond('/graphql', ['data' => ['repository' => ['pullRequests' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => []], 'pullRequest' => ['closingIssuesReferences' => ['nodes' => []]]]]]);

        $this->respond('/app', ['id' => 424242, 'slug' => 'donna-for-josh', 'name' => 'Donna for Josh']);
        $this->respond('/app/installations', self::fixture('installations'));
        $this->respond('/app/installations/*/access_tokens', fn (): array => ['token' => 'ghs_installation_token', 'expires_at' => now()->addHour()->toIso8601ZuluString()], 201);
        $this->respond('/installation/repositories', self::fixture('installation-repositories'));

        $this->respond(self::APP.'/milestones', self::fixture('milestones'));
        $this->respond(self::APP.'/issues', self::fixture('issues'));
        $this->respond(self::APP.'/pulls', self::fixture('pulls'));
        $this->respond(self::APP.'/pulls/48', self::fixture('pull-48'));
        $this->respond(self::APP.'/issues/comments', self::fixture('issue-comments'));
        $this->respond(self::APP.'/pulls/comments', self::fixture('review-comments'));
        $this->respond(self::APP.'/pulls/51/reviews', self::fixture('reviews-51'));
        $this->respond(self::APP.'/pulls/51/reviews/9201', self::fixture('review-9201'));
        $this->respond(self::APP.'/commits/3f9c2a1b6d7e8f90123456789abcdef012345678/check-runs', self::fixture('check-runs-48'));
        $this->respond(self::APP.'/commits/3f9c2a1b6d7e8f90123456789abcdef012345678/statuses', self::fixture('statuses-48'));
        $this->respond(self::APP.'/commits/aa11bb22cc33dd44ee55ff6677889900aabbccdd/check-runs', self::fixture('check-runs-51'));
        $this->respond(self::APP.'/check-runs/7001', self::fixture('check-run-7001'));
        $this->respond(self::APP.'/git/trees/main', self::fixture('tree'));
        $this->respond(self::APP.'/git/blobs/b10b000000000000000000000000000000000001', self::fixture('blob-README'));
        $this->respond(self::APP.'/git/blobs/b10b000000000000000000000000000000000002', self::fixture('blob-docs-launch'));
        $this->respond(self::APP.'/git/blobs/b10b000000000000000000000000000000000003', self::fixture('blob-orc-decisions-resolved'));

        // Which issues each pull request closes: the one GraphQL read.
        $this->respond('/graphql', function (Request $request): array {
            $variables = (array) ($request->data()['variables'] ?? []);

            if (($variables['name'] ?? null) !== 'fibermade-app') {
                return ['data' => ['repository' => ['pullRequests' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => []], 'pullRequest' => ['closingIssuesReferences' => ['nodes' => []]]]]];
            }

            $all = self::fixture('graphql-pull-requests');

            if (! isset($variables['number'])) {
                return $all;
            }

            $node = collect($all['data']['repository']['pullRequests']['nodes'])->firstWhere('number', $variables['number']);

            return ['data' => ['repository' => ['pullRequest' => ['closingIssuesReferences' => $node['closingIssuesReferences'] ?? ['nodes' => []]]]]];
        });

        Http::fake(['api.github.com/*' => fn (Request $request): PromiseInterface => $this->answer($request)]);
    }

    /**
     * A file from tests/Fixtures/github, decoded.
     *
     * @return array<mixed>
     */
    public static function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__."/../Fixtures/github/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Answer an address (a path, `*` matching any run of characters) with
     * JSON. The newest answer for a path wins. A closure is given the
     * request, and may return a whole response when it needs its own
     * headers (a `Link` to the next page).
     *
     * @param  array<mixed>|Closure(Request): (array<mixed>|PromiseInterface)  $json
     * @param  array<string, string>  $headers
     */
    public function respond(string $path, array|Closure $json, int $status = 200, array $headers = []): static
    {
        array_unshift($this->routes, [$path, $json, $status, $headers]);

        return $this;
    }

    /**
     * Accept writes to fibermade-app the way GitHub does: a comment or an
     * issue comes back as GitHub would store it, and a label change comes
     * back as the label list. The labels named exist in the repo.
     *
     * @param  list<string>  $labels  The labels the repo has.
     */
    public function acceptsWrites(array $labels = []): static
    {
        $bot = ['login' => 'donna-for-josh[bot]', 'id' => 990001, 'type' => 'Bot'];
        $now = fn (): string => now()->utc()->toIso8601ZuluString();

        $this->respond(self::APP.'/issues/*/comments', fn (Request $request): array => [
            'id' => 9900 + count($this->written()),
            'html_url' => 'https://github.com/joshevensen/fibermade-app/issues/'.basename(dirname(parse_url($request->url(), PHP_URL_PATH))).'#issuecomment-99',
            'user' => $bot,
            'body' => $request['body'],
            'created_at' => $now(),
            'updated_at' => $now(),
        ], 201);

        $issue = fn (array $with = []): array => [...self::fixture('issue-42'), 'updated_at' => $now(), ...$with];

        $this->respond(self::APP.'/issues', fn (Request $request): array => $request->method() === 'GET' ? [] : $issue([
            'id' => 5500077,
            'number' => 77,
            'html_url' => 'https://github.com/joshevensen/fibermade-app/issues/77',
            'title' => $request['title'],
            'body' => $request['body'],
            'user' => $bot,
            'labels' => [],
            'milestone' => null,
            'created_at' => $now(),
        ]), 201);

        foreach ($labels as $label) {
            $this->respond(self::APP.'/labels/'.rawurlencode($label), ['id' => crc32($label), 'name' => $label, 'color' => 'ededed']);
        }

        // The issue as it is after whatever label changes were sent.
        $onIssue = function (): array {
            $have = ['migration'];

            foreach ($this->written() as [$method, $path, $body]) {
                if ($method === 'POST' && str_ends_with($path, '/issues/42/labels')) {
                    $have = [...$have, ...$body['labels']];
                }

                if ($method === 'DELETE' && str_contains($path, '/issues/42/labels/')) {
                    $have = array_diff($have, [rawurldecode(basename($path))]);
                }
            }

            return array_map(fn (string $name): array => ['id' => crc32($name), 'name' => $name], array_values(array_unique($have)));
        };

        $this->respond(self::APP.'/issues/42/labels', fn (): array => $onIssue());
        // Taking off a label the issue doesn't carry is a 404, as on GitHub.
        $this->respond(self::APP.'/issues/42/labels/*', function (Request $request) use ($onIssue): array|PromiseInterface {
            $label = rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)));
            $carried = ['migration'];

            // Everything written before this request decides what the issue carried when it arrived.
            foreach (array_slice($this->written(), 0, -1) as [$method, $path, $body]) {
                if ($method === 'POST' && str_ends_with($path, '/issues/42/labels')) {
                    $carried = [...$carried, ...$body['labels']];
                }

                if ($method === 'DELETE' && str_contains($path, '/issues/42/labels/')) {
                    $carried = array_diff($carried, [rawurldecode(basename($path))]);
                }
            }

            return in_array($label, $carried, true) ? $onIssue() : Http::response(['message' => 'Label does not exist'], 404);
        });
        $this->respond(self::APP.'/issues/42', fn (): array => $issue(['labels' => $onIssue()]));

        return $this;
    }

    /**
     * Everything that was sent to change something on GitHub, in order.
     *
     * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public function written(): array
    {
        return collect($this->requests)
            ->filter(fn (Request $request): bool => $request->method() !== 'GET'
                && ! Str::is(['*/access_tokens', '/graphql'], parse_url($request->url(), PHP_URL_PATH)))
            ->map(fn (Request $request): array => [$request->method(), parse_url($request->url(), PHP_URL_PATH), $request->data()])
            ->values()
            ->all();
    }

    /**
     * The paths asked for so far, in order, optionally only those matching a pattern.
     *
     * @return list<string>
     */
    public function requested(?string $pattern = null): array
    {
        return collect($this->requests)
            ->map(fn (Request $request): string => parse_url($request->url(), PHP_URL_PATH))
            ->filter(fn (string $path): bool => $pattern === null || Str::is($pattern, $path))
            ->values()
            ->all();
    }

    /**
     * The requests themselves, for a look at their headers or query.
     *
     * @return list<Request>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    private function answer(Request $request): PromiseInterface
    {
        $this->requests[] = $request;

        $path = parse_url($request->url(), PHP_URL_PATH);

        foreach ($this->routes as [$pattern, $json, $status, $headers]) {
            if (Str::is($pattern, $path)) {
                $body = $json instanceof Closure ? $json($request) : $json;

                if ($body instanceof PromiseInterface) {
                    return $body;
                }

                return Http::response($body, $status, ['X-RateLimit-Remaining' => '4900', 'X-RateLimit-Reset' => (string) now()->addHour()->getTimestamp(), ...$headers]);
            }
        }

        return Http::response(['message' => 'Not Found'], 404);
    }
}
