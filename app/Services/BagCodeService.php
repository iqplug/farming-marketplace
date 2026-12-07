<?php

namespace IqpBox\Services;

use IqpBox\Security\ClientIp;
use IqpBox\Security\RateLimiter;

/**
 * Bag QR codes, the "farm passport" for a batch (v12 Next phase). A seller makes one code per batch of their own
 * product (where it was grown, harvest and packing dates, how many bags) and prints it as QR labels. Anyone who scans
 * a label opens iqpbox.com/bag/CODE and sees where the produce came from and the seller's updates (packed, shipped).
 * Only the seller who made a code can add to it; a withdrawn code stays readable and says it was withdrawn.
 */
final class BagCodeService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // no 0/O, 1/I: easy to type from a label
    public const UPDATES = ['packed' => 'Packed', 'shipped' => 'Dispatched', 'note' => 'Update'];

    public static function create(int $sellerId, array $in): array
    {
        $pid = (int)($in['product_id'] ?? 0);
        $p = \DB::fetch('SELECT id, unit FROM products WHERE id=? AND seller_id=? AND status IN ("active","pending")', [$pid, $sellerId]);
        if (!$p) throw new \DomainException('Choose one of your own listings.');
        $qty = (float)($in['quantity'] ?? 0); $bags = (int)($in['bags'] ?? 0);
        if ($qty <= 0 || $qty > 10000000) throw new \DomainException('Enter the batch quantity.');
        if ($bags < 1 || $bags > 2000) throw new \DomainException('Number of bags must be between 1 and 2,000.');
        $loc = trim((string)($in['farm_location'] ?? ''));
        if (mb_strlen($loc) < 3 || mb_strlen($loc) > 160) throw new \DomainException('Say where it was grown (town and state).');
        $harv = self::date($in['harvested_on'] ?? null, 'Harvest date'); $pack = self::date($in['packed_on'] ?? null, 'Packing date');
        if ($harv && $pack && $pack < $harv) throw new \DomainException('Packing date cannot be before the harvest date.');
        $unit = preg_replace('/[^a-z ]/i', '', (string)($in['unit'] ?? $p['unit'])) ?: $p['unit'];
        for ($try = 0; $try < 5; $try++) {
            $code = ''; for ($i = 0; $i < 10; $i++) $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            try {
                $id = (int)\DB::insert('INSERT INTO farm_passports (code, seller_id, product_id, batch_label, quantity, unit, bags, farm_location, harvested_on, packed_on, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$code, $sellerId, $pid, mb_substr(trim((string)($in['batch_label'] ?? '')), 0, 80) ?: null, round($qty, 2), mb_substr($unit, 0, 20), $bags, $loc, $harv, $pack,
                     mb_substr(trim((string)($in['notes'] ?? '')), 0, 500) ?: null]);
                \DB::run('INSERT INTO farm_passport_events (passport_id, event, detail) VALUES (?, "created", ?)', [$id, $bags . ' bag(s), ' . rtrim(rtrim(number_format($qty, 2), '0'), '.') . ' ' . $unit]);
                return ['id' => $id, 'code' => $code];
            } catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;           // code clash: draw another
            }
        }
        throw new \RuntimeException('Could not make a unique code.');
    }

    public static function addEvent(int $sellerId, int $id, string $event, string $detail): void
    {
        if (!isset(self::UPDATES[$event])) throw new \DomainException('Unknown kind of update.');
        $p = \DB::fetch('SELECT id, status FROM farm_passports WHERE id=? AND seller_id=?', [$id, $sellerId]);
        if (!$p) throw new \DomainException('Bag code not found.');
        if ($p['status'] !== 'active') throw new \DomainException('This code was withdrawn.');
        $detail = trim($detail);
        if (mb_strlen($detail) < 3) throw new \DomainException('Write what happened (for example: dispatched by truck, waybill number).');
        \DB::run('INSERT INTO farm_passport_events (passport_id, event, detail) VALUES (?,?,?)', [$id, $event, mb_substr($detail, 0, 255)]);
    }

    public static function withdraw(int $sellerId, int $id): void
    {
        if (\DB::run("UPDATE farm_passports SET status='withdrawn' WHERE id=? AND seller_id=? AND status='active'", [$id, $sellerId]) !== 1) throw new \DomainException('Bag code not found.');
        \DB::run('INSERT INTO farm_passport_events (passport_id, event, detail) VALUES (?, "withdrawn", "Withdrawn by the seller")', [$id]);
    }

    public static function mine(int $sellerId): array
    {
        return \DB::fetchAll('SELECT f.id, f.code, f.batch_label, f.quantity, f.unit, f.bags, f.farm_location, f.harvested_on, f.packed_on, f.scans, f.status, f.created_at, p.name AS product
                              FROM farm_passports f JOIN products p ON p.id=f.product_id WHERE f.seller_id=? ORDER BY f.id DESC LIMIT 200', [$sellerId]);
    }

    /** What anyone with the code may see. $count: add one scan (at most once an hour per visitor). */
    public static function publicView(string $code, bool $count): ?array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-HJ-NP-Z2-9]{10}$/', $code)) return null;
        $f = \DB::fetch('SELECT f.*, p.name AS product, p.slug, p.status AS product_status, u.name AS seller, u.verified AS seller_verified
                         FROM farm_passports f JOIN products p ON p.id=f.product_id JOIN users u ON u.id=f.seller_id WHERE f.code=?', [$code]);
        if (!$f) return null;
        if ($count && RateLimiter::hit('bag_scan', $code . '|' . ClientIp::get(), 1, 3600)) \DB::run('UPDATE farm_passports SET scans=scans+1 WHERE id=?', [$f['id']]);
        return ['code' => $code, 'product' => $f['product'], 'slug' => $f['product_status'] === 'active' ? $f['slug'] : null, 'seller' => $f['seller'],
            'seller_verified' => (int)$f['seller_verified'] === 1, 'batch_label' => $f['batch_label'], 'quantity' => (float)$f['quantity'], 'unit' => $f['unit'],
            'bags' => (int)$f['bags'], 'farm_location' => $f['farm_location'], 'harvested_on' => $f['harvested_on'], 'packed_on' => $f['packed_on'],
            'notes' => $f['notes'], 'status' => $f['status'], 'created_at' => $f['created_at'],
            'events' => \DB::fetchAll('SELECT event, detail, created_at FROM farm_passport_events WHERE passport_id=? ORDER BY id', [$f['id']])];
    }

    private static function date(mixed $v, string $what): ?string
    {
        $v = trim((string)$v);
        if ($v === '') return null;
        $t = \DateTime::createFromFormat('!Y-m-d', $v);
        if (!$t || $t->format('Y-m-d') !== $v) throw new \DomainException($what . ' is not a valid date.');
        if ($v > date('Y-m-d')) throw new \DomainException($what . ' cannot be in the future.');
        return $v;
    }
}
