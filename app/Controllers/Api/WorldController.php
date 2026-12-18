<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Services\WorldService;
use IqpBox\Services\AdService;
use IqpBox\Services\WalletService;
use IqpBox\Services\ChatService;
use IqpBox\Services\RealtimeService;

final class WorldController
{
    public function __construct(private WorldService $world = new WorldService()) {}

    public function handle(string $action): void
    {
        try {
            match ($action) {
                'bootstrap'   => $this->bootstrap(),
                'cities'      => JsonResponse::success(['cities' => $this->world->cities()]),
                'city'        => $this->city(),
                'dir_search'  => JsonResponse::success(['results' => $this->world->directorySearch((string)($_GET['q'] ?? ''))]),
                'regions'     => JsonResponse::success($this->world->regions((string)($_GET['cc'] ?? 'NG'))),
                'stall'       => $this->stall(),
                'sync'        => $this->sync(),
                'chat_send'   => $this->chatSend(),
                'avatar_save' => $this->avatarSave(),
                'stall_claim' => $this->stallClaim(),
                'stall_release' => $this->stallRelease(),
                'search'      => $this->search(),
                'my_shop'     => JsonResponse::success($this->world->myShop($this->requireLogin())),
                'stall_update' => $this->stallUpdate(),
                'banner_set'  => $this->bannerSet(),
                'banner_clear' => $this->bannerClear(),
                'board_book'  => $this->boardBook(),
                'board_cancel' => $this->boardCancel(),
                'ad_event'    => $this->adEvent(),
                'ad_quote'    => JsonResponse::success(['quote' => AdService::quote((string)($_GET['placement'] ?? 'billboard'), (string)($_GET['tier'] ?? 'standard'), (int)($_GET['days'] ?? 7))]),
                'promo_book'  => $this->promoBook(),
                'promo_cancel' => $this->promoCancel(),
                'wallet'      => $this->wallet(),
                'dm_send'     => $this->dmSend(),
                'dm_photo_send' => $this->dmPhotoSend(),
                'dm_photo'    => $this->dmPhoto(),
                'report'      => $this->report(),
                'block'       => $this->block(),
                'rt_token'    => $this->rtToken(),
                'osm_detail'  => (function () { @set_time_limit(130); return JsonResponse::success(\IqpBox\Services\OsmDetailService::ensure((string)($_GET['slug'] ?? ''))); })(),
                'weather'     => JsonResponse::success(['weather' => \IqpBox\Services\WeatherService::forCity((int)($_GET['city_id'] ?? 0))]),
                'insights'    => JsonResponse::success($this->world->insights($this->requireLogin())),
                'offer'       => $this->offer(),
                'perf'        => $this->perf(),
                'movers'      => $this->movers(),
                'admin_pending' => $this->adminPending(),
                'admin_moderate' => $this->adminModerate(),
                'admin_ad_review' => $this->adminAdReview(),
                'admin_promo_end' => $this->adminPromoEnd(),
                default => JsonResponse::failure('Unknown action.', 400, [], ApiErrorCode::UNKNOWN_ACTION),
            };
        } catch (\InvalidArgumentException $e) {
            JsonResponse::validationFailure($e->getMessage());
        }
    }

    private function requireLogin(): array
    {
        $u = auth();
        if (!$u) JsonResponse::failure('Please sign in.', 401, [], ApiErrorCode::AUTH_REQUIRED);
        return $u;
    }

    private function bootstrap(): void
    {
        $u = auth();
        JsonResponse::success([
            'csrf_token' => csrfToken(),
            'user' => $u ? ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role'] ?? 'buyer', 'email' => (string)($u['email'] ?? ''), 'phone' => (string)($u['phone'] ?? '')] : null,
            'avatar' => $this->world->avatar($u ? (int)$u['id'] : null),
            'rt_url' => RealtimeService::publicUrl(),
            'chat' => ['fade' => ChatService::fadeSeconds(), 'keep' => ChatService::keepMinutes()],
        ]);
    }

