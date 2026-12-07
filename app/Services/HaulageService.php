<?php

namespace IqpBox\Services;

/**
 * Haulage board (v12 Later phase). Anyone signed in posts a load (from, to, cargo, weight, pickup date, optional budget).
 * Other users quote a price and vehicle. The poster accepts one quote; the others are declined. Only then do the poster
 * and the chosen hauler see each other's phone numbers. IQP does not hold or guarantee the haulage payment: the board
 * only matches loads with haulers, and says so on the page.
 */
final class HaulageService
{
    public static function post(int $uid, array $in): int
    {
        $from = self::place($in['from_place'] ?? ''); $to = self::place($in['to_place'] ?? '');
        if ($from === '' || $to === '') throw new \DomainException('Say where the load starts and where it goes.');
        if (strcasecmp($from, $to) === 0) throw new \DomainException('Pick-up and drop-off must be different places.');
        $cargo = trim(preg_replace('/\s+/', ' ', (string)($in['cargo'] ?? '')));
        if (mb_strlen($cargo) < 3 || mb_strlen($cargo) > 160) throw new \DomainException('Describe the cargo (3 to 160 letters).');
        $kg = (int)($in['weight_kg'] ?? 0);
        if ($kg < 1 || $kg > 60000) throw new \DomainException('Enter the weight in kg (1 to 60,000).');
        $d = \DateTime::createFromFormat('Y-m-d', (string)($in['pickup_date'] ?? ''));
        if (!$d || $d->format('Y-m-d') < date('Y-m-d') || $d->format('Y-m-d') > date('Y-m-d', time() + 90 * 86400)) throw new \DomainException('Pick a pickup date from today up to 90 days ahead.');
        $budget = trim((string)($in['budget'] ?? '')) === '' ? null : (float)str_replace(',', '', (string)$in['budget']);
        if ($budget !== null && ($budget <= 0 || $budget > 100000000)) throw new \DomainException('Leave the budget empty or enter an amount in naira.');
        if ((int)\DB::fetch("SELECT COUNT(*) n FROM haulage_loads WHERE poster_id=? AND status='open'", [$uid])['n'] >= 10) throw new \DomainException('You have 10 open loads. Close some first.');
        return (int)\DB::insert('INSERT INTO haulage_loads (poster_id,from_place,to_place,cargo,weight_kg,pickup_date,budget) VALUES (?,?,?,?,?,?,?)',
            [$uid, $from, $to, $cargo, $kg, $d->format('Y-m-d'), $budget]);
    }

    public static function quote(int $uid, int $loadId, float $price, string $vehicle, string $note): void
    {
        $l = \DB::fetch("SELECT * FROM haulage_loads WHERE id=? AND status='open' AND pickup_date >= CURDATE()", [$loadId]);
        if (!$l) throw new \DomainException('This load is no longer open.');
        if ((int)$l['poster_id'] === $uid) throw new \DomainException('You cannot quote on your own load.');
        if ($price < 1000 || $price > 100000000) throw new \DomainException('Enter your price in naira (at least ₦1,000).');
        $vehicle = trim($vehicle); $note = trim($note);
        if (mb_strlen($vehicle) < 3 || mb_strlen($vehicle) > 60) throw new \DomainException('Say what vehicle you will use.');
        if (mb_strlen($note) > 200) throw new \DomainException('Keep the note under 200 letters.');
        \DB::run("INSERT INTO haulage_quotes (load_id,hauler_id,price,vehicle,note) VALUES (?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE price=VALUES(price), vehicle=VALUES(vehicle), note=VALUES(note), status='offered'", [$loadId, $uid, round($price, 2), $vehicle, $note ?: null]);
        if (function_exists('createNotification')) createNotification((int)$l['poster_id'], 'haulage', 'New haulage quote', 'A hauler quoted ₦' . number_format($price) . ' for ' . $l['from_place'] . ' → ' . $l['to_place'] . '.', '/haulage');
    }

    public static function withdraw(int $uid, int $loadId): void
    {
        \DB::run("UPDATE haulage_quotes SET status='withdrawn' WHERE load_id=? AND hauler_id=? AND status='offered'", [$loadId, $uid]);
    }

