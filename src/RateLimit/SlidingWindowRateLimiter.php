<?php

declare(strict_types=1);

namespace Ucubix\PhpClient\RateLimit;

class SlidingWindowRateLimiter
{
    /** @var float[] Timestamps of recent requests */
    private array $timestamps = [];

    public function __construct(
        private int $maxRequests = 100,
        private int $windowSeconds = 60,
    ) {}

    /**
     * Block until a request slot is available.
     * Returns the number of seconds waited (0.0 if no wait was needed).
     */
    public function waitIfNeeded(): float
    {
        $waited = $this->getWaitTime();

        if ($waited > 0) {
            usleep((int) ($waited * 1_000_000));
        }

        $this->timestamps[] = microtime(true);

        return $waited;
    }

    /**
     * Seconds waitIfNeeded() would block right now (0.0 if a slot is free).
     */
    public function getWaitTime(): float
    {
        $this->pruneExpired();

        $excess = count($this->timestamps) - $this->maxRequests;
        if ($excess < 0) {
            return 0.0;
        }

        // Wait until enough old requests leave the window to free one slot
        $freesSlotAt = $this->timestamps[$excess] + $this->windowSeconds;

        return max(0.0, $freesSlotAt - microtime(true) + 0.05); // 50ms buffer
    }

    /**
     * Non-blocking check: can we send a request right now?
     */
    public function canProceed(): bool
    {
        $this->pruneExpired();

        return count($this->timestamps) < $this->maxRequests;
    }

    /**
     * How many requests can still be made in the current window.
     */
    public function remaining(): int
    {
        $this->pruneExpired();

        return max(0, $this->maxRequests - count($this->timestamps));
    }

    /**
     * Adapt from server-reported limit (one-way ratchet — only goes up).
     */
    public function adaptFromServerLimit(int $serverLimit): void
    {
        if ($serverLimit > $this->maxRequests) {
            $this->maxRequests = $serverLimit;
        }
    }

    public function getMaxRequests(): int
    {
        return $this->maxRequests;
    }

    public function setMaxRequests(int $maxRequests): void
    {
        $this->maxRequests = max(1, $maxRequests);
    }

    public function getWindowSeconds(): int
    {
        return $this->windowSeconds;
    }

    public function reset(): void
    {
        $this->timestamps = [];
    }

    private function pruneExpired(): void
    {
        $cutoff = microtime(true) - $this->windowSeconds;
        $this->timestamps = array_values(
            array_filter($this->timestamps, fn(float $ts) => $ts > $cutoff)
        );
    }
}
