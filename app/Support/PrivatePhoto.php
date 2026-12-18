<?php
namespace IqpBox\Support;

/**
 * Photos kept outside the web folder (storage/<dir>/): checked to be a real JPEG, PNG or WebP picture, turned upright,
 * resized and re-encoded as JPEG (which also drops anything hidden in the file). Used by private chat photos (v14.9)
 * and by IQP Rider documents and delivery photos (v15.0). Serve them only through a PHP check of who may see them.
 */
final class PrivatePhoto
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public static function dir(string $name): string
    {
        $d = dirname(__DIR__, 2) . '/storage/' . $name;
        if (!is_dir($d)) @mkdir($d, 0750, true);
        return $d;
    }

    /** Saves the upload and returns its new file name (32 hex + .jpg). Throws \InvalidArgumentException with a message for people. */
    public static function save(string $tmpFile, string $dir, int $maxSide = 1280): string
    {
        if (!is_file($tmpFile) || filesize($tmpFile) === 0) throw new \InvalidArgumentException('Choose a photo.');
        if (filesize($tmpFile) > self::MAX_BYTES) throw new \InvalidArgumentException('That photo is too large (8 MB at most).');
        $info = @getimagesize($tmpFile);
        $type = $info[2] ?? 0;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpFile),
            IMAGETYPE_PNG => @imagecreatefrompng($tmpFile),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpFile) : false,
            default => false,
        };
        if (!$src) throw new \InvalidArgumentException('That file is not a photo. Use a JPEG, PNG or WebP picture.');
        // phone photos are often stored sideways with a rotation note: turn them upright before the note is dropped
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)((@exif_read_data($tmpFile) ?: [])['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $ok = @imagejpeg($out, self::dir($dir) . '/' . $name, 82);
        imagedestroy($out);
        if (!$ok) { error_log('private photo: storage/' . $dir . ' is not writable'); throw new \InvalidArgumentException('The photo could not be saved right now. Please try again later.'); }
        return $name;
    }

    /** Full path of a saved photo, or null if the name is not one of ours or the file is gone. */
    public static function path(string $dir, ?string $name): ?string
    {
        if (!$name || !preg_match('/^[a-f0-9]{32}\.jpg$/', $name)) return null;
        $p = self::dir($dir) . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Sends the photo as a private, non-cacheable-by-proxies JPEG and stops. */
    public static function send(string $path): void
    {
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}
