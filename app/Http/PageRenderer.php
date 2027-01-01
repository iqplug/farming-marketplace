<?php

namespace IqpBox\Http;

use IqpBox\Repositories\BlogRepository;
use IqpBox\Services\MarketplaceService;

/**
 * Real page addresses (/shop, /product/<slug>, /blog/<slug> ...). Prints the title, description, canonical and
 * Open Graph tags plus readable page content into the built index.html, then the app takes over in the browser.
 * resolve() decides what a path is; render() fills the shell. Everything shown comes from the database.
 */
final class PageRenderer
{
    /** SPA tab => address. Tabs not listed use "/<tab>". */
    public const TAB_PATHS = ['home' => '/', 'marketplace' => '/b2b', 'order-detail' => '/orders', 'world3d' => '/farm-world'];

    /** App screens with no server content of their own (the app draws them). Value: [title, noindex]. */
    private const SHELL = [
        'features' => ['Everything IQP Farms does: buying, delivery, Farm World and selling', false],
        'haulage' => ['Haulage board: find a truck for farm produce', false],
        'ai' => ['AI farm advisor', false], 'journey' => ['Our story', false], 'export' => ['Export hub', false],
        'login' => ['Sign in', false], 'forgot' => ['Reset your password', true], 'reset' => ['Choose a new password', true],
        'register' => ['Create an account', false], 'dashboard' => ['Your account', true], 'contact' => ['Contact us', false],
        'cart' => ['Your cart', true], 'privacy' => ['Privacy policy', false], 'terms' => ['Terms of use', false],
        'tracking' => ['Track an order', false], 'notifications' => ['Notifications', true], 'messages' => ['Messages', true],
        'farmpass' => ['Bag QR records', true], 'iqpscore' => ['IQPScore', true], 'cropchain' => ['Bag QR records', true],
        'weather' => ['Farm weather: 7-day forecast with farm reminders', false], 'insurance' => ['Partner services', true], 'lend' => ['Partner services', true],
    ];

    public function __construct(
        private string $siteUrl,
        private MarketplaceService $market = new MarketplaceService(),
        private BlogRepository $blog = new BlogRepository(),
    ) {
        $this->siteUrl = rtrim($siteUrl, '/');
    }

    public static function pathForTab(string $tab, ?string $arg = null): string
    {
        if ($tab === 'order-detail' && $arg) return '/orders/' . rawurlencode($arg);
        return self::TAB_PATHS[$tab] ?? ('/' . $tab);
    }

    /**
     * @param array<string,string> $query
     * @return array{status:int,location?:string,title?:string,description?:string,canonical?:string,noindex?:bool,image?:?string,html?:string,jsonld?:array,route?:array}
     */
    public function resolve(string $path, array $query): array
    {
        $path = '/' . trim(rawurldecode($path), '/');

        // Old links: /?tab=shop, /index.html?tab=..., /products.php?slug=...
        if (isset($query['legacy'])) return $this->legacy((string)$query['legacy'], $query);
        if ($path === '/index.html' || ($path === '/' && isset($query['tab']))) {
            $tab = (string)($query['tab'] ?? 'home');
            $known = $tab === 'home' || isset(self::SHELL[$tab]) || in_array($tab, ['shop', 'marketplace', 'blog', 'order-detail', 'world3d'], true);
            $to = $known ? self::pathForTab($tab, isset($query['ref']) ? (string)$query['ref'] : null) : '/';
            // Keep other values (?pay=paid after a payment, ?q= for search) on the new address.
            $rest = array_diff_key($query, ['tab' => 1, 'ref' => 1, 'legacy' => 1]);
            return ['status' => 301, 'location' => $to . ($rest ? '?' . http_build_query($rest) : '')];
        }

        $seg = $path === '/' ? [] : explode('/', ltrim($path, '/'));
        $n = count($seg);
        $first = $seg[0] ?? '';

        if ($n === 0) return $this->home();
        if ($n === 1 && $first === 'shop') return $this->shop((string)($query['q'] ?? ''));
        if ($n === 2 && $first === 'shop') return $this->category($seg[1]);
        if ($n === 1 && $first === 'faq') return $this->faq();
        if ($n === 1 && $first === 'prices') return $this->prices();
        if ($n === 2 && $first === 'bag') return $this->bag($seg[1]);
        if ($n === 2 && $first === 'farm') return $this->farmJourney($seg[1]);
        if ($n === 1 && $first === 'farm') return $this->page('Farm journeys: farm updates from IQP sellers | IQP Farms', 'Farm updates that IQP sellers share from Facebook, Instagram, TikTok, YouTube and X.', '/farm', '<section class="ssr"><h1>Farm journeys</h1><p>Farm updates that IQP sellers share from their own social media.</p></section>', ['tab' => 'farm', 'arg' => null]);
        if ($n === 2 && $first === 'product') return $this->product($seg[1]);
        if ($n === 1 && $first === 'b2b') return $this->b2b();
        if ($n === 2 && $first === 'rfq') return $this->rfq($seg[1]);
        if ($n === 1 && $first === 'blog') return $this->blogList();
        if ($n === 2 && $first === 'blog') return $this->blogPost($seg[1]);
        if ($n === 1 && $first === 'farm-world') return $this->farmWorld();
        if ($first === 'orders' && $n <= 2) {
            // Private: nothing about the order is printed; the app loads it for its owner.
            return $this->shell('Your order', true, ['tab' => 'order-detail', 'arg' => $seg[1] ?? null], '/orders');
        }
        if ($n === 1 && isset(self::SHELL[$first])) {
            [$t, $noindex] = self::SHELL[$first];
            return $this->shell($t, $noindex, ['tab' => $first], '/' . $first);
        }
        return $this->notFound();
    }

