<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Prometheus\CollectorRegistry;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records HTTP request counts and durations using route patterns (not raw URLs)
 * to avoid high-cardinality Prometheus label explosion.
 */
class RecordPrometheusMetrics
{
    public function __construct(private readonly CollectorRegistry $registry)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('metrics')) {
            return $next($request);
        }

        $startedAt = microtime(true);
        $response = $next($request);
        $duration = max(0.0, microtime(true) - $startedAt);

        $route = $request->route()?->uri() ?? 'unmatched';
        $method = $request->method();
        $status = (string) $response->getStatusCode();

        $counter = $this->registry->getOrRegisterCounter(
            'app',
            'http_requests_total',
            'Total HTTP requests handled by the application',
            ['method', 'route', 'status']
        );
        $counter->inc([$method, $route, $status]);

        $histogram = $this->registry->getOrRegisterHistogram(
            'app',
            'http_request_duration_seconds',
            'HTTP request duration in seconds',
            ['method', 'route'],
            [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0]
        );
        $histogram->observe($duration, [$method, $route]);

        return $response;
    }
}
