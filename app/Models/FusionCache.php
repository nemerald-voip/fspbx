<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use App\Models\DefaultSettings;
use App\Services\FreeswitchEslService;

class FusionCache extends Model
{
    protected static ?string $cacheType = null;
    protected static ?string $cacheLocation = null;

    /**
     * Get and cache the cache method (memcache/file).
     */
    protected static function cacheType(): ?string
    {
        if (static::$cacheType !== null) {
            return static::$cacheType;
        }

        static::$cacheType = DefaultSettings::where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'method')
            ->where('default_setting_enabled', true)
            ->value('default_setting_value');

        return static::$cacheType;
    }

    /**
     * Get and cache the cache location (for file cache).
     */
    protected static function cacheLocation(): ?string
    {
        if (static::$cacheLocation !== null) {
            return static::$cacheLocation;
        }

        static::$cacheLocation = DefaultSettings::where('default_setting_category', 'cache')
            ->where('default_setting_subcategory', 'location')
            ->where('default_setting_enabled', true)
            ->value('default_setting_value');

        return static::$cacheLocation;
    }

    /**
     * Small helper to get a connected ESL service or null.
     */
    protected static function esl(): ?FreeswitchEslService
    {
        $service = new FreeswitchEslService();

        if (!$service->isConnected()) {
            // Optional: logger('FusionCache: unable to connect to FreeSWITCH ESL');
            return null;
        }

        return $service;
    }

    /**
     * Delete a specific item from the cache.
     *
     * @param string $key cache id
     */
    public static function clear(string $key): bool
    {
        $cacheType = static::cacheType();

        if (!$cacheType) {
            return false;
        }

        if ($cacheType === 'memcache') {
            $esl = static::esl();
            if (!$esl) {
                return false;
            }

            // memcache delete <key>
            $esl->executeCommand('memcache delete ' . $key);
            return true;
        }

        if ($cacheType === 'file') {
            // change the delimiter for file cache
            $key = str_replace(':', '.', $key);

            $cacheLocation = static::cacheLocation();

            if ($cacheLocation) {
                // Delete cache file(s) on disk
                $files = glob($cacheLocation . '/' . $key) ?: [];
                if (!empty($files)) {
                    File::delete($files);
                }
            }

            return true;
        }

        return false;
    }

    /** Idempotent invalidation for a queued dialplan rebuild. A backend failure must be retried. */
    public static function clearDialplanContext(string $context): void
    {
        $type = static::cacheType();
        if ($type === 'file') {
            $directory = static::cacheLocation();
            if (! $directory || ! is_dir($directory) || ! is_readable($directory) || basename($context) !== $context) {
                throw new \RuntimeException('Cannot access the dialplan cache directory.');
            }
            $file = $directory.'/dialplan.'.$context;
            if (file_exists($file) && ! File::delete($file) && file_exists($file)) {
                throw new \RuntimeException("Cannot invalidate dialplan cache for $context.");
            }
        } elseif ($type === 'memcache') {
            $reply = static::esl()?->executeCommand('memcache delete dialplan:'.$context);
            if (! is_string($reply) || ! preg_match('/^(?:\+?OK\b|DELETED\b)|\bNOT[ _]FOUND\b/i', $reply)) {
                throw new \RuntimeException("Cannot invalidate memcache dialplan for $context.");
            }
        }
    }

    /**
     * Delete all items matching a cache-key pattern.
     *
     * File cache supports glob patterns. Memcache cannot enumerate or delete
     * keys by pattern, so it must be flushed to guarantee invalidation.
     */
    public static function clearPattern(string $pattern): bool
    {
        $cacheType = static::cacheType();

        if (!$cacheType) {
            return false;
        }

        if ($cacheType === 'memcache') {
            return static::flushAll();
        }

        if ($cacheType === 'file') {
            $cacheLocation = static::cacheLocation();
            if (!$cacheLocation) {
                return false;
            }

            $pattern = str_replace(':', '.', $pattern);
            $files = glob($cacheLocation . '/' . $pattern) ?: [];

            if (!empty($files)) {
                File::delete($files);
            }

            return true;
        }

        return false;
    }

    /**
     * Flush all cache entries (memcache or file).
     */
    public static function flushAll(): bool
    {
        $cacheType = static::cacheType();

        if (!$cacheType) {
            return false;
        }

        $esl = static::esl();
        if (!$esl) {
            return false;
        }

        if ($cacheType === 'memcache') {
            // memcache flush
            $esl->executeCommand('memcache flush');
            return true;
        }

        if ($cacheType === 'file') {
            // cache flush in FreeSWITCH
            $esl->executeCommand('cache flush');

            $cacheLocation = static::cacheLocation();

            if ($cacheLocation && File::isDirectory($cacheLocation)) {
                static::cleanFileCacheDirectory($cacheLocation);
            }

            return true;
        }

        return false;
    }

    /**
     * Prepare for a restart without requiring an already-running FreeSWITCH
     * for the file backend used by fresh installations.
     */
    public static function flushForRestart(): bool
    {
        if (static::cacheType() === 'file') {
            $location = static::cacheLocation();
            if (! $location || ! str_starts_with($location, '/') || rtrim($location, '/') === '') {
                return false;
            }

            if (! File::exists($location)) {
                return true;
            }

            if (! File::isDirectory($location) || realpath($location) === '/') {
                return false;
            }

            // FreeSWITCH remains running during an upgrade and can regenerate
            // entries immediately. Check deletions, not whether the cache stays empty.
            return static::cleanFileCacheDirectory($location);
        }

        if (static::cacheType() === 'memcache') {
            $esl = static::esl();
            if (! $esl) {
                return false;
            }

            $response = $esl->executeCommand('memcache flush');

            return is_string($response) && preg_match('/^\+?OK\b/i', trim($response)) === 1;
        }

        return false;
    }

    /**
     * Remove generated FSPBX cache files without deleting sync metadata.
     */
    protected static function cleanFileCacheDirectory(string $cacheLocation): bool
    {
        $success = true;

        foreach (new \DirectoryIterator($cacheLocation) as $item) {
            if ($item->isDot() || static::isSyncthingMetadataPath($item->getPathname())) {
                continue;
            }

            $path = $item->getPathname();
            $deleted = $item->isDir() && ! $item->isLink()
                ? File::deleteDirectory($path)
                : File::delete($path);

            if (! $deleted) {
                // Another process may have removed the entry first.
                clearstatcache(true, $path);
                if (File::exists($path) || is_link($path)) {
                    $success = false;
                }
            }
        }

        return $success;
    }

    protected static function isSyncthingMetadataPath(string $path): bool
    {
        return str_starts_with(basename($path), '.st');
    }
}
