<?php

namespace App\Http\Middleware;

use App\Auth\TokenScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The plugins' API takes a `code-tasks` token and nothing else: not a full
 * token, and not the web app's signed-in session.
 */
class EnsureCodeTasksToken
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(TokenScope::isCodeTasksToken($request->user()?->currentAccessToken()), 403, 'This needs a token made with --abilities=code-tasks.');

        return $next($request);
    }
}
