<?php

namespace IqpBox\Security;

/**
 * Server-side image optimization on upload (resize + optional WebP).
 */
final class ImageOptimizer
{
    public static function optimize(string $absolutePath, int $maxWidth = 1200, int $quality = 82): bool
    {
        if (!is_file($absolutePath) || !function_exists('imagecreatetruecolor')) {
            return false;
        }

        $info = @getimagesize($absolutePath);
        if ($info === false) {
            return false;
        }

        [$width, $height, $type] = $info;
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolutePath),
            IMAGETYPE_PNG => @imagecreatefrompng($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default => false,
        };

        if ($src === false) {
            return false;
        }

        $scale = $width > $maxWidth ? ($maxWidth / $width) : 1.0;
        $newW = (int)max(1, round($width * $scale));
        $newH = (int)max(1, round($height * $scale));

        // v15.13: always save a fresh copy, even when the size is fine, so hidden photo data (GPS place, phone model,
        // time) never stays in a picture that others can download.

        $dst = imagecreatetruecolor($newW, $newH);
        if ($type === IMAGETYPE_PNG) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);

        $saved = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($dst, $absolutePath, $quality),
            IMAGETYPE_PNG => imagepng($dst, $absolutePath, 6),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dst, $absolutePath, $quality) : false,
            default => false,
        };

        imagedestroy($src);
        imagedestroy($dst);

        return (bool)$saved;
    }
}
