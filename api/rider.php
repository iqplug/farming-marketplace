<?php
// v15.0 IQP Rider (app/Services/RiderService.php). Used by the rider app at /rider, the checkout page and order pages.
// GET  action=me                          rider status, totals, vehicles, rates, csrf token (signed-in users)
// GET  action=quote&lat&lng               rider fee for each seller in the buyer's cart
// GET  action=jobs&lat&lng                open deliveries near the rider (approved riders)
// GET  action=active                      the rider's current deliveries
// GET  action=earnings                    delivered jobs and payout balance
// GET  action=order&ref                   rider jobs of an order (its buyer, its sellers, staff)
// GET  action=pickup_point                the seller's pickup point
// GET  action=geocode&q                  address search (Nominatim via the server, cached)
// GET  action=track&ref                   the rider's live position on an order (its buyer, while the rider has the goods)
// GET  action=trip&lat&lng                the rider's stops in order, with one multi-stop directions link
// GET  action=doc&rider&which             a rider's ID photo or selfie (that rider or staff)
// POST action=apply                       id_type (nin, passport, drivers_licence, voters_card, national_id), id_number (or nin), vehicle, plate, state, lga, id_photo (file), selfie (file)
// POST action=online                      online 0|1, lat, lng
// POST action=ping                        lat, lng, accuracy (every ~15 s while the app is open)
// POST action=rate                        job, stars 1-5, comment (the buyer, after delivery)
// POST action=accept|release              job
// POST action=pickup                      job, code (seller's 4-digit pickup code)
// POST action=deliver                     job, code (buyer's 6-digit code), photo (file), lat, lng, accuracy
// POST action=pickup_point                lat, lng, address (sellers)
// POST action=review                      rider, decision approve|reject|suspend, reason (staff)
// POST action=settings                    base_fee, per_km, max_km, road_factor, max_active, large_base_fee, large_per_km (staff)
// GET  action=admin&status                applications / riders (staff); action=admin_jobs (staff)
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\RiderService as R;
use IqpBox\Services\RiderExtrasService as X;
use IqpBox\Security\RateLimiter;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
$num = fn(string $k) => isset($_REQUEST[$k]) && is_numeric($_REQUEST[$k]) ? (float)$_REQUEST[$k] : null;
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0); $staff = isAdmin();
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $isSeller = in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        switch ($action) {
            case 'me':
                $out(['success' => true, 'user' => ['id' => $uid, 'name' => $u['name'] ?? '', 'phone_ok' => R::phoneConfirmed($uid)], 'csrf_token' => csrfToken(), 'tiles' => R::tiles()] + R::me($uid));
            case 'quote':
                $out(['success' => true, 'sellers' => R::quoteCart($uid, $num('lat'), $num('lng')), 'settings' => R::settings()]);
            case 'jobs':
                $out(['success' => true, 'jobs' => R::fitsTrip($uid, R::openJobs($uid, $num('lat'), $num('lng')))]);
            case 'trip':
                $out(['success' => true] + R::trip($uid, $num('lat'), $num('lng')));
            case 'track':
                $out(['success' => true] + R::track(trim((string)($_GET['ref'] ?? '')), $uid, $staff));
            case 'active':
                $out(['success' => true, 'jobs' => R::active($uid)]);
            case 'earnings':
                $out(['success' => true, 'jobs' => R::earnings($uid), 'balance' => \IqpBox\Services\PayoutService::balance($uid), 'minimum' => \IqpBox\Services\PayoutService::minimum()] + R::me($uid));
            case 'order':
                $o = \DB::fetch('SELECT id, buyer_id FROM orders WHERE order_ref=?', [trim((string)($_GET['ref'] ?? ''))]);
                if (!$o) $out(['success' => false, 'message' => 'Order not found.'], 404);
                $mine = (int)$o['buyer_id'] === $uid || $staff || \DB::fetch('SELECT 1 x FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [(int)$o['id'], $uid]);
                if (!$mine) $out(['success' => false, 'message' => 'Order not found.'], 404);
                $jobs = R::forOrder((int)$o['id'], $uid, $staff);
                // a seller only sees their own job (and its pickup code)
                if (!$staff && (int)$o['buyer_id'] !== $uid) $jobs = array_values(array_filter($jobs, fn($j) => $j['seller_id'] === $uid));
                $out(['success' => true, 'jobs' => $jobs]);
            case 'collect_options':   // v15.2: cart sellers the buyer can collect from (they have a pickup point)
                $sids = array_map('intval', array_column(\DB::fetchAll('SELECT DISTINCT p.seller_id FROM cart c JOIN products p ON p.id=c.product_id WHERE c.user_id=? AND p.status="active"', [$uid]), 'seller_id'));
                $opts = [];
                foreach ($sids as $sid) { $pp = R::pickupPoint($sid); $opts[] = ['seller_id' => $sid, 'seller' => (string)(\DB::fetch('SELECT name FROM users WHERE id=?', [$sid])['name'] ?? ''), 'can' => (bool)$pp]; }
                $out(['success' => true, 'sellers' => $opts]);
            case 'heat':      // v15.7 busy areas for the rider's map
                $out(['success' => true, 'cells' => X::heat()]);
            case 'slots':     // v15.7 shifts
                $out(['success' => true] + X::slots($uid));
            case 'help':      // v15.7 the rider's help chat with IQP
                $out(['success' => true, 'messages' => X::supportThread($uid)]);
            case 'help_inbox':
                if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
                $out(['success' => true, 'threads' => X::supportInbox()]);
            case 'help_thread':
                if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
                $out(['success' => true, 'messages' => X::staffRead((int)($_GET['rider'] ?? 0))]);
            case 'geocode':   // v15.6: address search for the delivery-place and pickup-point maps
                if (!RateLimiter::hit('rider:geocode', (string)$uid, 40, 600)) $out(['success' => false, 'message' => 'Too many searches. Wait a few minutes or tap the map.'], 429);
                $out(['success' => true, 'results' => \IqpBox\Services\GeocodeService::search((string)($_GET['q'] ?? ''))]);
            case 'tiles':     // v15.4: map tile settings for the pick-on-map fallback at checkout
                $out(['success' => true, 'tiles' => R::tiles()]);
            case 'collect':   // v15.2 self-pickup trips on an order
                $out(['success' => true, 'collections' => \IqpBox\Services\SelfPickupService::forOrder(trim((string)($_GET['ref'] ?? '')), $uid, $staff), 'tiles' => R::tiles()]);
            case 'pickup_point':
                $out(['success' => true, 'point' => R::pickupPoint($uid)]);
            case 'doc':
                $p = R::docPath($uid, $staff, (int)($_GET['rider'] ?? 0), (string)($_GET['which'] ?? ''));
                if (!$p) $out(['success' => false, 'message' => 'Not found.'], 404);
                \IqpBox\Support\PrivatePhoto::send($p);
            case 'admin':
                if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
                $list = R::adminList((string)($_GET['status'] ?? 'applied'));
                if (!empty($_GET['nin']) && ($id = (int)$_GET['nin'])) $out(['success' => true, 'nin' => R::ninFor($id)]);
                $out(['success' => true, 'riders' => $list, 'settings' => R::settings(), 'vehicles' => R::VEHICLES, 'bonus' => X::bonusSettings()]);
            case 'admin_jobs':
                if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
                $out(['success' => true, 'jobs' => R::adminJobs()]);
        }
        $out(['success' => false, 'message' => 'Unknown action.'], 400);
    }

    verifyCsrf();
    if (!RateLimiter::hit('rider:' . $action, (string)$uid, in_array($action, ['online', 'ping', 'collect_ping'], true) ? 600 : 60, 3600)) $out(['success' => false, 'message' => 'Too many tries in the last hour. Try again later.'], 429);
    $job = (int)($_POST['job'] ?? 0);
    switch ($action) {
        case 'apply':
            $f = fn(string $k) => !empty($_FILES[$k]['tmp_name']) && is_uploaded_file($_FILES[$k]['tmp_name']) ? $_FILES[$k]['tmp_name'] : '';
            $out(['success' => true, 'message' => 'Thank you. The IQP team will check your ID and selfie, usually within 2 working days.'] + R::apply($uid, $_POST, $f('id_photo'), $f('selfie')));
        case 'online':
            R::setOnline($uid, ($_POST['online'] ?? '0') === '1', $num('lat'), $num('lng'));
            $out(['success' => true]);
        case 'collect_start':
            \IqpBox\Services\SelfPickupService::start($uid, (string)($_POST['ref'] ?? ''), (int)($_POST['seller_id'] ?? 0));
            $out(['success' => true, 'message' => 'Have a safe trip. Keep this page or Farm World open so the seller sees you coming.']);
        case 'collect_stop':
            \IqpBox\Services\SelfPickupService::stop($uid, (string)($_POST['ref'] ?? ''), (int)($_POST['seller_id'] ?? 0)); $out(['success' => true, 'message' => 'Stopped sharing your location.']);
        case 'collect_ping':
            \IqpBox\Services\SelfPickupService::ping($uid, $num('lat'), $num('lng')); $out(['success' => true]);
        case 'collect_done':
            \IqpBox\Services\SelfPickupService::collect($uid, (string)($_POST['ref'] ?? ''), (string)($_POST['code'] ?? ''));
            $out(['success' => true, 'message' => 'Handed over. The buyer\'s payment is released on the usual schedule.']);
        case 'ping':
            R::ping($uid, $num('lat'), $num('lng'), $num('accuracy')); $out(['success' => true]);
        case 'rate':
            R::rate($uid, $job, (int)($_POST['stars'] ?? 0), (string)($_POST['comment'] ?? '')); $out(['success' => true, 'message' => 'Thank you for rating your rider.']);
        case 'ready':     // v15.8 the seller packed the goods: riders are offered the delivery one at a time
            \IqpBox\Services\RiderDispatchService::ready($uid, $job); $out(['success' => true, 'message' => 'Marked ready. IQP is offering it to the nearest rider now.']);
        case 'decline':
            \IqpBox\Services\RiderDispatchService::decline($uid, $job); $out(['success' => true, 'message' => 'Passed on. It goes to the next rider.']);
        case 'self_deliver':
            $fee = \IqpBox\Services\RiderDispatchService::sellerDelivers($uid, $job); $out(['success' => true, 'message' => 'Thank you. The buyer got the ₦' . number_format($fee, 2) . ' rider fee back. Hand over the goods with the buyer\'s code.']);
        case 'tip':       // v15.7 the buyer tips the rider from their wallet
            $out(['success' => true, 'message' => 'Thank you! Your tip went to the rider.'] + X::tip($uid, $job, (float)($_POST['amount'] ?? 0)));
        case 'book':
            X::book($uid, (string)($_POST['start'] ?? '')); $out(['success' => true, 'message' => 'Shift booked. Go online at the start; riders on shift see new deliveries sooner.'] + X::slots($uid));
        case 'unbook':
            X::unbook($uid, (string)($_POST['start'] ?? '')); $out(['success' => true, 'message' => 'Shift cancelled.'] + X::slots($uid));
        case 'auto':
            X::setAuto($uid, ($_POST['on'] ?? '0') === '1'); $out(['success' => true, 'message' => ($_POST['on'] ?? '0') === '1' ? 'Automatic accept is on: deliveries within 5 km are taken for you while you are online.' : 'Automatic accept is off.']);
        case 'licence':
            X::setLicence($uid, trim((string)($_POST['expires'] ?? ''))); $out(['success' => true, 'message' => 'Licence date saved.']);
        case 'help_send':
            X::supportSend($uid, (string)($_POST['body'] ?? ''), (int)($_POST['job'] ?? 0) ?: null); $out(['success' => true, 'messages' => X::supportThread($uid)]);
        case 'help_reply':
            if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
            $rid = (int)($_POST['rider'] ?? 0); X::supportSend($rid, (string)($_POST['body'] ?? ''), null, $uid); $out(['success' => true, 'messages' => X::staffRead($rid)]);
        case 'bonus_settings':
            if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
            $out(['success' => true, 'bonus' => X::saveBonusSettings($_POST, $uid), 'message' => 'Bonus settings saved.']);
        case 'accept':
            R::accept($uid, $job); $out(['success' => true, 'message' => 'It is yours. Go to the pickup point.', 'jobs' => R::active($uid)]);
        case 'release':
            R::release($uid, $job); $out(['success' => true, 'message' => 'Given back. Another rider can take it.']);
        case 'pickup':
            R::pickup($uid, $job, (string)($_POST['code'] ?? '')); $out(['success' => true, 'message' => 'Collected. Take it to the buyer.', 'jobs' => R::active($uid)]);
        case 'deliver':
            $photo = !empty($_FILES['photo']['name']) ? uploadImage($_FILES['photo'], 'handover') : null;
            if (!empty($_FILES['photo']['name']) && !$photo) $out(['success' => false, 'message' => 'The photo could not be used. Send a JPG, PNG or WebP under 5 MB.'], 422);
            $res = R::deliver($uid, $job, (string)($_POST['code'] ?? ''), $photo, $num('lat'), $num('lng'), $num('accuracy'));
            $out(['success' => true, 'status' => $res, 'message' => $res === 'delivered' ? 'Delivered. Your fee is in your earnings.' : 'Photo saved. You are paid when the buyer confirms delivery.']);
        case 'pickup_point':
            if (!$isSeller) $out(['success' => false, 'message' => 'Pickup points are for sellers.'], 403);
            $out(['success' => true, 'point' => R::setPickupPoint($uid, $num('lat'), $num('lng'), (string)($_POST['address'] ?? '')), 'message' => 'Saved. Buyers near you can now choose IQP Rider.']);
        case 'review':
            if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
            $rid = (int)($_POST['rider'] ?? 0); $d = (string)($_POST['decision'] ?? '');
            if ($d === 'suspend') R::suspend($uid, $rid, (string)($_POST['reason'] ?? ''));
            else R::review($uid, $rid, $d === 'approve', (string)($_POST['reason'] ?? ''));
            $out(['success' => true, 'message' => 'Saved.']);
        case 'settings':
            if (!$staff) $out(['success' => false, 'message' => 'Staff only.'], 403);
            $out(['success' => true, 'settings' => R::saveSettings($_POST, $uid), 'message' => 'Rates saved.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\RuntimeException $e) { if (str_contains($e->getMessage(), 'Address search')) $out(['success' => false, 'message' => $e->getMessage()], 503); error_log('api/rider: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
catch (\Throwable $e) { error_log('api/rider: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