    private function city(): void
    {
        $c = $this->world->city(trim((string)($_GET['slug'] ?? '')));
        if (!$c) JsonResponse::failure('City not found.', 404, [], ApiErrorCode::NOT_FOUND);
        JsonResponse::success(['city' => $c]);
    }

    private function stall(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $s = $this->world->stall($id);
        if (!$s) JsonResponse::failure('Stall not found.', 404, [], ApiErrorCode::NOT_FOUND);
        $u = auth();
        if (!$u || (int)$u['id'] !== (int)$s['seller_id']) { // count one visit per visitor per stall per 30 min; never the owner
            $seen = $_SESSION['wv'][$id] ?? 0;
            if (time() - (int)$seen > 1800) { $_SESSION['wv'][$id] = time(); $this->world->noteVisit($id); }
        }
        unset($s['featured_product_id'], $s['banner_status']);
        JsonResponse::success(['stall' => $s]);
    }

    /** v15.2: live IQP Riders and self-pickup trips in this city (see LiveMoversService for who sees what). */
    private function movers(): void
    {
        $u = auth(); session_write_close();
        JsonResponse::success(\IqpBox\Services\LiveMoversService::forCity((int)($_GET['city_id'] ?? 0), $u ? (int)$u['id'] : null));
    }

    private function sync(): void
    {
        verifyCsrf();
        $u = auth();
        $av = $this->world->avatar($u ? (int)$u['id'] : null);
        $sid = session_id();
        $key = $u ? 'u' . (int)$u['id'] : 'g' . substr(hash('sha256', $sid), 0, 12);
        $name = $u ? mb_substr(explode(' ', trim((string)$u['name']))[0], 0, 14) : 'Visitor ' . substr(hash('sha256', $sid), 0, 4);
        if ($u) \DB::run('DELETE FROM world_presence WHERE pkey=?', ['g' . substr(hash('sha256', $sid), 0, 12)]); // drop the guest ghost after sign-in
        session_write_close(); // do not hold the session lock during DB work
        JsonResponse::success($this->world->sync(
            $key, $u ? (int)$u['id'] : null, $name, $av,
            (int)($_POST['city_id'] ?? 0), (float)($_POST['x'] ?? 0), (float)($_POST['z'] ?? 0), (float)($_POST['ry'] ?? 0),
            (int)($_POST['since'] ?? 0), (int)($_POST['emote'] ?? 0), (int)($_POST['mv'] ?? 0), (int)($_POST['since_sale'] ?? 0), (int)($_POST['since_dm'] ?? 0),
            (string)($_POST['veh'] ?? ''), (float)($_POST['spd'] ?? 0)
        ) + ['fade' => \IqpBox\Services\ChatService::fadeSeconds()]);
    }

    private function chatSend(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $m = isset($_POST['market_id']) && $_POST['market_id'] !== '' ? (int)$_POST['market_id'] : null;
        $r = $this->world->sendChat($u, mb_substr(explode(' ', trim((string)$u['name']))[0], 0, 14), (int)($_POST['city_id'] ?? 0), $m, (string)($_POST['body'] ?? ''));
        JsonResponse::success(['sent' => true] + $r);
    }

    private function avatarSave(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        JsonResponse::success(['avatar' => $this->world->saveAvatar((int)$u['id'], (int)($_POST['skin'] ?? 0), (int)($_POST['outfit'] ?? 0), (int)($_POST['hat'] ?? 0))]);
    }

    private function stallClaim(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        JsonResponse::success(['stall' => $this->world->claimStall($u, (int)($_POST['market_id'] ?? 0), (int)($_POST['slot'] ?? -1), (string)($_POST['title'] ?? ''))]);
    }

    private function stallRelease(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $this->world->releaseStall($u, (int)($_POST['stall_id'] ?? 0));
        JsonResponse::success(['released' => true]);
    }

    private function search(): void
    {
        JsonResponse::success(['results' => $this->world->search((int)($_GET['city_id'] ?? 0), (string)($_GET['q'] ?? ''))]);
    }

