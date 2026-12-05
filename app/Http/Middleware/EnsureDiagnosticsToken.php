<?php

namespace App\Http\Middleware;

use App\Auth\TokenScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The diagnostics API takes a `diagnostics` token and nothing else: not a
 * full token, not a code run's token, and not the web app's signed-in
 * session. It only ever reads.
 */
class EnsureDiagnosticsToken
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            TokenScope::isDiagnosticsToken($request->user()?->currentAccessToken()) && TokenScope::isRead($request),
            403,
            'This needs a token made with --abilities=diagnostics.',
        );

        return $next($request);
    }
}
