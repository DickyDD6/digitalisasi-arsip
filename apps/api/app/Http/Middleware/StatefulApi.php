<?php

namespace App\Http\Middleware;

use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class StatefulApi extends EnsureFrontendRequestsAreStateful
{
    /**
     * Keep the configured SameSite value so production cookies can use
     * SameSite=None for a cross-site dashboard instead of being forced to Lax.
     */
    protected function configureSecureCookieSessions(): void
    {
        config([
            'session.http_only' => true,
        ]);
    }
}
