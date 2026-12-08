<?php

namespace IqpBox\Services;

/**
 * WebP copies of a product photo at 400, 800 and 1200 px wide (never wider than the original), saved next to it as
 * name-<width>.webp. Uses PHP's GD, so it runs on cPanel with no extra software. productImageSrcset() reads them.
 */
final class ImageVariants
{
    public const WIDTHS = [400, 800, 1200];

    /** @return array<int,string> width => file path of each WebP made (empty if the file is not a usable image) */
    public static function make(string $file, int $quality = 78): array
    {
        if (!function_exists('imagewebp') || !is_file($file)) return [];
        $info = @getimagesize($file);
        if (!$info || $info[0] < 1 || $info[1] < 1) return [];
        [$w, $h, $type] = $info;
        if ($w * $h > 40_000_000) return [];            // refuse huge images rather than run out of memory
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            IMAGETYPE_GIF => @imagecreatefromgif($file),
            default => false,
        };
        if (!$src) return [];
        $targets = array_values(array_filter(self::WIDTHS, fn($t) => $t <= $w));
        if (!$targets) $targets = [$w];
        $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $file);
        $out = [];
        foreach ($targets as $tw) {
            $th = max(1, (int)round($h * $tw / $w));
            $dst = imagecreatetruecolor($tw, $th);
            imagealphablending($dst, false); imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
            $path = $base . '-' . $tw . '.webp';
            if (@imagewebp($dst, $path, $quality)) $out[$tw] = $path;
            imagedestroy($dst);
        }
        imagedestroy($src);
        return $out;
    }
}
