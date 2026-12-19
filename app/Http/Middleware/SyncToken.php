<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * grep_train runs on another origin (GitHub Pages), so it can't use the
 * session: it sends the sync code's token as a bearer token. Sync is part of
 * the paid plan, so a lapsed plan gets 402.
 */
class SyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = $token ? User::where('sync_token_hash', hash('sha256', $token))->first() : null;
        abort_unless($user, 401, 'Unknown sync code.');
        abort_unless($user->hasActivePlan(), 402, 'Progress sync needs an active plan.');
        Auth::setUser($user);

        return $next($request);
    }
}
