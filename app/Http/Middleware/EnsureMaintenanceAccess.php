<?php

namespace App\Http\Middleware;

use App\Shared\Support\MaintenanceAccessGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMaintenanceAccess
{
    public function __construct(
        private readonly MaintenanceAccessGate $gate,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->gate->isEnabled()) {
            return $next($request);
        }

        $user = $request->user();

        if ($user !== null && ! $this->gate->isAllowedEmail($user->email)) {
            return $this->gate->blockedResponse($request, $user->email, 'authenticated_route');
        }

        return $next($request);
    }
}
