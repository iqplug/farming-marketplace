<?php

namespace IqpBox\Security;

final class UploadValidator
{
    private const DANGEROUS_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'phtml', 'exe', 'sh', 'pl', 'cgi', 'js', 'html', 'htm'];

    /**
     * Validates and stores an uploaded file. Returns web path or null.
     */
    public static function store(array $file, string $subDir, array $allowedMimes, int $maxBytes = 5242880): ?string
    {
        return uploadFile($file, $subDir, $allowedMimes, $maxBytes);
    }

    public static function isSafeExtension(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return $ext !== '' && !in_array($ext, self::DANGEROUS_EXTENSIONS, true);
    }

    public static function validateImage(array $file, int $maxBytes = 5242880): bool
    {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            return false;
        }
        if ($file['size'] > $maxBytes) {
            return false;
        }
        if (!self::isSafeExtension($file['name'] ?? '')) {
            return false;
        }
        $info = @getimagesize($file['tmp_name']);
        return $info !== false;
    }
}
