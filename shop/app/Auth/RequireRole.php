<?php

declare(strict_types=1);

namespace App\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireRole
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && in_array($user->role->value, $roles, true), 403, 'Your role does not allow this.');

        return $next($request);
    }
}
