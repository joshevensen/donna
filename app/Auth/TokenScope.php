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
 *   (`EnsureCodeTasksToken`).
 */
class TokenScope
{
    public const string CODE_TASKS = 'code-tasks';

    /**
     * The abilities `donna:token` may give a token.
     *
     * @var list<string>
     */
    public const array ABILITIES = ['*', self::CODE_TASKS];

    /**
     * Whether a token Sanctum found valid may be used for this request.
     */
    public static function allows(PersonalAccessToken $token, Request $request): bool
    {
        return self::isPluginsRoute($request) || in_array('*', $token->abilities ?? [], true);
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
}
