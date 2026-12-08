<?php

namespace IqpBox\Services;

/**
 * v13 C6: export readiness. A seller uploads the documents a product needs for a destination; staff check each one.
 * A product shows "Export-ready: <destination>" only while it has an approved, in-date phytosanitary certificate AND an
 * approved, in-date certificate of origin for that destination. IQP does not ship internationally; freight is arranged
 * by the buyer's agent or a named partner.
 */
final class ExportService
{
    public const DESTINATIONS = ['ECOWAS' => 'ECOWAS countries', 'GH' => 'Ghana', 'ZA' => 'South Africa', 'KE' => 'Kenya', 'EG' => 'Egypt', 'MA' => 'Morocco', 'AFCFTA' => 'Other AfCFTA countries', 'EU' => 'European Union', 'UK' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada', 'UAE' => 'United Arab Emirates', 'OTHER' => 'Other'];
    public const TYPES = ['phytosanitary' => 'Phytosanitary certificate', 'origin' => 'Certificate of origin', 'lab' => 'Lab test results', 'other' => 'Other document'];
    public const REQUIRED = ['phytosanitary', 'origin'];

    public static function upload(int $sellerId, int $productId, string $dest, string $type, string $file, ?string $expires): int
    {
        if (!\DB::fetch('SELECT id FROM products WHERE id=? AND seller_id=?', [$productId, $sellerId])) throw new \DomainException('Product not found.');
        if (!isset(self::DESTINATIONS[$dest])) throw new \DomainException('Pick a destination.');
        if (!isset(self::TYPES[$type])) throw new \DomainException('Pick the document type.');
        $exp = $expires && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) ? $expires : null;
        if ($exp && $exp < date('Y-m-d')) throw new \DomainException('This document has already expired.');
        $id = (int)\DB::insert('INSERT INTO export_documents (seller_id, product_id, destination, doc_type, file, expires_on) VALUES (?,?,?,?,?,?)', [$sellerId, $productId, $dest, $type, $file, $exp]);
        if (function_exists('notifyAdmin')) notifyAdmin('Export document to check', self::TYPES[$type] . ' for product ' . $productId . ' (' . $dest . '). Admin → Export documents.');
        return $id;
    }

    public static function review(int $staffId, int $id, string $status, string $note): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) throw new \DomainException('Approve or reject.');
        $d = \DB::fetch('SELECT * FROM export_documents WHERE id=?', [$id]);
        if (!$d) throw new \DomainException('Document not found.');
        \DB::run('UPDATE export_documents SET status=?, checked_by=?, note=? WHERE id=?', [$status, $staffId, mb_substr(trim($note), 0, 255) ?: null, $id]);
        if (function_exists('createNotification')) createNotification((int)$d['seller_id'], 'export', self::TYPES[$d['doc_type']] . ' ' . $status, ($note !== '' ? $note : 'Staff checked your document.'), '/dashboard#export');
    }

    /** Destinations this product is export-ready for. */
    public static function readiness(int $productId): array
    {
        $out = [];
        foreach (\DB::fetchAll("SELECT destination, GROUP_CONCAT(DISTINCT doc_type) t FROM export_documents WHERE product_id=? AND status='approved' AND (expires_on IS NULL OR expires_on >= CURDATE()) GROUP BY destination", [$productId]) as $r) {
            if (!array_diff(self::REQUIRED, explode(',', (string)$r['t']))) $out[] = $r['destination'];
        }
        sort($out); return $out;
    }

    public static function mine(int $sellerId): array
    {
        return \DB::fetchAll('SELECT d.*, p.name AS product FROM export_documents d JOIN products p ON p.id=d.product_id WHERE d.seller_id=? ORDER BY d.id DESC LIMIT 100', [$sellerId]);
    }

    public static function pending(): array
    {
        return \DB::fetchAll('SELECT d.*, p.name AS product, u.name AS seller FROM export_documents d JOIN products p ON p.id=d.product_id JOIN users u ON u.id=d.seller_id ORDER BY d.status="pending" DESC, d.id DESC LIMIT 200');
    }
}
