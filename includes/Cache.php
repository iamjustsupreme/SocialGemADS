<?php
/**
 * SocialGem Ads Platform — High-Speed Cache Layer (APCu -> File Cache)
 * Eliminates repeated DB queries for settings & hot auction lookups.
 */

class SGCache
{
    private static function dir(): string
    {
        $d = rtrim(sys_get_temp_dir(), '/\\') . '/sg_ads_cache';
        if (!is_dir($d)) @mkdir($d, 0755, true);
        return $d;
    }

    public static function get(string $key)
    {
        if (function_exists('apcu_fetch')) {
            $ok = false;
            $val = apcu_fetch('sgads_' . $key, $ok);
            if ($ok) return $val;
        }

        $file = self::dir() . '/' . md5($key) . '.cache';
        if (!is_file($file)) return null;
        $raw = @file_get_contents($file);
        if (!$raw) return null;
        $pkg = @unserialize($raw);
        if (!is_array($pkg) || ($pkg['exp'] ?? 0) < time()) {
            @unlink($file);
            return null;
        }
        return $pkg['val'];
    }

    public static function set(string $key, $value, int $ttlSec = 60): void
    {
        if (function_exists('apcu_store')) {
            @apcu_store('sgads_' . $key, $value, $ttlSec);
        }
        $file = self::dir() . '/' . md5($key) . '.cache';
        @file_put_contents($file, serialize(['exp' => time() + $ttlSec, 'val' => $value]), LOCK_EX);
    }

    public static function forget(string $key): void
    {
        if (function_exists('apcu_delete')) {
            @apcu_delete('sgads_' . $key);
        }
        $file = self::dir() . '/' . md5($key) . '.cache';
        if (is_file($file)) @unlink($file);
    }
}
