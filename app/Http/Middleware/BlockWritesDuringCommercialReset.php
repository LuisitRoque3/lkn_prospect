<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockWritesDuringCommercialReset
{
    public function handle(Request $request, Closure $next): Response
    {
        $lockPath = storage_path('app/commercial_reset.lock');

        if (file_exists($lockPath)) {
            $isWriteMethod = !in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true);
            $isLogout = $request->routeIs('logout') || $request->is('logout');

            if ($isWriteMethod && !$isLogout) {
                return response('Reinicio comercial en curso. Escrituras suspendidas temporalmente.', 503);
            }
        }

        return $next($request);
    }
}
