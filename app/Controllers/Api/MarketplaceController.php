<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Services\MarketplaceService;
use IqpBox\Validators\MarketplaceValidator;

final class MarketplaceController
{
    public function __construct(
        private MarketplaceService $market = new MarketplaceService(),
    ) {
    }

    public function handle(string $action): void
    {
        try {
            match ($action) {
                'products' => $this->products(),
                'product' => $this->product(),
                'cart' => $this->cart(),
                'cart_add' => $this->cartAdd(),
                'cart_update' => $this->cartUpdate(),
                'cart_remove' => $this->cartRemove(),
                'wishlist' => $this->wishlist(),
                'wishlist_toggle' => $this->wishlistToggle(),
                'checkout' => $this->checkout(),
                'orders' => $this->orders(),
                'order' => $this->order(),
                'notifications' => $this->notifications(),
                default => JsonResponse::failure('Unknown action.', 400, [], ApiErrorCode::UNKNOWN_ACTION),
            };
        } catch (\InvalidArgumentException $e) {
            JsonResponse::validationFailure($e->getMessage());
        } catch (\PDOException $e) {
            // Security audit (December 2026): PDOException is a RuntimeException; its text names tables and SQL, so log it
            // and show a plain message instead of passing it on like the user-facing RuntimeExceptions below.
            error_log(static::class . ': ' . $e->getMessage());
            JsonResponse::failure('Something went wrong. Please try again.', 500, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        } catch (\RuntimeException $e) {
            JsonResponse::failure($e->getMessage(), 503, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        }
    }

    private function products(): void
    {
        $search = trim((string)($_GET['search'] ?? $_POST['search'] ?? ''));
        $category = trim((string)($_GET['category'] ?? $_POST['category'] ?? ''));
        $listing = trim((string)($_GET['listing'] ?? $_POST['listing'] ?? ''));
        $listing = in_array($listing, ['company','b2b'], true) ? $listing : null;
        $products = $this->market->listProducts(
            $search !== '' ? $search : null,
            $category !== '' && $category !== 'all' ? $category : null,
            200,
            $listing
        );
        JsonResponse::success(['products' => $products]);
    }

    private function product(): void
    {
        $slug = trim((string)($_GET['slug'] ?? $_POST['slug'] ?? ''));
        if ($slug !== '') {
            $product = preg_match('/^[a-z0-9-]{1,160}$/', $slug) ? $this->market->getProductBySlug($slug) : null;
        } else {
            if ($error = MarketplaceValidator::productId($_GET + $_POST)) {
                JsonResponse::validationFailure($error);
            }
            $product = $this->market->getProduct((int)($_GET['id'] ?? $_POST['id'] ?? 0));
        }
        if (!$product) {
            JsonResponse::failure('Product not found.', 404, [], ApiErrorCode::NOT_FOUND);
        }
        JsonResponse::success(['product' => $product]);
    }

    private function cart(): void
    {
        $user = auth();
        JsonResponse::success(['cart' => $this->market->getCart((int)$user['id'])]);
    }

    private function cartAdd(): void
    {
        if ($error = MarketplaceValidator::cartAdd($_POST)) {
            JsonResponse::validationFailure($error);
        }
        $user = auth();
        $productId = (int)($_POST['product_id'] ?? $_POST['id'] ?? 0);   // same keys the validator accepts (full scan, Dec 2026)
        $qty = max(1, (int)($_POST['qty'] ?? 1));
        $cart = $this->market->addToCart((int)$user['id'], $productId, $qty);
        JsonResponse::success(['cart' => $cart, 'message' => 'Added to cart.']);
    }

    private function cartUpdate(): void
    {
        if ($error = MarketplaceValidator::cartUpdate($_POST)) {
            JsonResponse::validationFailure($error);
        }
        $user = auth();
        $productId = (int)($_POST['product_id'] ?? $_POST['id'] ?? 0);   // same keys the validator accepts (full scan, Dec 2026)
        $qty = (int)($_POST['qty'] ?? 0);
        $cart = $this->market->updateCartQty((int)$user['id'], $productId, $qty);
        JsonResponse::success(['cart' => $cart]);
    }

    private function cartRemove(): void
    {
        if ($error = MarketplaceValidator::cartUpdate($_POST)) {
            JsonResponse::validationFailure($error);
        }
        $user = auth();
        $productId = (int)($_POST['product_id'] ?? $_POST['id'] ?? 0);   // same keys the validator accepts (full scan, Dec 2026)
        $cart = $this->market->updateCartQty((int)$user['id'], $productId, 0);
        JsonResponse::success(['cart' => $cart]);
    }

    private function wishlist(): void
    {
        $user = auth();
        JsonResponse::success(['wishlist' => $this->market->wishlistIds((int)$user['id'])]);
    }

    private function wishlistToggle(): void
    {
        if ($error = MarketplaceValidator::productId($_POST)) {
            JsonResponse::validationFailure($error);
        }
        $user = auth();
        $productId = (int)($_POST['product_id'] ?? $_POST['id'] ?? 0);   // same keys the validator accepts (full scan, Dec 2026)
        $result = $this->market->toggleWishlist((int)$user['id'], $productId);
        JsonResponse::success($result);
    }

    private function checkout(): void
    {
        $user = auth();
        $validated = MarketplaceValidator::checkout($_POST, $user);
        if ($validated['error'] !== null) {
            JsonResponse::validationFailure($validated['error']);
        }
        $order = $this->market->checkout(
            (int)$user['id'],
            $validated['shipping'],
            $validated['gateway'] ?? 'wallet'
        );
        JsonResponse::success(['order' => $order, 'message' => 'Order placed successfully.']);
    }

    private function orders(): void
    {
        $user = auth();
        $orders = $this->market->listOrders(
            (int)$user['id'],
            isAdmin(),
            (string)($user['role'] ?? 'buyer')
        );
        JsonResponse::success(['orders' => $orders, 'stats' => $this->market->orderStats((int)$user['id'], (string)($user['role'] ?? 'buyer'))]);
    }

    private function order(): void
    {
        if ($error = MarketplaceValidator::orderRef($_GET + $_POST)) {
            JsonResponse::validationFailure($error);
        }
        $user = auth();
        $ref = trim((string)($_GET['ref'] ?? $_POST['ref'] ?? ''));
        $order = $this->market->getOrder($ref, (int)$user['id'], isAdmin(), (string)($user['role'] ?? 'buyer'));
        if (!$order) {
            JsonResponse::failure('Order not found.', 404, [], ApiErrorCode::NOT_FOUND);
        }
        JsonResponse::success(['order' => $order]);
    }

    private function notifications(): void
    {
        $user = auth();
        $rows = [];
        if ($user && dbTableExists('notifications')) {
            $rows = \DB::fetchAll(
                'SELECT id, type, title, message, is_read, link, created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 20',
                [(int)$user['id']]
            );
        }
        JsonResponse::success(['notifications' => $rows]);
    }
}