    private function stallUpdate(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $f = (int)($_POST['featured_product_id'] ?? 0);
        JsonResponse::success(['stall' => $this->world->updateStall($u, (int)($_POST['stall_id'] ?? 0), (string)($_POST['title'] ?? ''), (string)($_POST['tagline'] ?? ''), (int)($_POST['theme'] ?? 0), $f > 0 ? $f : null)]);
    }

    private function bannerSet(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        if (empty($_FILES['image'])) throw new \InvalidArgumentException('Choose an image first.');
        JsonResponse::success($this->world->setBanner($u, (int)($_POST['stall_id'] ?? 0), $_FILES['image']));
    }

    private function bannerClear(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $this->world->clearBanner($u, (int)($_POST['stall_id'] ?? 0));
        JsonResponse::success(['cleared' => true]);
    }

    private function boardBook(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $p = (int)($_POST['product_id'] ?? 0);
        JsonResponse::success($this->world->bookBoard($u, (int)($_POST['market_id'] ?? 0), (int)($_POST['slot'] ?? -1), (string)($_POST['headline'] ?? ''), (string)($_POST['body'] ?? ''),
            $p > 0 ? $p : null, (int)($_POST['theme'] ?? 0), (int)($_POST['days'] ?? 7), !empty($_FILES['image']) ? $_FILES['image'] : null));
    }

    private function boardCancel(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $this->world->cancelBoard($u, (int)($_POST['id'] ?? 0));
        JsonResponse::success(['cancelled' => true]);
    }

    private function adEvent(): void
    {
        verifyCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $kind = in_array($_POST['kind'] ?? '', ['click', 'pclick'], true) ? $_POST['kind'] : 'view';
        if ($kind === 'pclick') { $key = 'p' . $id; if ($id > 0 && time() - (int)($_SESSION['wa'][$key] ?? 0) > 30) { $_SESSION['wa'][$key] = time(); AdService::countPromo('clicks', [$id]); $u = auth(); AdService::recordClick('promo', $id, $u ? (int)$u['id'] : null); } JsonResponse::success(['ok' => true]); }
        $key = $kind . $id; $last = (int)($_SESSION['wa'][$key] ?? 0);
        if ($id > 0 && time() - $last > ($kind === 'click' ? 30 : 600)) { // one view per visitor per 10 min, one click per 30 s: counts are honest, not inflatable by refresh
            $_SESSION['wa'][$key] = time();
            $this->world->adEvent($kind, $id);
        }
        JsonResponse::success(['ok' => true]);
    }

    private function promoBook(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $p = (int)($_POST['product_id'] ?? 0);
        JsonResponse::success(AdService::bookPromo($u, (string)($_POST['kind'] ?? ''), (int)($_POST['stall_id'] ?? 0), $p > 0 ? $p : null, (int)($_POST['days'] ?? 7)));
    }

    private function promoCancel(): void
    {
        verifyCsrf();
        AdService::cancelPromo($this->requireLogin(), (int)($_POST['id'] ?? 0));
        JsonResponse::success(['cancelled' => true]);
    }

    private function dmSend(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        $r = ChatService::sendDm($u, (int)($_POST['to'] ?? 0), (string)($_POST['body'] ?? ''), (int)($_POST['stall_id'] ?? 0) ?: null);
        RealtimeService::publishUser((int)($_POST['to'] ?? 0), ['t' => 'dm']);
        JsonResponse::success($r);
    }

    /** v14.9: send a photo in a private message (multipart field "photo"). */
    private function dmPhotoSend(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') JsonResponse::failure('Use POST.', 405, [], ApiErrorCode::VALIDATION_FAILED);
        verifyCsrf();
        $u = $this->requireLogin();
        $f = $_FILES['photo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
            $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
            JsonResponse::validationFailure(in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That photo is too large (8 MB at most).' : 'Choose a photo to send.');
        }
        $to = (int)($_POST['to'] ?? 0);
        $r = ChatService::sendDmPhoto($u, $to, (string)$f['tmp_name'], (int)($_POST['stall_id'] ?? 0) ?: null);
        RealtimeService::publishUser($to, ['t' => 'dm']);
        JsonResponse::success($r);
    }

    /** v14.9: show a private-message photo, only to the two people in that conversation. */
    private function dmPhoto(): void
    {
        $u = $this->requireLogin();
        $path = ChatService::dmPhotoPath((int)$u['id'], (int)($_GET['id'] ?? 0));
        if ($path === null) JsonResponse::failure('Not found.', 404, [], ApiErrorCode::NOT_FOUND);
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=900');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="photo.jpg"');
        readfile($path);
        exit;
    }

