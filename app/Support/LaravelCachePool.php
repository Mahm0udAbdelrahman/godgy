<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Repository;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A minimal PSR-6 cache pool on top of Laravel's cache, for libraries that ask for one
 * (kreait keeps Google's public keys in it). Keys are prefixed so they never clash.
 */
class LaravelCachePool implements CacheItemPoolInterface
{
    /** @var array<string, CacheItemInterface> */
    private array $deferred = [];

    public function __construct(private Repository $cache, private string $prefix = 'psr6:') {}

    public function getItem(string $key): CacheItemInterface
    {
        if (isset($this->deferred[$key])) {
            return clone $this->deferred[$key];
        }

        $stored = $this->cache->get($this->prefix . $key);

        return is_array($stored) && array_key_exists('v', $stored)
            ? new LaravelCacheItem($key, $stored['v'], true)
            : new LaravelCacheItem($key, null, false);
    }

    public function getItems(array $keys = []): iterable
    {
        $items = [];
        foreach ($keys as $key) {
            $items[$key] = $this->getItem($key);
        }

        return $items;
    }

    public function hasItem(string $key): bool
    {
        return $this->getItem($key)->isHit();
    }

    public function clear(): bool
    {
        // Never flush the whole application cache from here
        $this->deferred = [];

        return false;
    }

    public function deleteItem(string $key): bool
    {
        unset($this->deferred[$key]);

        return $this->cache->forget($this->prefix . $key) || true;
    }

    public function deleteItems(array $keys): bool
    {
        foreach ($keys as $key) {
            $this->deleteItem($key);
        }

        return true;
    }

    public function save(CacheItemInterface $item): bool
    {
        $expiry = $item instanceof LaravelCacheItem ? $item->expiry() : null;
        $value  = ['v' => $item->get()];

        if ($expiry === null) {
            return $this->cache->forever($this->prefix . $item->getKey(), $value);
        }

        $seconds = $expiry->getTimestamp() - time();
        if ($seconds <= 0) {
            return $this->deleteItem($item->getKey());
        }

        return $this->cache->put($this->prefix . $item->getKey(), $value, $seconds);
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->deferred[$item->getKey()] = $item;

        return true;
    }

    public function commit(): bool
    {
        $ok = true;
        foreach ($this->deferred as $item) {
            $ok = $this->save($item) && $ok;
        }
        $this->deferred = [];

        return $ok;
    }
}
