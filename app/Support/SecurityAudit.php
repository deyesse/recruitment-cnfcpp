<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;

class SecurityAudit
{
    /**
     * Write a structured security audit event to the dedicated security log channel.
     */
    public static function log(string $event, array $context = [], ?Authenticatable $actor = null): void
    {
        try {
            $user = $actor ?? auth()->user();
            $request = app()->bound('request') ? request() : null;

            $payload = array_merge([
                'event' => $event,
                'actor_id' => $user?->getAuthIdentifier(),
                'actor_email' => $user?->email ?? null,
                'actor_role' => $user?->role ?? null,
                'ip' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
                'timestamp' => now()->toIso8601String(),
            ], $context);

            Log::channel('security')->info($event, $payload);
        } catch (\Throwable $e) {
            // Never break application flow if logging fails
        }
    }
}
