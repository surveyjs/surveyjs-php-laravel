<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo only: records-edit's "Fail the next write" sends its next write to /api/orders with X-Demo-Fail, and this
 * answers it with 503 before it reaches the route, so the page can show what a failed write does. Nothing is written.
 */
class DemoFailWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        // POST /api/orders, PATCH and DELETE /api/orders/{id}; never a read, such as POST /api/orders/query
        $write = match ($request->method()) {
            'POST' => $request->is('api/orders'),
            'PATCH', 'DELETE' => $request->is('api/orders/*'),
            default => false,
        };
        if ($write && $request->hasHeader('X-Demo-Fail')) {
            return response()->json(['error' => 'The demo failed this write on purpose'], 503);
        }

        return $next($request);
    }
}
