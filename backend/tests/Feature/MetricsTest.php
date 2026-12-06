<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Prometheus\CollectorRegistry;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_metrics_endpoint_exposes_prometheus_format_and_records_requests(): void
    {
        app(CollectorRegistry::class)->wipeStorage();

        $this->getJson('/health')->assertOk();

        $response = $this->get('/metrics');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('app_http_requests_total', $response->getContent());
        $this->assertStringContainsString('app_http_request_duration_seconds_bucket', $response->getContent());
        $this->assertStringContainsString('route="health"', $response->getContent());
    }
}
