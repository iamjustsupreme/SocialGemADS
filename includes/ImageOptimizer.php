<?php
/**
 * SocialGem Ads Platform — Automatic Image Resize & WebP Compression Pipeline
 * Compresses uploaded creative images (JPG/PNG/WebP) to max 1200px width WebP when GD supports it.
 */

class ImageOptimizer
{
    public static function optimizeToWebp(string $sourcePath, string $destPathNoExt, int $maxWidth = 1200, int $quality = 82): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return null;
        }
        $raw = @file_get_contents($sourcePath);
        if (!$raw) return null;
        $img = @imagecreatefromstring($raw);
        if (!$img) return null;

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w > $maxWidth && $w > 0) {
            $newW = $maxWidth;
            $newH = (int)round($h * ($maxWidth / $w));
            $resized = imagecreatetruecolor($newW, $newH);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($img);
            $img = $resized;
        }

        $webpPath = $destPathNoExt . '.webp';
        $ok = @imagewebp($img, $webpPath, $quality);
        imagedestroy($img);

        return $ok ? $webpPath : null;
    }
}
