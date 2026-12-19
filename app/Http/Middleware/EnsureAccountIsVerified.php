<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsVerified
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

      # 1. If user is authenticated, check verification status
        if ($user) {
            // 1. Block deleted, banned, suspended, or inactive accounts immediately
            if (method_exists($user, 'getAccountBlockReason') && ($blockReason = $user->getAccountBlockReason())) {
                if (method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
                    $user->currentAccessToken()->delete();
                }

                return response()->json([
                    'status'  => false,
                    'message' => $blockReason,
                    'data'    => [],
                ], 403);
            }

            // 2. Check email verification status
            $isAccountVerified = (bool) ($user->email_verified_at ?? false);

            if (!$isAccountVerified) {
              # Return 403 Forbidden with unverified status response
                return response()->json([
                    'status' => false,
                    'message' => 'Your account is not verified. Please verify your email to proceed.',
                    'data' => []
                ], 403);
            }
        }

        return $next($request);
    }
}
