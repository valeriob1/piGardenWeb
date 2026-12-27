<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Guards the file manager (elFinder), which only serves to manage the zone icons.
 *
 * Whatever the HTTP method, anything not known to just read needs the CSRF token.
 * The file manager already sends it with every request (customData).
 */
class ProtectElfinder
{
    private const READ_ONLY = [
        'open', 'ls', 'tree', 'parents', 'subdirs', 'tmb', 'size', 'dim', 'info', 'search', 'file', 'get', 'url',
    ];

    public function handle(Request $request, Closure $next)
    {
        if (!backpack_user()->hasPermissionTo('manage setup', backpack_guard_name())) {
            abort(403);
        }

        if ($request->routeIs('elfinder.connector') && !$this->onlyReads($request) && !$this->hasValidToken($request)) {
            abort(419);
        }

        return $next($request);
    }

    private function onlyReads(Request $request): bool
    {
        // elFinder looks at the real method and, for a GET, at the query string alone
        return $request->getRealMethod() === 'GET'
            && in_array($request->query('cmd'), self::READ_ONLY, true);
    }

    private function hasValidToken(Request $request): bool
    {
        $token = $request->input('_token');

        return is_string($token) && hash_equals($request->session()->token(), $token);
    }
}
