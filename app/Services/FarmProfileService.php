<?php

namespace IqpBox\Services;

/**
 * v13 C1: "Visit the farm". A seller describes their farm (state and LGA only, never an exact address), crops, harvest
 * months and up to 6 photos. Farm World builds a small scene from the photos; the product page shows the same.
 * Nothing is shown until the seller fills it in. Recent bag QR lots and the grade record come from the database.
 */
final class FarmProfileService
{
    public const MAX_PHOTOS = 6;

    public static function save(int $sellerId, array $in): void
    {
        $u = \DB::fetch('SELECT role FROM users WHERE id=?', [$sellerId]);
        if (!$u || !in_array($u['role'], SellerProductService::SELLER_ROLES, true)) throw new \DomainException('Farm pages are for sellers.');
        $state = mb_substr(trim((string)($in['state'] ?? '')), 0, 40); $lga = mb_substr(trim((string)($in['lga'] ?? '')), 0, 80); $crops = mb_substr(trim((string)($in['crops'] ?? '')), 0, 200);
        if ($state === '' || $lga === '' || $crops === '') throw new \DomainException('Enter the state, LGA and what you grow.');
        $months = array_values(array_unique(array_filter(array_map('intval', (array)($in['harvest_months'] ?? [])), fn($m) => $m >= 1 && $m <= 12))); sort($months);
        \DB::run('INSERT INTO farm_profiles (seller_id,state,lga,crops,harvest_months,about) VALUES (?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE state=VALUES(state), lga=VALUES(lga), crops=VALUES(crops), harvest_months=VALUES(harvest_months), about=VALUES(about)',
            [$sellerId, $state, $lga, $crops, implode(',', $months), mb_substr(trim((string)($in['about'] ?? '')), 0, 600) ?: null]);
    }

    public static function addPhoto(int $sellerId, string $path, string $caption): int
    {
        if (!\DB::fetch('SELECT id FROM farm_profiles WHERE seller_id=?', [$sellerId])) throw new \DomainException('Save your farm details first.');
        if ((int)\DB::fetch('SELECT COUNT(*) n FROM farm_photos WHERE seller_id=?', [$sellerId])['n'] >= self::MAX_PHOTOS) throw new \DomainException('You can have up to 6 photos. Remove one first.');
        return (int)\DB::insert('INSERT INTO farm_photos (seller_id, path, caption) VALUES (?,?,?)', [$sellerId, $path, mb_substr(trim($caption), 0, 120) ?: null]);
    }

    public static function removePhoto(int $sellerId, int $photoId): void
    {
        if (\DB::run('DELETE FROM farm_photos WHERE id=? AND seller_id=?', [$photoId, $sellerId]) !== 1) throw new \DomainException('Photo not found.');
    }

    public static function view(int $sellerId): ?array
    {
        $p = \DB::fetch('SELECT f.*, u.name FROM farm_profiles f JOIN users u ON u.id=f.seller_id AND u.status="active" WHERE f.seller_id=?', [$sellerId]);
        if (!$p) return null;
        $lots = dbTableExists('farm_passports') ? \DB::fetchAll("SELECT fp.code, fp.batch_label, fp.quantity, fp.unit, fp.harvested_on, fp.packed_on, pr.name AS product FROM farm_passports fp LEFT JOIN products pr ON pr.id=fp.product_id
                         WHERE fp.seller_id=? AND fp.status<>'withdrawn' ORDER BY fp.id DESC LIMIT 5", [$sellerId]) : [];
        return ['seller_id' => $sellerId, 'name' => explode(' ', trim((string)$p['name']))[0], 'state' => $p['state'], 'lga' => $p['lga'], 'crops' => $p['crops'],
            'harvest_months' => array_map('intval', array_filter(explode(',', (string)$p['harvest_months']))), 'about' => $p['about'],
            'photos' => \DB::fetchAll('SELECT id, path, caption FROM farm_photos WHERE seller_id=? ORDER BY id', [$sellerId]),
            'lots' => $lots, 'grades' => QualityService::sellerRecord($sellerId), 'journey' => FarmJourneyService::count($sellerId)];
    }
}
