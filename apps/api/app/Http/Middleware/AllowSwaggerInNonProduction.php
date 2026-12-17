<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AllowSwaggerInNonProduction
{
    /**
     * Disable Swagger UI and spec routes when the app runs in production.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(! app()->isProduction(), 404);

        return $next($request);
    }
}
