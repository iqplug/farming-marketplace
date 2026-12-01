<?php

namespace IqpBox\Services;

/** Admin checks of seller claims. A NAFDAC badge shows only after an admin approves the product's NAFDAC number. */
final class VerificationService
{
    public const NAFDAC_STATUSES = ['none', 'pending', 'approved', 'rejected'];

    public static function setNafdac(int $productId, string $number, string $status, array $actor): void
    {
        if (!\IqpBox\Security\Permission::canFor($actor, 'admin.access')) {
            throw new \DomainException('Only admins can check NAFDAC numbers.');
        }
        if (!in_array($status, self::NAFDAC_STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown status.');
        }
        $number = strtoupper(trim(preg_replace('/\s+/', '', $number)));
        if ($status === 'approved' && !preg_match('/^[A-Z0-9][A-Z0-9\-\/]{3,39}$/', $number)) {
            throw new \InvalidArgumentException('Enter the NAFDAC number as printed (for example A1-1234).');
        }
        $before = \DB::fetch('SELECT id,nafdac_no,nafdac_status FROM products WHERE id=?', [$productId]);
        if (!$before) {
            throw new \DomainException('Product not found.');
        }
        \DB::run('UPDATE products SET nafdac_no=?, nafdac_status=? WHERE id=?', [$number !== '' ? $number : null, $status, $productId]);
        audit('product.nafdac', 'product', $productId, $before, ['nafdac_no' => $number, 'nafdac_status' => $status]);
    }
}
