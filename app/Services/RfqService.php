<?php
declare(strict_types=1);
namespace IqpBox\Services;

/** Posting a buyer's request for quotes (RFQ). Used by api/rfq.php and by the AI agent after the buyer confirms. */
final class RfqService
{
    /** @return int the new RFQ id; throws \DomainException with a plain message when something is missing. */
    public static function create(int $uid, array $in): int
    {
        if (!rateLimit('rfq_create_' . $uid, 5, 3600)) throw new \DomainException('Limit reached: max 5 RFQs per hour.');
        $title = trim(sanitize((string)($in['title'] ?? '')));
        $qty   = (float)($in['qty'] ?? 0);
        $unit  = in_array(($in['unit'] ?? 'MT'), ['MT', 'kg', 'L', 'units'], true) ? (string)($in['unit'] ?? 'MT') : 'MT';
        $budget = ($in['budget'] ?? '') !== '' && $in['budget'] !== null ? (float)$in['budget'] : null;
        $desc  = trim(sanitize((string)($in['description'] ?? '')));
        $state = trim(sanitize((string)($in['delivery_state'] ?? '')));
        $days  = min(60, max(3, (int)($in['expires_days'] ?? 14)));
        $cur   = ($in['currency'] ?? 'NGN') === 'USD' ? 'USD' : 'NGN';
        $inco  = in_array($in['incoterm'] ?? '', ['FOB', 'EXW', 'CIF', 'FCA'], true) ? (string)$in['incoterm'] : null;
        $dest  = array_key_exists((string)($in['destination'] ?? ''), ExportService::DESTINATIONS) ? (string)$in['destination'] : null;
        if (mb_strlen($title) < 8) throw new \DomainException('Title too short (min 8 chars).');
        if ($qty <= 0) throw new \DomainException('Quantity must be greater than 0.');
        if (mb_strlen($desc) < 15) throw new \DomainException('Describe your requirement (min 15 chars).');
        $id = (int)\DB::insert(
            "INSERT INTO rfqs (buyer_id, title, description, target_price, quantity, unit, delivery_state, expires_at, status, created_at, currency, incoterm, export_destination)
             VALUES (?,?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? DAY), 'open', NOW(), ?, ?, ?)",
            [$uid, $title, $desc, $budget, $qty, $unit, $state, $days, $cur, $inco, $dest]);
        if (function_exists('logActivity')) logActivity('rfq_create', "RFQ posted: {$title}");
        if (function_exists('notifyAdmin')) notifyAdmin('New RFQ posted', "{$title} — qty {$qty}{$unit}" . ($budget ? ', budget ' . ($cur === 'USD' ? '$' : '₦') . number_format($budget) : '') . ($inco ? " {$inco}" : '') . ($dest ? " to {$dest}" : ''));
        return $id;
    }
}