    private function legacy(string $page, array $query): array
    {
        if ($page === 'products' && !empty($query['slug']) && preg_match('/^[a-z0-9-]{1,160}$/', (string)$query['slug'])) {
            return ['status' => 301, 'location' => '/product/' . $query['slug']];
        }
        if ($page === 'products' && isset($query['p']) && ctype_digit((string)$query['p'])) {
            // admin "View" links (/products.php?p=<id>); only live products have a public page
            $row = \DB::fetch("SELECT slug FROM products WHERE id=? AND status='active' AND slug<>''", [(int)$query['p']]);
            if ($row && preg_match('/^[a-z0-9-]{1,160}$/', (string)$row['slug'])) return ['status' => 301, 'location' => '/product/' . $row['slug']];
        }
        if ($page === 'blog') return ['status' => 301, 'location' => '/blog'];
        if ($page === 'marketplace') return ['status' => 301, 'location' => '/b2b'];
        return ['status' => 301, 'location' => '/shop'];
    }

    // ── Pages ──────────────────────────────────────────────

    private function home(): array
    {
        $items = array_slice($this->market->listProducts(null, null, 8, 'company'), 0, 8);
        $html = '<section class="ssr"><h1>Fresh from the farm. Paid through escrow.</h1>'
            . '<p>Buy Nigerian farm produce from IQP Farms and other sellers. Your money is held in escrow until you confirm delivery.</p>'
            . '<h2>Fresh from our sellers</h2>' . $this->productList($items)
            . '<p><a href="/shop">See everything in the shop</a> · <a href="/b2b">Buy in bulk</a> · <a href="/farm-world">Visit Farm World</a></p></section>';
        return $this->page('Buy Nigerian Farm Produce, Paid by Escrow | IQP Farms',
            'Buy cassava, yam, pepper, plantain, cocoa and more from IQP Farms in Ibadan and other Nigerian sellers. Payment is held in escrow until you confirm delivery.',
            '/', $html, ['tab' => 'home']);
    }

