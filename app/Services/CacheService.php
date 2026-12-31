<?php

namespace IqpBox\Services;

/**
 * Unified cache: file storage by default, optional Redis when CACHE_DRIVER=redis.
 * OPcache-compatible — no eval; serialized PHP values only.
 */
final class CacheService
{
    private static ?self $instance = null;

    private string $driver;
    private string $fileDir;
    private ?\Redis $redis = null;

    private function __construct()
    {
        $this->driver = strtolower(getenv('CACHE_DRIVER') ?: 'file');
        $this->fileDir = rtrim(getenv('CACHE_DIR') ?: (dirname(__DIR__, 2) . '/storage/cache'), '\\/');
        if (!is_dir($this->fileDir)) {
            @mkdir($this->fileDir, 0755, true);
        }
        if ($this->driver === 'redis') {
            $this->initRedis();
        }
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function get(string $key, int $ttl = 300): mixed
    {
        if ($this->driver === 'redis' && $this->redis) {
            $raw = $this->redis->get($this->redisKey($key));
            if ($raw === false) {
                return null;
            }
            return unserialize($raw, ['allowed_classes' => false]); // the cache only holds arrays and scalars
        }

        $file = $this->filePath($key);
        if (!is_file($file)) {
            return null;
        }
        if (filemtime($file) < time() - $ttl) {
            @unlink($file);
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        return unserialize($raw, ['allowed_classes' => false]); // the cache only holds arrays and scalars
    }

    public function set(string $key, mixed $value, int $ttl = 300): void
    {
        if ($this->driver === 'redis' && $this->redis) {
            $this->redis->setex($this->redisKey($key), max(1, $ttl), serialize($value));
            return;
        }

        $file = $this->filePath($key);
        @file_put_contents($file, serialize($value), LOCK_EX);
    }

    public function delete(string $key): void
    {
        if ($this->driver === 'redis' && $this->redis) {
            $this->redis->del($this->redisKey($key));
        }
        $file = $this->filePath($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $cached = $this->get($key, $ttl);
        if ($cached !== null) {
            return $cached;
        }
        $value = $callback();
        $this->set($key, $value, $ttl);
        return $value;
    }

    public function driverName(): string
    {
        return ($this->driver === 'redis' && $this->redis) ? 'redis' : 'file';
    }

    private function initRedis(): void
    {
        if (!class_exists(\Redis::class)) {
            $this->driver = 'file';
            return;
        }
        try {
            $redis = new \Redis();
            $host = getenv('REDIS_HOST') ?: '127.0.0.1';
            $port = (int)(getenv('REDIS_PORT') ?: 6379);
            $redis->connect($host, $port, 1.5);
            $pass = getenv('REDIS_PASSWORD') ?: '';
            if ($pass !== '') {
                $redis->auth($pass);
            }
            $db = (int)(getenv('REDIS_DB') ?: 0);
            if ($db > 0) {
                $redis->select($db);
            }
            $this->redis = $redis;
        } catch (\Throwable) {
            $this->driver = 'file';
            $this->redis = null;
        }
    }

    private function filePath(string $key): string
    {
        return $this->fileDir . DIRECTORY_SEPARATOR . preg_replace('/[^A-Za-z0-9_\-]/', '_', $key) . '.cache';
    }

    private function redisKey(string $key): string
    {
        $prefix = getenv('REDIS_PREFIX') ?: 'iqpbox:';
        return $prefix . preg_replace('/[^A-Za-z0-9_\-:]/', '_', $key);
    }
}
