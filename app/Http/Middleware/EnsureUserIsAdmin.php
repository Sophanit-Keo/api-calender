<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only dashboard admins through. The web dashboard's schedule board and team roster show
 * and change everyone's names, emails, staff details and shifts, so being signed in is not
 * enough. Make someone an admin with `php artisan user:admin their@email`.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->isAdmin() === true,
            Response::HTTP_FORBIDDEN,
            'Only dashboard admins can use the team roster and the schedule board.',
        );

        return $next($request);
    }
}