    /** Active categories that have at least one active product: [slug, name, count]. */
    private function liveCategories(): array
    {
        try {
            return \DB::fetchAll('SELECT c.id, c.slug, c.name, COUNT(p.id) AS n FROM categories c
                JOIN products p ON p.category_id = c.id AND p.status = "active"
                WHERE c.active = 1 GROUP BY c.id ORDER BY c.sort_order, c.name');
        } catch (\Throwable $e) {
            error_log('page categories: ' . $e->getMessage());
            return [];
        }
    }

    private function categoryBy(string $field, string $value): ?array
    {
        if (!in_array($field, ['slug', 'name'], true)) return null;
        try {
            return \DB::fetch('SELECT id, slug, name FROM categories WHERE active = 1 AND ' . $field . ' = ? LIMIT 1', [$value]) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function breadcrumbs(array $trail): array
    {
        $items = [];
        foreach (array_values($trail) as $i => [$name, $path]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $this->siteUrl . $path];
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    private function category(string $slug): array
    {
        $c = preg_match('/^[a-z0-9-]{1,60}$/', $slug) ? $this->categoryBy('slug', $slug) : null;
        if (!$c) return $this->notFound();
        $items = $this->market->listProductsInCategory((int)$c['id'], 120);
        $name = $c['name'];
        $sample = implode(', ', array_slice(array_unique(array_map(fn($p) => $p['name'], $items)), 0, 4));
        $html = '<section class="ssr"><h1>' . $this->e($name) . '</h1>'
            . ($items
                ? '<p>' . count($items) . ' ' . (count($items) === 1 ? 'listing' : 'listings') . ' from Nigerian sellers. Each shows its price per unit, minimum order and where it comes from. Payment is held in escrow until you confirm delivery.</p>'
                  . $this->productList($items)
                : '<p>Nothing is listed in this category right now.</p>')
            . '<p><a href="/shop">All categories</a> · <a href="/b2b">Need a large quantity? Post a bulk request</a></p></section>';
        $desc = $items
            ? 'Buy ' . mb_strtolower($name) . ' from Nigerian sellers on IQP Farms: ' . $sample . '. Price per unit and minimum order on each listing; pay through escrow.'
            : $name . ' on IQP Farms Marketplace. Nothing is listed right now; post a bulk request and sellers will quote.';
        $r = $this->page($name . ' for Sale in Nigeria | IQP Farms', $desc, '/shop/' . $c['slug'], $html, ['tab' => 'shop', 'arg' => $c['slug']]);
        $r['data'] = ['category' => ['slug' => $c['slug'], 'name' => $name]];
        $r['jsonld'] = [$this->breadcrumbs([['Home', '/'], ['Shop', '/shop'], [$name, '/shop/' . $c['slug']]])];
        if (!$items) $r['noindex'] = true;   // an empty category is a thin page
        return $r;
    }

    private function faq(): array
    {
        $qa = SiteContent::faq();
        $body = '';
        $entities = [];
        foreach ($qa as [$q, $a]) {
            $body .= '<h2>' . $this->e($q) . '</h2><p>' . $this->e($a) . '</p>';
            $entities[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
        }
        $html = '<section class="ssr"><h1>Questions and answers</h1>' . $body
            . '<p>More on payments: <a href="/blog/how-escrow-works-on-iqp-farms">how escrow works</a>. Still stuck? <a href="/contact">Contact us</a>.</p></section>';
        $r = $this->page('FAQ: Escrow, Payments and Selling | IQP Farms',
            'How escrow payments work on IQP Farms, when sellers are paid, what to do if an order goes wrong, bulk buying, fees and how to sell.',
            '/faq', $html, ['tab' => 'faq']);
        $r['jsonld'] = [['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities]];
        $r['data'] = ['faq' => $qa];
        return $r;
    }

    private function shop(string $q): array
    {
        $q = mb_substr(trim($q), 0, 80);
        $items = $this->market->listProducts($q !== '' ? $q : null, null, 60);
        $h1 = $q !== '' ? 'Shop: results for “' . $this->e($q) . '”' : 'Shop farm produce';
        $cats = '';
        foreach ($this->liveCategories() as $c) {
            $cats .= '<li><a href="/shop/' . $this->e($c['slug']) . '">' . $this->e($c['name']) . '</a> (' . (int)$c['n'] . ')</li>';
        }
        $html = '<section class="ssr"><h1>' . $h1 . '</h1>'
            . ($q === '' && $cats ? '<h2>Categories</h2><ul class="ssr-list">' . $cats . '</ul>' : '')
            . '<p>' . count($items) . ' products listed. Prices are per unit; each listing shows its minimum order.</p>'
            . ($items ? $this->productList($items) : '<p>No products match yet.</p>') . '</section>';
        $r = $this->page('Buy Farm Produce Online: Gari, Yam, Palm Oil | IQP Farms', 'Buy Nigerian farm produce online: gari, yam, cassava, palm oil, pepper, grains and more. Price per unit and minimum order on each listing; pay by escrow.', '/shop', $html, ['tab' => 'shop']);
        if ($q !== '') $r['noindex'] = true;
        return $r;
    }

    private function product(string $slug): array
    {
        $p = preg_match('/^[a-z0-9-]{1,160}$/', $slug) ? $this->market->getProductBySlug($slug) : null;
        if (!$p) return $this->notFound();
        $img = $p['image_path'] ? '/' . ltrim($p['image_path'], '/') : null;
        $price = '₦' . number_format((float)$p['price']) . ' per ' . $this->e($p['unit']);
        $facts = [
            'Price' => $price,
            'Minimum order' => $this->num($p['moq']) . ' ' . $this->e($p['unit']),
            'Seller' => $this->e($p['seller']),
            'Origin' => $this->e($p['origin']),
            'Category' => $this->e($p['cat']),
            'In stock' => $p['stock'] > 0 ? $this->num($p['stock']) . ' ' . $this->e($p['unit']) : 'Out of stock',
        ];
        if ($p['nafdac_badge'] && $p['nafdac_no']) $facts['NAFDAC number'] = $this->e($p['nafdac_no']) . ' (checked by IQP staff)';
        if ($p['reviews'] > 0 && $p['rating'] !== null) $facts['Rating'] = number_format((float)$p['rating'], 1) . ' from ' . (int)$p['reviews'] . ' reviews';
        $dl = '';
        foreach ($facts as $k => $v) $dl .= '<dt>' . $k . '</dt><dd>' . $v . '</dd>';
        $cat = $p['cat'] ? $this->categoryBy('name', (string)$p['cat']) : null;
        $html = '<article class="ssr ssr-product">'
            . ($img ? '<img src="' . $this->e($img) . '" alt="' . $this->e($p['name']) . '" width="800" height="600">' : '')
            . '<div><h1>' . $this->e($p['name']) . '</h1><dl>' . $dl . '</dl>'
            . ($p['description'] !== '' ? '<p>' . nl2br($this->e($p['description'])) . '</p>' : '')
            . '<p><a href="/shop">Back to the shop</a>' . ($cat ? ' · <a href="/shop/' . $this->e($cat['slug']) . '">More ' . $this->e(mb_strtolower($cat['name'])) . '</a>' : '') . '</p></div></article>';
        $desc = $p['name'] . ' from ' . $p['seller'] . ', ' . $p['origin'] . '. ₦' . number_format((float)$p['price']) . ' per ' . $p['unit'] . ', minimum order ' . $this->num($p['moq']) . ' ' . $p['unit'] . '. Pay through escrow on IQP Farms.';
        $ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'],
            'description' => $p['description'] ?: $desc, 'category' => $p['cat'],
            'offers' => ['@type' => 'Offer', 'priceCurrency' => 'NGN', 'price' => (string)$p['price'],
                'availability' => $p['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $this->siteUrl . '/product/' . $p['slug'], 'seller' => ['@type' => 'Organization', 'name' => $p['seller']]]];
        if ($img) $ld['image'] = $this->siteUrl . $img;
        if ($p['reviews'] > 0 && $p['rating'] !== null) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (string)$p['rating'], 'reviewCount' => (string)$p['reviews']];
        $ld['brand'] = ['@type' => 'Brand', 'name' => $p['seller']];
        $trail = [['Home', '/'], ['Shop', '/shop']];
        if ($cat) $trail[] = [$cat['name'], '/shop/' . $cat['slug']];
        $trail[] = [$p['name'], '/product/' . $p['slug']];
        $title = $p['name'] . ', per ' . $p['unit'] . ($p['origin'] ? ' from ' . $p['origin'] : '');
        if (mb_strlen($title) > 56) $title = $p['name'] . ', per ' . $p['unit'];
        $r = $this->page($title . ' | IQP Farms', $desc, '/product/' . $p['slug'], $html, ['tab' => 'product', 'arg' => $p['slug']], $img);
        $r['jsonld'] = [$ld, $this->breadcrumbs($trail)];
        return $r;
    }

    private function b2b(): array
    {
        $rows = $this->openRfqs(30);
        $list = '';
        foreach ($rows as $r) {
            $list .= '<li><a href="/rfq/' . (int)$r['id'] . '">' . $this->e($r['title']) . '</a> · '
                . $this->num($r['quantity']) . ' ' . $this->e($r['unit'] ?: 'MT')
                . ($r['delivery_state'] ? ' · delivery to ' . $this->e($r['delivery_state']) : '')
                . ' · ' . (int)$r['quotes'] . ' ' . ((int)$r['quotes'] === 1 ? 'quote' : 'quotes') . '</li>';
        }
        $html = '<section class="ssr"><h1>Bulk buying</h1>'
            . '<p>Post what you need and the quantity. Sellers send quotes, you pick one, and you pay through escrow like any other order.</p>'
            . '<h2>Open requests</h2>' . ($list ? '<ul>' . $list . '</ul>' : '<p>No open requests right now. Sign in to post the first one.</p>') . '</section>';
        return $this->page('Bulk buying and requests for quotes | IQP Farms', 'Post a request for farm produce in bulk, get quotes from Nigerian sellers, and pay the one you choose through escrow.', '/b2b', $html, ['tab' => 'marketplace']);
    }

    private function rfq(string $id): array
    {
        if (!ctype_digit($id)) return $this->notFound();
        $rows = $this->openRfqs(1, (int)$id);
        $r = $rows[0] ?? null;
        if (!$r) return $this->notFound();
        $facts = ['Quantity' => $this->num($r['quantity']) . ' ' . $this->e($r['unit'] ?: 'MT')];
        if ($r['target_price'] !== null) $facts['Target price'] = '₦' . number_format((float)$r['target_price']);
        if ($r['delivery_state']) $facts['Deliver to'] = $this->e($r['delivery_state']);
        if ($r['expires_at']) $facts['Open until'] = date('j M Y', strtotime($r['expires_at']));
        $facts['Quotes so far'] = (string)(int)$r['quotes'];
        $dl = '';
        foreach ($facts as $k => $v) $dl .= '<dt>' . $k . '</dt><dd>' . $v . '</dd>';
        $html = '<article class="ssr"><h1>' . $this->e($r['title']) . '</h1><dl>' . $dl . '</dl>'
            . ($r['description'] ? '<p>' . nl2br($this->e($r['description'])) . '</p>' : '')
            . '<p>Sellers: sign in to send a quote. <a href="/b2b">All open requests</a></p></article>';
        return $this->page($r['title'] . ' (request for quotes) | IQP Farms',
            'Request for quotes: ' . $r['title'] . ', ' . $this->num($r['quantity']) . ' ' . ($r['unit'] ?: 'MT') . '. Sellers can quote on IQP Farms.',
            '/rfq/' . (int)$r['id'], $html, ['tab' => 'marketplace', 'arg' => (string)(int)$r['id']]);
    }

    private function blogList(): array
    {
        $posts = $this->blog->listPublished();
        $list = '';
        foreach ($posts as $p) {
            $list .= '<li><a href="/blog/' . $this->e($p['slug']) . '">' . $this->e($p['title']) . '</a>'
                . ($p['published_at'] ? ' <small>' . date('j M Y', strtotime($p['published_at'])) . '</small>' : '')
                . ($p['excerpt'] ? '<br>' . $this->e($p['excerpt']) : '') . '</li>';
        }
        $html = '<section class="ssr"><h1>Blog</h1><p>Guides from IQP Farms on buying, selling and how this marketplace works.</p>'
            . ($list ? '<ul>' . $list . '</ul>' : '<p>No posts yet.</p>') . '</section>';
        return $this->page('Blog | IQP Farms', 'Guides from IQP Farms on buying and selling farm produce, escrow payments and market prices in Nigeria.', '/blog', $html, ['tab' => 'blog']);
    }

    private function blogPost(string $slug): array
    {
        $p = preg_match('/^[a-z0-9-]{1,160}$/', $slug) ? $this->blog->findPublished($slug) : null;
        if (!$p) return $this->notFound();
        $paras = '';
        foreach (preg_split("/\n\s*\n/", trim((string)$p['body'])) ?: [] as $para) $paras .= '<p>' . nl2br($this->e(trim($para))) . '</p>';
        $date = $p['published_at'] ? date('j M Y', strtotime($p['published_at'])) : '';
        $html = '<article class="ssr"><h1>' . $this->e($p['title']) . '</h1>'
            . ($date ? '<p><small>' . $date . ' · ' . $this->e($p['category']) . '</small></p>' : '') . $paras
            . '<p><a href="/blog">All posts</a></p></article>';
        $r = $this->page($p['title'] . ' | IQP Farms', $p['excerpt'] ?: mb_substr(strip_tags((string)$p['body']), 0, 155), '/blog/' . $p['slug'], $html, ['tab' => 'blog', 'arg' => $p['slug']]);
        $r['jsonld'] = [array_filter(['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $p['title'],
            'datePublished' => $p['published_at'] ? date('c', strtotime($p['published_at'])) : null,
            'dateModified' => $p['updated_at'] ? date('c', strtotime($p['updated_at'])) : null,
            'author' => ['@type' => 'Organization', 'name' => 'IQP Farms Limited'],
            'publisher' => ['@type' => 'Organization', 'name' => 'IQP Farms Limited']], fn($v) => $v !== null),
            $this->breadcrumbs([['Home', '/'], ['Blog', '/blog'], [$p['title'], '/blog/' . $p['slug']]])];
        return $r;
    }

    private function farmWorld(): array
    {
        $html = '<section class="ssr"><h1>Farm World</h1>'
            . '<p>Farm World is a 3D market town you can walk around in your browser. Where map data is available, streets and buildings come from OpenStreetMap. '
            . 'Stalls with a name belong to real sellers on IQP Farms; empty stalls say so. People with name tags are other visitors who are online now.</p>'
            . '<p>You can open a stall, see the seller’s products, message them, and buy through escrow without leaving the world.</p>'
            . '<p><a href="/world/">Enter Farm World</a></p></section>';
        return $this->page('Farm World: a 3D market of real sellers | IQP Farms', 'Walk or drive through a 3D market in your browser, visit real sellers’ stalls, and buy through escrow on IQP Farms.', '/farm-world', $html, ['tab' => 'world3d']);
    }

    private function shell(string $title, bool $noindex, array $route, string $path): array
    {
        $copy = SiteContent::pages()[ltrim($path, '/')] ?? null;
        if ($copy) {
            [$t, $d, $body] = $copy;
            $r = $this->page($t . ' | IQP Farms', $d, $path, '<section class="ssr">' . $body . '</section>', $route);
            $r['noindex'] = $noindex;
            return $r;
        }
        $r = $this->page($title . ' | IQP Farms', $title . ' on IQP Farms Marketplace, the Nigerian farm produce marketplace with escrow payments.', $path,
            '<section class="ssr"><h1>' . $this->e($title) . '</h1><p>Loading…</p></section>', $route);
        $r['noindex'] = $noindex;
        return $r;
    }

    private function notFound(): array
    {
        $r = $this->page('Page not found | IQP Farms', 'This page does not exist on IQP Farms Marketplace. It may have been removed or the link may be wrong.', '/',
            '<section class="ssr"><h1>Page not found</h1><p>This page does not exist or is no longer listed. <a href="/shop">Go to the shop</a> or <a href="/">the home page</a>.</p></section>',
            ['tab' => 'notfound']);
        $r['status'] = 404;
        $r['noindex'] = true;
        $r['canonical'] = null;
        return $r;
    }

    // ── Shell ──────────────────────────────────────────────

    public function render(array $page, string $shell): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // v15.30: WhatsApp, Facebook, Snapchat and others show the big picture on the first share only when its size is given
        $imgPath = $page['image'] ?: '/assets/images/og-home.jpg';
        $image = $this->siteUrl . $imgPath;
        $size = @getimagesize(dirname(__DIR__, 2) . parse_url($imgPath, PHP_URL_PATH));
        $head = '<title>' . $e($page['title']) . "</title>\n"
            . '  <meta name="description" content="' . $e($page['description']) . "\"/>\n"
            . (!empty($page['canonical']) ? '  <link rel="canonical" href="' . $e($this->siteUrl . ($page['canonical'] === '/' ? '/' : $page['canonical'])) . "\"/>\n" : '')
            . (!empty($page['noindex']) ? "  <meta name=\"robots\" content=\"noindex\"/>\n" : '')
            . '  <meta name="csrf-token" content="' . $e(csrfToken()) . "\"/>\n"
            . '  <meta property="og:site_name" content="IQP Farms Marketplace"/>' . "\n"
            . '  <meta property="og:type" content="' . (($page['route']['tab'] ?? '') === 'product' ? 'product' : 'website') . "\"/>\n"
            . '  <meta property="og:title" content="' . $e($page['title']) . "\"/>\n"
            . '  <meta property="og:description" content="' . $e($page['description']) . "\"/>\n"
            . (!empty($page['canonical']) ? '  <meta property="og:url" content="' . $e($this->siteUrl . $page['canonical']) . "\"/>\n" : '')
            . '  <meta property="og:image" content="' . $e($image) . "\"/>\n"
            . '  <meta property="og:image:secure_url" content="' . $e($image) . "\"/>\n"
            . ($size ? '  <meta property="og:image:type" content="' . $e($size['mime']) . "\"/>\n  <meta property=\"og:image:width\" content=\"" . (int)$size[0] . "\"/>\n  <meta property=\"og:image:height\" content=\"" . (int)$size[1] . "\"/>\n" : '')
            . '  <meta property="og:image:alt" content="' . $e($page['title']) . "\"/>\n"
            . '  <meta property="og:locale" content="en_NG"/>' . "\n"
            . '  <meta name="twitter:image" content="' . $e($image) . "\"/>\n"
            . "  <meta name=\"twitter:card\" content=\"summary_large_image\"/>\n";
        if (!empty($page['jsonld'])) {
            $blocks = array_is_list($page['jsonld']) ? $page['jsonld'] : [$page['jsonld']];
            foreach ($blocks as $ld) {
                $head .= '  <script type="application/ld+json">' . json_encode(array_filter($ld, fn($v) => $v !== null), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . "</script>\n";
            }
        }
        if (!empty($page['data'])) {
            // A JSON data block, not a script: the browser never runs it, so the CSP needs no 'unsafe-inline' (checkup F-04).
            $head .= '  <script type="application/json" id="iqp-data">' . json_encode($page['data'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . "</script>\n";
        }
        $head .= '  <script type="application/json" id="iqp-route">' . json_encode($page['route'] ?? ['tab' => 'home'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . "</script>\n";

        $out = preg_replace_callback('/<!--meta:start-->.*?<!--meta:end-->/s', fn() => $head, $shell, 1) ?? $shell;   // callback: "$1" in a title stays text
        // v15.4: the page text is for search engines and for when the app cannot start. People see a short loading screen
        // instead (#root > .ssr-boot in the app CSS); the text appears only if the app has not started after 8 seconds.
        $html = (string)($page['html'] ?? '');
        return str_replace('<!--ssr-->', $html !== '' ? '<div class="ssr-boot">' . $html . '</div>' : '', $out);
    }

    // ── Helpers ────────────────────────────────────────────

    /** v12: what a bag QR label opens: where the batch came from and the seller's updates. Not for search engines. */
    private function bag(string $code): array
    {
        try { $b = \IqpBox\Services\BagCodeService::publicView($code, true); } catch (\Throwable $e) { error_log('page bag: ' . $e->getMessage()); $b = null; }
        if (!$b) { $r = $this->notFound(); return $r; }
        $names = ['created' => 'Batch registered', 'packed' => 'Packed', 'shipped' => 'Dispatched', 'note' => 'Update', 'withdrawn' => 'Withdrawn by the seller'];
        $ev = '';
        foreach ($b['events'] as $e) $ev .= '<li><b>' . $this->e($names[$e['event']] ?? $e['event']) . '</b> · ' . $this->e(date('j M Y', strtotime($e['created_at']))) . ($e['detail'] ? ': ' . $this->e($e['detail']) : '') . '</li>';
        $html = '<section class="ssr"><h1>' . $this->e($b['product']) . ($b['batch_label'] ? ' · ' . $this->e($b['batch_label']) : '') . '</h1>'
            . ($b['status'] === 'withdrawn' ? '<p><b>This code was withdrawn by the seller. Ask them before using this produce.</b></p>' : '')
            . '<p>Grown at ' . $this->e($b['farm_location']) . '. Sold by ' . $this->e($b['seller']) . ($b['seller_verified'] ? ' (verified seller)' : '') . '.</p>'
            . '<p>Batch: ' . $this->num($b['quantity']) . ' ' . $this->e($b['unit']) . ' in ' . (int)$b['bags'] . ' bag(s).'
            . ($b['harvested_on'] ? ' Harvested ' . $this->e(date('j M Y', strtotime($b['harvested_on']))) . '.' : '') . ($b['packed_on'] ? ' Packed ' . $this->e(date('j M Y', strtotime($b['packed_on']))) . '.' : '') . '</p>'
            . '<h2>History</h2><ul>' . $ev . '</ul>'
            . '<p style="font-size:13px">These details are written by the seller. IQP Farms holds your payment in escrow until you confirm delivery.</p></section>';
        $r = $this->page($b['product'] . ' · bag ' . $b['code'] . ' | IQP Farms', 'Where this bag of ' . $b['product'] . ' came from.', '/bag/' . $b['code'], $html, ['tab' => 'bag', 'arg' => $b['code']]);
        $r['noindex'] = true; $r['data'] = ['bag' => $b];
        return $r;
    }

    /** v15.3: a seller's farm journey: their farm, their social pages and the posts they chose to show. */
    private function farmJourney(string $id): array
    {
        if (!ctype_digit($id)) return $this->notFound();
        try { $j = \IqpBox\Services\FarmJourneyService::view((int)$id); } catch (\Throwable $e) { error_log('page farm: ' . $e->getMessage()); $j = null; }
        if (!$j) return $this->notFound();
        $f = $j['farm'];
        $html = '<section class="ssr"><h1>' . $this->e($j['name']) . '\'s farm journey</h1>'
            . ($f ? '<p>Farm in ' . $this->e($f['lga']) . ', ' . $this->e($f['state']) . '. Grows ' . $this->e($f['crops']) . '.</p>' . ($f['about'] ? '<p>' . $this->e($f['about']) . '</p>' : '') : '')
            . '<ul>';
        foreach ($j['posts'] as $p) $html .= '<li><a href="' . $this->e($p['url']) . '" rel="nofollow noopener">' . $this->e($p['label']) . ($p['caption'] ? ': ' . $this->e($p['caption']) : '') . '</a></li>';
        $html .= '</ul></section>';
        $r = $this->page($j['name'] . '\'s farm journey | IQP Farms', 'Farm updates from ' . $j['name'] . ', a seller on IQP Farms.', '/farm/' . (int)$id, $html, ['tab' => 'farm', 'arg' => (string)(int)$id]);
        $r['data'] = ['journey' => $j];
        return $r;
    }

    /** v12: researched market prices with their sources (estimates are not shown). */
    private function prices(): array
    {
        try { $rows = \IqpBox\Services\PriceRecordService::latest(false); } catch (\Throwable $e) { error_log('page prices: ' . $e->getMessage()); $rows = []; }
        $how = ['quoted' => 'as published', 'derived' => 'worked out from a bag or tonne price', 'listing' => 'seller listing', 'checked' => 'checked by IQP staff'];
        $tr = ''; $data = [];
        foreach ($rows as $r) {
            $name = $r['status'] === 'active' ? '<a href="/product/' . $this->e($r['slug']) . '">' . $this->e($r['name']) . '</a>' : $this->e($r['name']);
            $src = $r['source_url'] ? '<a href="' . $this->e($r['source_url']) . '" rel="nofollow noopener" target="_blank">' . $this->e($r['source_title'] ?: 'source') . '</a>' : $this->e($r['basis']);
            $date = $r['source_date'] ? date('j M Y', strtotime($r['source_date'])) : '';
            $tr .= '<tr><td>' . $name . '</td><td>₦' . $this->num($r['market_price']) . ' per ' . $this->e($r['unit']) . '</td><td>' . $src
                . ($date ? ' (' . $this->e($date) . ')' : '') . ' · ' . $this->e($how[$r['confidence']] ?? $r['confidence']) . '</td></tr>';
            $data[] = ['name' => $r['name'], 'slug' => $r['slug'], 'live' => $r['status'] === 'active', 'category' => $r['category'], 'price' => (float)$r['market_price'],
                       'unit' => $r['unit'], 'confidence' => $r['confidence'], 'basis' => $r['basis'], 'source' => $r['source_title'], 'url' => $r['source_url'], 'date' => $r['source_date']];
        }
        // v15.27: the daily World Bank and WFP prices, in their own group and labelled for what they are
        try { $feed = \IqpBox\Services\MarketPriceFeed::officialRows(); } catch (\Throwable $e) { $feed = []; }
        foreach ($feed as $o) {
            $date = $o['date'] ? date('M Y', strtotime($o['date'])) : '';
            $tr .= '<tr><td>' . $this->e($o['crop']) . '</td><td>₦' . $this->num($o['price']) . ' per ' . $this->e($o['per']) . '</td><td><a href="' . $this->e($o['url'])
                . '" rel="nofollow noopener" target="_blank">' . $this->e($o['source']) . '</a>' . ($date ? ' (' . $this->e($date) . ')' : '') . ' · ' . $this->e($o['basis']) . '</td></tr>';
            $data[] = ['name' => $o['crop'], 'slug' => 'market-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($o['crop'])), 'live' => false, 'category' => 'Nigeria market averages',
                       'price' => $o['price'], 'unit' => $o['per'], 'confidence' => 'quoted', 'basis' => $o['basis'], 'source' => $o['source'], 'url' => $o['url'], 'date' => $o['date']];
        }
        $html = '<section class="ssr"><h1>Farm produce prices in Nigeria</h1>'
            . '<p>Market prices we checked for each product, with where each price came from and when. Prices move every week; this is a guide, not an offer.</p>'
            . ($tr ? '<table><thead><tr><th>Product</th><th>Market price</th><th>Source</th></tr></thead><tbody>' . $tr . '</tbody></table>' : '<p>No prices recorded yet.</p>')
            . '</section>';
        $r = $this->page('Farm Produce Prices in Nigeria Today: Garri, Beans, Yam, Pepper | IQP Farms',
            'Current Nigerian market prices for garri, beans, maize, yam, pepper, palm oil and more, each with its source and date.', '/prices', $html, ['tab' => 'prices']);
        $r['data'] = ['prices' => $data];
        return $r;
    }

    private function page(string $title, string $desc, string $canonical, string $html, array $route, ?string $image = null): array
    {
        return ['status' => 200, 'title' => $title, 'description' => mb_substr($desc, 0, 300), 'canonical' => $canonical,
            'noindex' => false, 'image' => $image, 'html' => $html, 'route' => $route];
    }

    /** @param list<array> $items */
    private function productList(array $items): string
    {
        if (!$items) return '<p>No products listed yet.</p>';
        $li = '';
        foreach ($items as $p) {
            $li .= '<li><a href="/product/' . $this->e($p['slug']) . '">' . $this->e($p['name']) . '</a> · ₦'
                . number_format((float)$p['price']) . ' per ' . $this->e($p['unit']) . ' · ' . $this->e($p['seller']) . ', ' . $this->e($p['origin']) . '</li>';
        }
        return '<ul class="ssr-list">' . $li . '</ul>';
    }

    /** @return list<array> public fields of open requests only (no buyer identity) */
    private function openRfqs(int $limit, ?int $id = null): array
    {
        try {
            return \DB::fetchAll(
                'SELECT r.id, r.title, r.description, r.quantity, r.unit, r.target_price, r.delivery_state, r.expires_at,
                        (SELECT COUNT(*) FROM rfq_quotes q WHERE q.rfq_id = r.id) AS quotes
                 FROM rfqs r WHERE r.status = "open" AND (r.expires_at IS NULL OR r.expires_at > NOW())'
                . ($id !== null ? ' AND r.id = ' . (int)$id : '') . ' ORDER BY r.created_at DESC LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable $e) {
            error_log('page rfq: ' . $e->getMessage());
            return [];
        }
    }

    private function e(mixed $s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function num(mixed $n): string
    {
        $f = (float)$n;
        return floor($f) == $f ? number_format($f) : rtrim(rtrim(number_format($f, 2), '0'), '.');
    }
}