    /** One anonymous frame-rate report per visit (v12, WorldPerfService). Signed-in or not. */
    private function perf(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') JsonResponse::failure('Use POST.', 405, [], ApiErrorCode::VALIDATION_FAILED);
        verifyCsrf();
        \IqpBox\Services\WorldPerfService::record($_POST);
        JsonResponse::success(['ok' => true]);
    }

    private function report(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        ChatService::report((int)$u['id'], (string)($_POST['kind'] ?? 'chat'), (int)($_POST['id'] ?? 0), (string)($_POST['reason'] ?? ''));
        JsonResponse::success(['message' => 'Thanks. An admin will look at it. The message is kept for 7 days for review only.']);
    }

    private function block(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        ChatService::block((int)$u['id'], (int)($_POST['user_id'] ?? 0), ($_POST['on'] ?? '1') === '1');
        JsonResponse::success(['blocked' => ($_POST['on'] ?? '1') === '1']);
    }

    /** Short-lived signed ticket for the optional WebSocket server (realtime/server.js). */
    private function rtToken(): void
    {
        $u = auth(); $sid = session_id();
        $key = $u ? 'u' . (int)$u['id'] : 'g' . substr(hash('sha256', $sid), 0, 12);
        $name = $u ? mb_substr(explode(' ', trim((string)$u['name']))[0], 0, 14) : 'Visitor ' . substr(hash('sha256', $sid), 0, 4);
        JsonResponse::success(RealtimeService::token($key, $u ? (int)$u['id'] : 0, $name, $this->world->avatar($u ? (int)$u['id'] : null)));
    }

    /** Make an offer on a product: becomes a buyer request (RFQ) the seller sees in their dashboard. */
    private function offer(): void
    {
        verifyCsrf();
        $u = $this->requireLogin();
        JsonResponse::success($this->world->makeOffer($u, (int)($_POST['product_id'] ?? 0), (float)($_POST['qty'] ?? 0), (float)($_POST['price'] ?? 0), (string)($_POST['note'] ?? ''), (int)($_POST['stall_id'] ?? 0)));
    }

    private function wallet(): void
    {
        $u = $this->requireLogin();
        JsonResponse::success(['balance' => WalletService::balance((int)$u['id']), 'history' => WalletService::history((int)$u['id'])]);
    }

    private function requireAdmin(): array
    {
        $u = $this->requireLogin();
        if (!\IqpBox\Security\Permission::canFor($u, 'admin.access')) JsonResponse::failure('Admin only.', 403, [], ApiErrorCode::AUTH_FORBIDDEN);
        return $u;
    }

    private function adminPending(): void
    {
        $this->requireAdmin();
        JsonResponse::success($this->world->pendingImages());
    }

    private function adminAdReview(): void
    {
        verifyCsrf();
        $this->requireAdmin();
        $id = (int)($_POST['id'] ?? 0);
        if (($_POST['decision'] ?? '') === 'approve') { AdService::approveBoard($id); JsonResponse::success(['message' => 'Approved and live.']); }
        JsonResponse::success(['message' => AdService::rejectBoard($id, mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 120))]);
    }

    private function adminPromoEnd(): void
    {
        verifyCsrf();
        $this->requireAdmin();
        \DB::run("UPDATE world_promos SET status='ended', ends_at=NOW() WHERE id=? AND status='live'", [(int)($_POST['id'] ?? 0)]);
        JsonResponse::success(['ended' => true]);
    }

    private function adminModerate(): void
    {
        verifyCsrf();
        $this->requireAdmin();
        $this->world->moderate((string)($_POST['kind'] ?? ''), (int)($_POST['id'] ?? 0), ($_POST['decision'] ?? '') === 'approve');
        JsonResponse::success(['done' => true]);
    }
}
