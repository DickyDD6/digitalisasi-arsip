<?php

namespace App\Http\Middleware;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Services\LoginAttemptService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThrottleLoginAttempts
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->input('email');
        $identifier = $email ?: $request->input('username');

        if (!$identifier) {
            return $next($request);
        }

        $errorKey = $email ? 'email' : 'username';
        $loginAttemptService = app(LoginAttemptService::class);

        if ($loginAttemptService->isLocked($identifier)) {
            $expiry = $loginAttemptService->getLockoutExpiry($identifier);
            $seconds = $loginAttemptService->getSecondsUntilUnlock($identifier);
            $minutes = ceil($seconds / 60);

            // Log account lockout for security monitoring
            AuditLog::log(
                action: AuditAction::LOGIN->value,
                description: "Akun {$identifier} dikunci sementara karena terlalu banyak percobaan login.",
                metadata: [
                    'email' => $identifier,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'locked_until' => $expiry->toIso8601String(),
                    'retry_after_seconds' => $seconds,
                ]
            );

            return response()->json([
                'message' => 'Terlalu banyak percobaan login. Akun dikunci sementara.',
                'errors' => [
                    $errorKey => [
                        sprintf(
                            'Akun Anda dikunci hingga %s. Silakan coba lagi setelah %d menit.',
                            $expiry->format('Y-m-d H:i:s'),
                            $minutes
                        )
                    ],
                ],
                'locked_until' => $expiry->toIso8601String(),
            ], 429);
        }

        return $next($request);
    }
}
