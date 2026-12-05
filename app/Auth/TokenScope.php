<?php

namespace App\Auth;

use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * What an API token may reach. Sanctum gives a token made without
 * abilities `*`, and `*` can do anything, so the rule is enforced on both
 * sides:
 *
 * - a `code-tasks` token reaches `/api/v1/plugins` and nothing else: every
 *   other route refuses any token that doesn't carry `*`;
 * - `/api/v1/plugins` accepts only a token that carries `code-tasks` itself,
 *   never a `*` token and never the web app's session
 *   (`EnsureCodeTasksToken`);
 * - a `diagnostics` token reaches the GET routes under `/api/v1/diagnostics`
 *   and nothing else, and those routes accept only such a token
 *   (`EnsureDiagnosticsToken`). It can read Josh's memory, so it is never
 *   given to anything that reads untrusted text, such as a code run.
 */
class TokenScope
{
    public const string CODE_TASKS = 'code-tasks';

    public const string DIAGNOSTICS = 'diagnostics';

    /**
     * The abilities `donna:token` may give a token.
     *
     * @var list<string>
     */
    public const array ABILITIES = ['*', self::CODE_TASKS, self::DIAGNOSTICS];

    /**
     * Whether a token Sanctum found valid may be used for this request.
     */
    public static function allows(PersonalAccessToken $token, Request $request): bool
    {
        if (in_array('*', $token->abilities ?? [], true)) {
            return true;
        }

        return self::isDiagnosticsToken($token)
            ? self::isDiagnosticsRoute($request) && self::isRead($request)
            : self::isPluginsRoute($request);
    }

    /**
     * Whether a token is the read-only one that analyzes Donna.
     */
    public static function isDiagnosticsToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken
            && in_array(self::DIAGNOSTICS, $token->abilities ?? [], true)
            && ! in_array('*', $token->abilities ?? [], true);
    }

    /**
     * Whether a token is one a run or a mockup skill uses.
     */
    public static function isCodeTasksToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken
            && in_array(self::CODE_TASKS, $token->abilities ?? [], true)
            && ! in_array('*', $token->abilities ?? [], true);
    }

    /**
     * Whether the request is for the routes Donna's plugins call.
     */
    public static function isPluginsRoute(Request $request): bool
    {
        return $request->is('api/v1/plugins', 'api/v1/plugins/*');
    }

    /**
     * Whether the request only reads: the one kind a diagnostics token may make.
     */
    public static function isRead(Request $request): bool
    {
        return $request->isMethod('GET') || $request->isMethod('HEAD');
    }

    /**
     * Whether the request is for the routes that let Claude Code analyze Donna.
     */
    public static function isDiagnosticsRoute(Request $request): bool
    {
        return $request->is('api/v1/diagnostics', 'api/v1/diagnostics/*');
    }
}
