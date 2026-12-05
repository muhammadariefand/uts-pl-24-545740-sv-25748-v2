<?php

namespace App\Metrics;

use Prometheus\Storage\InMemory;

/**
 * File-backed Prometheus storage adapter so metrics persist across PHP requests
 * without requiring Redis or APCu.
 */
class FileStorage extends InMemory
{
    public function __construct(private readonly string $filePath)
    {
        $directory = dirname($this->filePath);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
    }

    public function collect(bool $sortMetrics = true): array
    {
        return $this->withLock(LOCK_SH, function () use ($sortMetrics): array {
            $this->loadFromStream();

            return parent::collect($sortMetrics);
        });
    }

    public function updateSummary(array $data): void
    {
        $this->mutate(fn () => parent::updateSummary($data));
    }

    public function updateHistogram(array $data): void
    {
        $this->mutate(fn () => parent::updateHistogram($data));
    }

    public function updateGauge(array $data): void
    {
        $this->mutate(fn () => parent::updateGauge($data));
    }

    public function updateCounter(array $data): void
    {
        $this->mutate(fn () => parent::updateCounter($data));
    }

    public function wipeStorage(): void
    {
        $this->mutate(fn () => parent::wipeStorage());
    }

    /**
     * @param  callable(): void  $callback
     */
    private function mutate(callable $callback): void
    {
        $this->withLock(LOCK_EX, function () use ($callback): void {
            $this->loadFromStream();
            $callback();
            $this->saveToStream();
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLock(int $operation, callable $callback): mixed
    {
        $handle = fopen($this->filePath, 'c+');

        if ($handle === false) {
            return $callback();
        }

        try {
            flock($handle, $operation);
            $this->currentStream = $handle;

            return $callback();
        } finally {
            $this->currentStream = null;
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @var resource|null */
    private $currentStream = null;

    private function loadFromStream(): void
    {
        if ($this->currentStream === null) {
            return;
        }

        rewind($this->currentStream);
        $raw = stream_get_contents($this->currentStream);

        if (! is_string($raw) || $raw === '') {
            parent::wipeStorage();

            return;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            parent::wipeStorage();

            return;
        }

        $this->counters = $decoded['counters'] ?? [];
        $this->gauges = $decoded['gauges'] ?? [];
        $this->histograms = $decoded['histograms'] ?? [];
        $this->summaries = $decoded['summaries'] ?? [];
    }

    private function saveToStream(): void
    {
        if ($this->currentStream === null) {
            return;
        }

        $payload = json_encode([
            'counters' => $this->counters,
            'gauges' => $this->gauges,
            'histograms' => $this->histograms,
            'summaries' => $this->summaries,
        ]);

        if ($payload === false) {
            return;
        }

        ftruncate($this->currentStream, 0);
        rewind($this->currentStream);
        fwrite($this->currentStream, $payload);
        fflush($this->currentStream);
    }
}
