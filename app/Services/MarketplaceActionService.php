<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\CartRepository;
use IqpBox\Repositories\ProductRepository;
use IqpBox\Repositories\WishlistRepository;
use IqpBox\Repositories\OfferRepository;

final class MarketplaceActionService
{
    public function __construct(
        private ProductRepository $products = new ProductRepository(),
        private CartRepository $cart = new CartRepository(),
        private WishlistRepository $wishlist = new WishlistRepository(),
        private OfferRepository $offers = new OfferRepository(),
    ) {
    }

    public function addToCart(array $post): void
    {
        ActionGuard::requireLogin('/index.html');
        $productId = (int)($post['product_id'] ?? 0);
        $qty = max(1, (int)($post['qty'] ?? 1));
        $product = $this->products->findActive($productId);
        if (!$product || $product['status'] !== 'active') {
            flash('error', 'Product unavailable.');
            RedirectHelper::afterPost('/index.html');
        }
        if ($qty < (int)$product['moq']) {
            $qty = (int)$product['moq'];
        }
        $this->cart->addOrIncrement((int)auth()['id'], $productId, $qty);
        flash('success', 'Added to cart.');
        RedirectHelper::afterPost('/index.html');
    }

    public function toggleWishlist(array $post): void
    {
        ActionGuard::requireLogin('/index.html');
        if (!dbTableExists('wishlist')) {
            flash('error', 'Wishlist unavailable.');
            RedirectHelper::afterPost('/index.html');
        }
        $productId = (int)($post['product_id'] ?? 0);
        $userId = (int)auth()['id'];
        $exists = $this->wishlist->findEntry($userId, $productId);
        if ($exists) {
            $this->wishlist->remove((int)$exists['id']);
            flash('info', 'Removed from wishlist.');
        } else {
            $this->wishlist->add($userId, $productId);
            flash('success', 'Added to wishlist.');
        }
        RedirectHelper::afterPost('/index.html');
    }

    public function submitOffer(array $post): void
    {
        ActionGuard::requireLogin('/index.html');
        ActionGuard::requireTable('offers', 'Offer negotiation requires advanced marketplace schema.', '/index.html');
        $productId = (int)($post['product_id'] ?? 0);
        $qty = max(1, (int)($post['qty'] ?? 1));
        $offerPrice = (float)($post['offer_price'] ?? 0);
        $expiresDays = min(14, max(1, (int)($post['expires_days'] ?? 3)));
        $note = sanitize($post['note'] ?? '');
        $product = $this->products->findActiveForOffer($productId);
        if (!$product || $offerPrice <= 0) {
            flash('error', 'Invalid offer.');
            RedirectHelper::afterPost('/index.html');
        }
        $this->offers->create($productId, (int)auth()['id'], (int)$product['seller_id'], $qty, $offerPrice, $note, $expiresDays);
        flash('success', 'Offer submitted to seller.');
        RedirectHelper::afterPost('/index.html');
    }
}