    public static function accept(int $uid, int $quoteId): void
    {
        $pdo = \DB::conn(); $pdo->beginTransaction();
        try {
            $q = \DB::fetch("SELECT q.*, l.poster_id, l.from_place, l.to_place FROM haulage_quotes q JOIN haulage_loads l ON l.id=q.load_id
                             WHERE q.id=? AND q.status='offered' AND l.status='open' FOR UPDATE", [$quoteId]);
            if (!$q || (int)$q['poster_id'] !== $uid) throw new \DomainException('Quote not found.');
            \DB::run("UPDATE haulage_loads SET status='booked', accepted_quote_id=? WHERE id=? AND status='open'", [$quoteId, (int)$q['load_id']]);
            \DB::run("UPDATE haulage_quotes SET status='accepted' WHERE id=?", [$quoteId]);
            \DB::run("UPDATE haulage_quotes SET status='declined' WHERE load_id=? AND id<>? AND status='offered'", [(int)$q['load_id'], $quoteId]);
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('createNotification')) createNotification((int)$q['hauler_id'], 'haulage', 'Your haulage quote was accepted', $q['from_place'] . ' → ' . $q['to_place'] . ' at ₦' . number_format((float)$q['price']) . '. Call the customer to agree pickup; their number is on the haulage board.', '/haulage');
    }

    public static function cancel(int $uid, int $loadId): void
    {
        if (\DB::run("UPDATE haulage_loads SET status='cancelled' WHERE id=? AND poster_id=? AND status IN ('open','booked')", [$loadId, $uid]) !== 1) throw new \DomainException('Load not found.');
    }

    /** Open loads for haulers (no contact details), newest pickup first, with whether the viewer quoted. */
    public static function board(?int $viewerId, string $place = ''): array
    {
        $args = []; $where = "l.status='open' AND l.pickup_date >= CURDATE()";
        if (($place = trim($place)) !== '') { $where .= ' AND (l.from_place LIKE ? OR l.to_place LIKE ?)'; $args[] = '%' . $place . '%'; $args[] = '%' . $place . '%'; }
        $rows = \DB::fetchAll("SELECT l.id, l.from_place, l.to_place, l.cargo, l.weight_kg, l.pickup_date, l.budget, l.poster_id, u.name AS poster,
                (SELECT COUNT(*) FROM haulage_quotes q WHERE q.load_id=l.id AND q.status='offered') AS quotes
            FROM haulage_loads l JOIN users u ON u.id=l.poster_id AND u.status='active' WHERE $where ORDER BY l.pickup_date, l.id DESC LIMIT 100", $args);
        foreach ($rows as &$r) {
            $r['yours'] = $viewerId && (int)$r['poster_id'] === $viewerId;
            $mine = $viewerId ? \DB::fetch('SELECT price, status FROM haulage_quotes WHERE load_id=? AND hauler_id=?', [$r['id'], $viewerId]) : null;
            $r['my_quote'] = $mine ? ['price' => (float)$mine['price'], 'status' => $mine['status']] : null;
            $r['poster'] = self::firstName($r['poster']); unset($r['poster_id']);
        }
        return $rows;
    }

    /** The poster's own loads with all quotes; the chosen hauler's phone once booked. */
    public static function mine(int $uid): array
    {
        $rows = \DB::fetchAll("SELECT * FROM haulage_loads WHERE poster_id=? ORDER BY id DESC LIMIT 50", [$uid]);
        foreach ($rows as &$r) {
            $r['quotes'] = \DB::fetchAll('SELECT q.id, q.price, q.vehicle, q.note, q.status, q.created_at, u.name AS hauler,
                    (SELECT COUNT(*) FROM haulage_quotes x WHERE x.hauler_id=q.hauler_id AND x.status="accepted") AS jobs
                FROM haulage_quotes q JOIN users u ON u.id=q.hauler_id WHERE q.load_id=? AND q.status<>"withdrawn" ORDER BY q.price', [$r['id']]);
            foreach ($r['quotes'] as &$q) $q['hauler'] = self::firstName($q['hauler']);
            unset($q);
            if ($r['status'] === 'booked' && $r['accepted_quote_id']) {
                $h = \DB::fetch('SELECT u.name, u.phone FROM haulage_quotes q JOIN users u ON u.id=q.hauler_id WHERE q.id=?', [$r['accepted_quote_id']]);
                $r['hauler_name'] = $h['name'] ?? ''; $r['hauler_phone'] = $h['phone'] ?? '';
            }
        }
        return $rows;
    }

    /** A hauler's quotes; the poster's phone only on the accepted one. */
    public static function myQuotes(int $uid): array
    {
        $rows = \DB::fetchAll('SELECT q.load_id, q.price, q.vehicle, q.status, l.from_place, l.to_place, l.cargo, l.weight_kg, l.pickup_date, l.status AS load_status, u.name AS poster_name, u.phone AS phone
            FROM haulage_quotes q JOIN haulage_loads l ON l.id=q.load_id JOIN users u ON u.id=l.poster_id WHERE q.hauler_id=? ORDER BY q.id DESC LIMIT 50', [$uid]);
        foreach ($rows as &$r) {
            if ($r['status'] === 'accepted' && $r['load_status'] === 'booked') { $r['poster_phone'] = $r['phone']; }
            else { $r['poster_name'] = self::firstName($r['poster_name']); }
            unset($r['phone']);
        }
        return $rows;
    }

    private static function place(string $s): string { $s = trim(preg_replace('/\s+/', ' ', $s)); return mb_strlen($s) <= 80 ? $s : ''; }
    private static function firstName(?string $n): string { $p = explode(' ', trim((string)$n)); return $p[0] ?? ''; }
}
