<?php

namespace App\Shared\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceAccessGate
{
    public const MESSAGE_AR = 'الموقع تحت الصيانة حالياً.';

    public function isEnabled(): bool
    {
        return (bool) config('app.maintenance_access.enabled', false);
    }

    /**
     * @return array<int, string>
     */
    public function allowedEmails(): array
    {
        $raw = config('app.maintenance_access.allowed_emails', []);

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $email): string => strtolower(trim((string) $email)),
            $raw
        ))));
    }

    public function isAllowedEmail(?string $email): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        $normalized = strtolower(trim((string) $email));
        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, $this->allowedEmails(), true);
    }

    public function blockedResponse(Request $request, ?string $email = null, string $context = 'request'): Response
    {
        Log::warning('Restricted maintenance mode blocked access.', [
            'context' => $context,
            'email' => $email ? strtolower(trim($email)) : null,
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'path' => $request->path(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => self::MESSAGE_AR,
                'maintenance' => true,
            ], 503);
        }

        return response()->view('errors.maintenance-restricted', [
            'attemptedEmail' => $email ? trim($email) : null,
            'isAuthenticated' => $request->user() !== null,
        ], 503);
    }
}
