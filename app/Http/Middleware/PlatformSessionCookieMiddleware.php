<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Isolates Platform Control Plane cookies and path from tenant merchant sessions.
 * Preserves the underlying session handler (safe for both production stores and PHPUnit array sessions)
 * while isolating cookie name (`zolo-platform-session`) and path (`/platform`).
 */
final class PlatformSessionCookieMiddleware
{
    public function __construct(
        private readonly SessionManager $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $prevCookie = config('session.cookie');
        $prevPath = config('session.path');

        $platformCookie = (string) config('zolo.platform.session_cookie', 'zolo-platform-session');
        config([
            'session.cookie' => $platformCookie,
            'session.path' => '/platform',
        ]);

        $session = $this->sessions->driver();
        $prevStoreName = $session->getName();
        $session->setName($platformCookie);

        try {
            return $next($request);
        } finally {
            $session->setName($prevStoreName);
            config([
                'session.cookie' => $prevCookie,
                'session.path' => $prevPath,
            ]);
        }
    }
}
