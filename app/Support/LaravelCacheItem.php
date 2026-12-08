<?php

namespace App\Support;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Cache\CacheItemInterface;

/**
 * @internal used by LaravelCachePool
 */
class LaravelCacheItem implements CacheItemInterface
{
    private ?DateTimeInterface $expiry = null;

    public function __construct(private string $key, private mixed $value, private bool $hit) {}

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->hit ? $this->value : null;
    }

    public function isHit(): bool
    {
        return $this->hit;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;
        $this->hit   = true;

        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        $this->expiry = $expiration;

        return $this;
    }

    public function expiresAfter(int|DateInterval|null $time): static
    {
        $this->expiry = match (true) {
            $time === null           => null,
            $time instanceof DateInterval => (new DateTimeImmutable)->add($time),
            default                  => (new DateTimeImmutable)->setTimestamp(time() + $time),
        };

        return $this;
    }

    public function expiry(): ?DateTimeInterface
    {
        return $this->expiry;
    }
}
