<?php

namespace IqpBox\Services;

/**
 * v13 B6: shop with a friend. The owner makes an invite link (joining works for 1 hour; the shared list lasts 24 hours;
 * the owner can revoke it). Signed-in friends who join can add their own items. Each person moves only their own items
 * to their own cart and pays for them; nobody is ever charged for someone else's items.
 */
final class SharedCartService
{
    /** @return array{0:int,1:string} [cart id, plain token shown once] */
    public static function create(int $ownerId): array
    {
        if ((int)\DB::fetch('SELECT COUNT(*) n FROM shared_carts WHERE owner_id=? AND created_at > NOW() - INTERVAL 1 DAY', [$ownerId])['n'] >= 10) throw new \DomainException('You made 10 invites today. Try again tomorrow.');
        $tok = bin2hex(random_bytes(20));
        $id = (int)\DB::insert('INSERT INTO shared_carts (owner_id, token_hash, invite_expires_at, expires_at) VALUES (?,?, NOW() + INTERVAL 1 HOUR, NOW() + INTERVAL 1 DAY)', [$ownerId, hash('sha256', $tok)]);
        \DB::insert('INSERT INTO shared_cart_members (cart_id, user_id) VALUES (?,?)', [$id, $ownerId]);
        return [$id, $tok];
    }

    public static function join(int $userId, string $token): int
    {
        $c = \DB::fetch('SELECT id FROM shared_carts WHERE token_hash=? AND revoked_at IS NULL AND invite_expires_at > NOW() AND expires_at > NOW()', [hash('sha256', trim($token))]);
        if (!$c) throw new \DomainException('This invite is no longer valid. Ask your friend for a new link.');
        \DB::run('INSERT IGNORE INTO shared_cart_members (cart_id, user_id) VALUES (?,?)', [(int)$c['id'], $userId]);
        return (int)$c['id'];
    }

    private static function member(int $userId, int $cartId): array
    {
        $c = \DB::fetch('SELECT c.* FROM shared_carts c JOIN shared_cart_members m ON m.cart_id=c.id AND m.user_id=? WHERE c.id=? AND c.revoked_at IS NULL AND c.expires_at > NOW()', [$userId, $cartId]);
        if (!$c) throw new \DomainException('You are not in this shared cart, or it has ended.');
        return $c;
    }

    public static function add(int $userId, int $cartId, int $productId, int $qty): void
    {
        self::member($userId, $cartId);
        $p = \DB::fetch('SELECT id, stock, seller_id FROM products WHERE id=? AND status="active"', [$productId]);
        if (!$p || $qty < 1 || $qty > (int)$p['stock']) throw new \DomainException('That product or quantity is not available.');
        if ((int)$p['seller_id'] === $userId) throw new \DomainException('You cannot buy your own product.');
        \DB::run('INSERT INTO shared_cart_items (cart_id, user_id, product_id, qty) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)', [$cartId, $userId, $productId, $qty]);
    }

    public static function view(int $userId, int $cartId): array
    {
        $c = self::member($userId, $cartId);
        $members = \DB::fetchAll('SELECT u.id, u.name FROM shared_cart_members m JOIN users u ON u.id=m.user_id WHERE m.cart_id=? ORDER BY m.id', [$cartId]);
        foreach ($members as &$m) { $m['name'] = explode(' ', trim((string)$m['name']))[0]; $m['id'] = (int)$m['id']; } unset($m);
        $items = \DB::fetchAll('SELECT i.user_id, i.product_id, i.qty, p.name, p.unit, p.price FROM shared_cart_items i JOIN products p ON p.id=i.product_id WHERE i.cart_id=? ORDER BY i.id', [$cartId]);
        return ['id' => (int)$c['id'], 'owner' => (int)$c['owner_id'] === $userId, 'expires_at' => $c['expires_at'], 'members' => $members, 'items' => $items];
    }

    /** Moves the caller's own items into their own cart. Returns lines moved. */
    public static function takeMine(int $userId, int $cartId): int
    {
        self::member($userId, $cartId); $n = 0;
        foreach (\DB::fetchAll('SELECT i.product_id, i.qty FROM shared_cart_items i JOIN products p ON p.id=i.product_id AND p.status="active" AND p.stock >= i.qty WHERE i.cart_id=? AND i.user_id=?', [$cartId, $userId]) as $it) {
            \DB::run('INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)', [$userId, (int)$it['product_id'], (int)$it['qty']]);
            $n++;
        }
        \DB::run('DELETE FROM shared_cart_items WHERE cart_id=? AND user_id=?', [$cartId, $userId]);
        return $n;
    }

    public static function revoke(int $ownerId, int $cartId): void
    {
        if (\DB::run('UPDATE shared_carts SET revoked_at=NOW() WHERE id=? AND owner_id=? AND revoked_at IS NULL', [$cartId, $ownerId]) !== 1) throw new \DomainException('Shared cart not found.');
    }

    public static function active(int $userId): ?array
    {
        $c = \DB::fetch('SELECT c.id FROM shared_carts c JOIN shared_cart_members m ON m.cart_id=c.id AND m.user_id=? WHERE c.revoked_at IS NULL AND c.expires_at > NOW() ORDER BY c.id DESC LIMIT 1', [$userId]);
        return $c ? self::view($userId, (int)$c['id']) : null;
    }
}
