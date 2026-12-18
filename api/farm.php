<?php
// v13 C1 farm page (app/Services/FarmProfileService.php).
// GET ?seller_id=N (anyone; null until the seller fills it in)   POST action=save | add_photo (photo file, caption) | remove_photo id
// v15.3 farm journey: GET ?action=journey&seller_id=N (anyone)   POST action=journey_add url caption | journey_remove id | journey_links facebook instagram tiktok youtube x
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\FarmProfileService as FP;
use IqpBox\Services\FarmJourneyService as FJ;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'journeys') $out(['success' => true, 'sellers' => FJ::listing()]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'journey') $out(['success' => true, 'journey' => FJ::view((int)($_GET['seller_id'] ?? 0)), 'platforms' => FJ::PLATFORMS]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') $out(['success' => true, 'farm' => FP::view((int)($_GET['seller_id'] ?? 0))]);
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0); verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('farm', (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save') { FP::save($uid, ['state' => $_POST['state'] ?? '', 'lga' => $_POST['lga'] ?? '', 'crops' => $_POST['crops'] ?? '', 'about' => $_POST['about'] ?? '', 'harvest_months' => array_filter(explode(',', (string)($_POST['harvest_months'] ?? '')))]); $out(['success' => true, 'message' => 'Farm page saved.', 'farm' => FP::view($uid)]); }
    if ($action === 'add_photo') {
        $p = !empty($_FILES['photo']['name']) ? uploadImage($_FILES['photo'], 'farm') : null;
        if (!$p) $out(['success' => false, 'message' => 'Send a JPG, PNG or WebP photo under 5 MB.'], 422);
        FP::addPhoto($uid, $p, (string)($_POST['caption'] ?? '')); $out(['success' => true, 'message' => 'Photo added.', 'farm' => FP::view($uid)]);
    }
    if ($action === 'remove_photo') { FP::removePhoto($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Photo removed.', 'farm' => FP::view($uid)]); }
    if ($action === 'journey_add') $out(['success' => true, 'message' => 'Added to your farm journey.', 'journey' => FJ::add($uid, (string)($_POST['url'] ?? ''), (string)($_POST['caption'] ?? ''))]);
    if ($action === 'journey_remove') $out(['success' => true, 'message' => 'Removed.', 'journey' => FJ::remove($uid, (int)($_POST['id'] ?? 0))]);
    if ($action === 'journey_links') $out(['success' => true, 'message' => 'Your pages are saved.', 'journey' => FJ::setLinks($uid, $_POST)]);
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/farm: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
