<?php
/**
 * SocialGem Ads Platform — Campaigns, Ad Sets & Creatives CRUD API
 * Supports: list | get | create | update_status | delete | upload_media
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/VectorMatcher.php';
require_once dirname(__DIR__) . '/includes/AudienceEstimator.php';
require_once dirname(__DIR__) . '/includes/ImageOptimizer.php';
require_once dirname(__DIR__) . '/includes/ModerationAI.php';

$account = SGAuth::requireAuthJson();
$conn = SGDB::conn();
$accountId = (int)$account['id'];
$isAdmin = SGAuth::isAdmin($account);

$method = $_SERVER['REQUEST_METHOD'];
$input = SGDB::readJsonInput();
$action = strtolower(trim((string)($_GET['action'] ?? ($_POST['action'] ?? ($input['action'] ?? ($method === 'GET' ? 'list' : 'create'))))));

// Upload Creative Media (Multipart)
if ($action === 'upload_media' && $method === 'POST') {
    SGAuth::requireCsrfJson();
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        SGDB::jsonResponse(['success' => false, 'error' => 'No valid media file uploaded.'], 422);
    }
    $cfg = SGDB::config()['uploads'];
    $file = $_FILES['file'];
    if ($file['size'] > $cfg['max_bytes']) {
        SGDB::jsonResponse(['success' => false, 'error' => 'File exceeds 10 MB limit.'], 422);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($cfg['allowed_mime'][$mime])) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Allowed formats: JPG, PNG, WebP, GIF, MP4.'], 422);
    }
    $ext = $cfg['allowed_mime'][$mime];
    if (!is_dir($cfg['dir'])) {
        @mkdir($cfg['dir'], 0755, true);
    }
    $filename = 'ad_' . $accountId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = rtrim($cfg['dir'], '/') . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Failed to save uploaded file.'], 500);
    }
    $mediaType = str_starts_with($mime, 'video/') ? 'video' : 'image';
    // Automatically compress & convert uploaded images to WebP when GD supports it
    if ($mediaType === 'image' && $ext !== 'gif') {
        $baseNoExt = preg_replace('/\.[^.]+$/', '', $dest);
        $webp = ImageOptimizer::optimizeToWebp($dest, $baseNoExt, 1200, 82);
        if ($webp && is_file($webp)) {
            if ($webp !== $dest) @unlink($dest);
            $filename = basename($webp);
        }
    }
    $cdn = rtrim((string)SGDB::setting('cdn_base_url', ''), '/');
    $publicUrl = ($cdn !== '' ? $cdn . '/' : '') . rtrim($cfg['public_path'], '/') . '/' . $filename;
    SGDB::jsonResponse(['success' => true, 'url' => $publicUrl, 'media_type' => $mediaType]);
}

// List Campaigns with Creative summary
if ($action === 'list') {
    $statusFilter = trim((string)($_GET['status'] ?? ''));
    $where = "c.account_id = $accountId";
    if ($statusFilter !== '' && $statusFilter !== 'all') {
        $safe = $conn->real_escape_string($statusFilter);
        $where .= " AND c.status = '$safe'";
    }

    $res = $conn->query("
        SELECT
            c.*,
            (SELECT COUNT(*) FROM ad_creatives cr WHERE cr.campaign_id = c.id) AS creatives_count,
            (SELECT review_status FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS latest_review_status,
            (SELECT review_note FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS latest_review_note,
            (SELECT format FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS format,
            (SELECT headline FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS headline,
            (SELECT media_url FROM ad_creatives cr WHERE cr.campaign_id = c.id ORDER BY cr.id DESC LIMIT 1) AS media_url,
            (SELECT billing_model FROM ad_sets s WHERE s.campaign_id = c.id ORDER BY s.id DESC LIMIT 1) AS billing_model,
            (SELECT bid_amount_usd FROM ad_sets s WHERE s.campaign_id = c.id ORDER BY s.id DESC LIMIT 1) AS bid_amount_usd,
            (SELECT estimated_reach FROM ad_sets s WHERE s.campaign_id = c.id ORDER BY s.id DESC LIMIT 1) AS estimated_reach
        FROM ad_campaigns c
        WHERE $where
        ORDER BY c.id DESC
    ");
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    SGDB::jsonResponse(['success' => true, 'campaigns' => $rows]);
}

// Search Open Journals (for Follow Journal objective)
if ($action === 'search_journals') {
    $q = trim((string)($_GET['q'] ?? ''));
    $ownerUid = $conn->real_escape_string((string)$account['user_socialgem_id']);
    $where = "f.is_open = 1";
    if ($q !== '') {
        $like = '%' . $conn->real_escape_string($q) . '%';
        $where .= " AND (f.name LIKE '$like' OR f.username LIKE '$like')";
    }
    $res = @$conn->query("
        SELECT f.id, f.name, f.username, f.color, f.cover_image, f.description,
               (f.user_socialgem_id = '$ownerUid') AS is_mine,
               (SELECT COUNT(*) FROM folder_followers ff WHERE ff.folder_id = f.id AND ff.status = 'active') AS follower_count
        FROM folders f
        WHERE $where
        ORDER BY is_mine DESC, follower_count DESC, f.id DESC
        LIMIT 25
    ");
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    SGDB::jsonResponse(['success' => true, 'journals' => $rows]);
}

// Get Single Campaign Full Detail
if ($action === 'get') {
    $cid = (int)($_GET['id'] ?? 0);
    $stmt = $conn->prepare("SELECT * FROM ad_campaigns WHERE id = ? " . ($isAdmin ? '' : "AND account_id = $accountId") . " LIMIT 1");
    $stmt->bind_param('i', $cid);
    $stmt->execute();
    $camp = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$camp) SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);

    $sRes = $conn->query("SELECT * FROM ad_sets WHERE campaign_id = $cid ORDER BY id DESC LIMIT 1");
    $adSet = $sRes ? $sRes->fetch_assoc() : null;
    $cRes = $conn->query("SELECT * FROM ad_creatives WHERE campaign_id = $cid ORDER BY id DESC");
    $creatives = $cRes ? $cRes->fetch_all(MYSQLI_ASSOC) : [];

    SGDB::jsonResponse(['success' => true, 'campaign' => $camp, 'ad_set' => $adSet, 'creatives' => $creatives]);
}

// Mutating actions require CSRF
SGAuth::requireCsrfJson();

// Create Complete Campaign + Ad Set + Creative in 1 Atomic Transaction
if ($action === 'create' && $method === 'POST') {
    $settings = SGDB::settings();

    // Campaign
    $campName   = trim((string)($input['campaign_name'] ?? ''));
    $objective  = in_array($input['objective'] ?? '', ['awareness','traffic','engagement','journal_follows'], true) ? $input['objective'] : 'traffic';
    $budgetType = in_array($input['budget_type'] ?? '', ['daily','lifetime'], true) ? $input['budget_type'] : 'daily';
    $dailyBudget = max((float)($settings['min_daily_budget_usd'] ?? 5), (float)($input['daily_budget_usd'] ?? 10));
    $lifetimeBudget = isset($input['lifetime_budget_usd']) && $input['lifetime_budget_usd'] !== ''
        ? max((float)($settings['min_lifetime_budget_usd'] ?? 15), (float)$input['lifetime_budget_usd'])
        : null;
    $startAt = !empty($input['start_at']) ? date('Y-m-d H:i:s', strtotime($input['start_at'])) : null;
    $endAt   = !empty($input['end_at']) ? date('Y-m-d H:i:s', strtotime($input['end_at'])) : null;
    $pacing  = in_array($input['pacing_mode'] ?? '', ['standard','accelerated'], true) ? $input['pacing_mode'] : 'standard';
    $saveDraft = !empty($input['save_as_draft']);

    // Ad Set / Targeting — CPC & CPM only (CPA removed); Tidings placement ALWAYS ON
    $billingModel = ($input['billing_model'] ?? 'cpc') === 'cpm' ? 'cpm' : 'cpc';
    $bidStrategy  = in_array($input['bid_strategy'] ?? '', ['manual','auto_lowest_cost','target_cap'], true) ? $input['bid_strategy'] : 'manual';
    $floorKey = 'min_' . $billingModel . '_usd';
    $minBid = (float)($settings[$floorKey] ?? 0.08);
    $bidAmount = max($minBid, (float)($input['bid_amount_usd'] ?? $minBid));
    $freqCapDay = max(1, min(10, (int)($input['frequency_cap_day'] ?? 3)));
    $audienceMode = in_array($input['audience_mode'] ?? '', ['broad','targeted','lookalike'], true) ? $input['audience_mode'] : 'targeted';
    $allowedPlacements = ['tidings', 'socialgem_app', 'publisher_network'];
    $placements = array_values(array_intersect(
        $allowedPlacements,
        array_map('strtolower', array_map('trim', (array)($input['placements'] ?? [])))
    ));
    if (!in_array('tidings', $placements, true)) {
        array_unshift($placements, 'tidings'); // Tidings can NEVER be turned off
    }

    $interestIds = array_values(array_unique(array_filter(array_map('intval', (array)($input['interest_ids'] ?? [])), fn($v) => $v > 0)));
    $countries   = array_values(array_filter(array_map('strtoupper', array_map('trim', (array)($input['countries'] ?? [])))));
    $cities      = array_values(array_filter(array_map('trim', (array)($input['cities'] ?? []))));
    $moods       = array_values(array_filter(array_map('trim', (array)($input['moods'] ?? []))));
    $watching    = array_values(array_filter(array_map('trim', (array)($input['watching'] ?? []))));
    $listening   = array_values(array_filter(array_map('trim', (array)($input['listening'] ?? []))));
    $traveling   = array_values(array_filter(array_map('trim', (array)($input['traveling'] ?? []))));
    $playing     = array_values(array_filter(array_map('trim', (array)($input['playing'] ?? []))));
    $devices     = array_values(array_filter(array_map('strtolower', array_map('trim', (array)($input['devices'] ?? [])))));
    $lat         = isset($input['lat']) && $input['lat'] !== '' && is_numeric($input['lat']) ? (float)$input['lat'] : null;
    $lng         = isset($input['lng']) && $input['lng'] !== '' && is_numeric($input['lng']) ? (float)$input['lng'] : null;
    $radiusKm    = isset($input['radius_km']) && $input['radius_km'] !== '' ? max(5, min(2000, (int)$input['radius_km'])) : null;
    $semanticPrompt = trim((string)($input['semantic_prompt'] ?? ''));

    // Creative — Supports selecting Story Ad, Interstitial, or BOTH (default)
    $rawFormats = isset($input['formats']) && is_array($input['formats'])
        ? $input['formats']
        : [($input['format'] ?? 'story_ad')];
    $formats = array_values(array_unique(array_intersect(
        ['story_ad', 'interstitial'],
        array_map('strtolower', array_map('trim', $rawFormats))
    )));
    if (empty($formats)) {
        $formats = ['story_ad', 'interstitial'];
    }
    $headline    = trim((string)($input['headline'] ?? ''));
    $body        = trim((string)($input['body'] ?? ''));
    $ctaText     = trim((string)($input['cta_text'] ?? 'Learn More'));
    $ctaUrl      = trim((string)($input['cta_url'] ?? ''));
    $mediaUrl    = trim((string)($input['media_url'] ?? ''));
    $mediaType   = in_array($input['media_type'] ?? '', ['none','image','video'], true) ? $input['media_type'] : ($mediaUrl !== '' ? 'image' : 'none');
    $brandName   = trim((string)($input['brand_name'] ?? ($account['business_name'] ?: $account['display_name'] ?: 'Sponsor')));
    $brandHandle = '';
    $brandColor  = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($input['brand_color'] ?? '')) ? $input['brand_color'] : '#007AFF';
    $brandAvatar = trim((string)($input['brand_avatar'] ?? ($account['avatar_url'] ?: 'https://socialgem.org/logo.jpg')));
    $promotedFolderId = !empty($input['promoted_folder_id']) ? (int)$input['promoted_folder_id'] : null;
    $moodTag     = trim((string)($input['mood_tag'] ?? ''));
    $musicTrackId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($input['music_track_id'] ?? '')));

    // When objective is Follow Journal, use the selected Open Journal's details & skip URL requirement
    if ($objective === 'journal_follows') {
        if (!$promotedFolderId) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Please select an Open Journal to promote.'], 422);
        }
        $jStmt = $conn->prepare("SELECT id, name, username, color, cover_image, description FROM folders WHERE id = ? AND is_open = 1 LIMIT 1");
        $jStmt->bind_param('i', $promotedFolderId);
        $jStmt->execute();
        $jRow = $jStmt->get_result()->fetch_assoc();
        $jStmt->close();
        if (!$jRow) {
            SGDB::jsonResponse(['success' => false, 'error' => 'Selected Open Journal was not found.'], 422);
        }
        $brandName   = $jRow['name'] ?: $brandName;
        $brandHandle = ltrim(trim((string)($jRow['username'] ?: preg_replace('/[^a-z0-9_]+/i', '', strtolower($brandName)))), '@');
        if (!empty($jRow['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $jRow['color'])) {
            $brandColor = $jRow['color'];
        }
        if ($mediaUrl === '' && !empty($jRow['cover_image'])) {
            $mediaUrl = $jRow['cover_image'];
            $mediaType = 'image';
        }
        $ctaText = 'Follow Journal';
        $ctaUrl  = 'https://socialgem.net/journal/' . $promotedFolderId;
    }

    // Validate
    if ($campName === '' || $headline === '' || $body === '') {
        SGDB::jsonResponse(['success' => false, 'error' => 'Campaign name, headline, and ad copy are required.'], 422);
    }
    if ($objective !== 'journal_follows' && ($ctaUrl === '' || !filter_var($ctaUrl, FILTER_VALIDATE_URL))) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Enter a valid destination URL starting with https://'], 422);
    }
    $displayUrl = $objective === 'journal_follows'
        ? ('socialgem.net/@' . ($brandHandle ?: 'journal'))
        : (parse_url($ctaUrl, PHP_URL_HOST) ?: 'socialgem.net');

    // Generate 768-dim targeting + creative embeddings (Gemini API or interest centroid fallback)
    $targetingVec = VectorMatcher::embedText($semanticPrompt, $interestIds);
    $creativeVec  = VectorMatcher::embedText($headline . ' ' . $body . ' ' . $moodTag, $interestIds);
    $targetingEmbJson = $targetingVec ? json_encode($targetingVec) : null;
    $creativeEmbJson  = $creativeVec ? json_encode($creativeVec) : null;

    // Live Audience estimate snapshot
    $est = AudienceEstimator::estimate([
        'interest_ids'    => $interestIds,
        'moods'           => $moods,
        'watching'        => $watching,
        'listening'       => $listening,
        'traveling'       => $traveling,
        'playing'         => $playing,
        'lat'             => $lat,
        'lng'             => $lng,
        'radius_km'       => $radiusKm ?: 50,
        'placements'      => $placements,
        'audience_mode'   => $audienceMode,
        'billing_model'   => $billingModel,
        'daily_budget_usd'=> $dailyBudget,
        'semantic_prompt' => $semanticPrompt,
    ]);

    $aiEval = ModerationAI::evaluate($headline, $body, $ctaUrl);
    $autoApprove = ((int)($account['is_verified'] ?? 0) === 1 && ($settings['auto_approve_verified'] ?? '0') === '1' && empty($aiEval['flags']));
    $campStatus = $saveDraft ? 'draft' : ($aiEval['auto_reject'] ? 'rejected' : ($autoApprove ? 'active' : 'pending_review'));
    $reviewStatus = $saveDraft ? 'draft' : ($aiEval['auto_reject'] ? 'rejected' : ($autoApprove ? 'approved' : 'pending'));

    $conn->begin_transaction();
    try {
        $cStmt = $conn->prepare("
            INSERT INTO ad_campaigns
            (account_id, name, objective, status, budget_type, daily_budget_usd, lifetime_budget_usd, start_at, end_at, pacing_mode)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $cStmt->bind_param('issssddsss', $accountId, $campName, $objective, $campStatus, $budgetType, $dailyBudget, $lifetimeBudget, $startAt, $endAt, $pacing);
        $cStmt->execute();
        $campaignId = (int)$cStmt->insert_id;
        $cStmt->close();

        $adSetName = $campName . ' — Ad Set 1';
        $pJson = json_encode($placements);
        $iJson = json_encode($interestIds);
        $coJson = json_encode($countries);
        $ciJson = json_encode($cities);
        $mJson = json_encode($moods);
        $wJson = json_encode($watching);
        $lJson = json_encode($listening);
        $trJson = json_encode($traveling);
        $plJson = json_encode($playing);
        $dJson = json_encode($devices);
        $estReach = (int)$est['estimated_reach'];
        $estCpm = (float)$est['suggested_cpm_range'][0];
        $estCpc = (float)$est['suggested_cpc_range'][0];

        $sStmt = $conn->prepare("
            INSERT INTO ad_sets
            (campaign_id, account_id, name, status, billing_model, bid_strategy, bid_amount_usd, frequency_cap_day,
             placements_json, audience_mode, target_interests_json, target_countries_json, target_cities_json,
             target_lat, target_lng, target_radius_km, target_moods_json, target_watching_json, target_listening_json,
             target_traveling_json, target_playing_json, target_devices_json, semantic_prompt, targeting_embedding,
             estimated_reach, estimated_cpm_usd, estimated_cpc_usd)
            VALUES (?, ?, ?, 'active', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $sStmt->bind_param(
            'iisssdisssssddissssssssidd',
            $campaignId, $accountId, $adSetName, $billingModel, $bidStrategy, $bidAmount, $freqCapDay,
            $pJson, $audienceMode, $iJson, $coJson, $ciJson,
            $lat, $lng, $radiusKm, $mJson, $wJson, $lJson,
            $trJson, $plJson, $dJson, $semanticPrompt, $targetingEmbJson,
            $estReach, $estCpm, $estCpc
        );
        $sStmt->execute();
        $adSetId = (int)$sStmt->insert_id;
        $sStmt->close();

        $creativeIds = [];
        $crStmt = $conn->prepare("
            INSERT INTO ad_creatives
            (ad_set_id, campaign_id, account_id, format, headline, body, cta_text, cta_url, display_url,
             media_url, media_type, brand_name, brand_handle, brand_avatar, brand_color, promoted_folder_id,
             mood_tag, music_track_id, creative_embedding, status, review_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)
        ");
        foreach ($formats as $fmt) {
            $crStmt->bind_param(
                'iiissssssssssssissss',
                $adSetId, $campaignId, $accountId, $fmt, $headline, $body, $ctaText, $ctaUrl, $displayUrl,
                $mediaUrl, $mediaType, $brandName, $brandHandle, $brandAvatar, $brandColor, $promotedFolderId,
                $moodTag, $musicTrackId, $creativeEmbJson, $reviewStatus
            );
            $crStmt->execute();
            $creativeIds[] = (int)$crStmt->insert_id;
        }
        $crStmt->close();
        $creativeId = $creativeIds[0] ?? 0;

        // Notify advertiser
        $nTitle = $saveDraft ? 'Campaign saved as draft' : ($autoApprove ? 'Campaign is now live' : 'Campaign submitted for review');
        $nMsg = "“{$campName}” " . ($saveDraft ? 'is saved and ready whenever you want to submit it.' : ($autoApprove ? 'was auto-approved and is entering the live SocialGem auction.' : 'is in our moderation queue. Most ads are reviewed within 24 hours.'));
        $nType = $autoApprove ? 'success' : 'info';
        $nLink = 'campaigns.php';
        $nStmt = $conn->prepare("INSERT INTO ad_notifications (account_id, title, message, type, link_url) VALUES (?, ?, ?, ?, ?)");
        $nStmt->bind_param('issss', $accountId, $nTitle, $nMsg, $nType, $nLink);
        $nStmt->execute();
        $nStmt->close();

        $conn->commit();
        SGDB::jsonResponse([
            'success'       => true,
            'campaign_id'   => $campaignId,
            'ad_set_id'     => $adSetId,
            'creative_id'   => $creativeId,
            'status'        => $campStatus,
            'review_status' => $reviewStatus,
            'has_embedding' => ($targetingEmbJson !== null),
            'message'       => $nTitle,
        ], 201);
    } catch (\Throwable $e) {
        $conn->rollback();
        SGDB::jsonResponse(['success' => false, 'error' => 'Failed to create campaign: ' . $e->getMessage()], 500);
    }
}

// Update Campaign Status (active <-> paused | archive | submit_review)
if ($action === 'update_status' && $method === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $newStatus = trim((string)($input['status'] ?? ''));
    if (!in_array($newStatus, ['active', 'paused', 'archived', 'pending_review'], true)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Invalid status transition.'], 422);
    }

    $stmt = $conn->prepare("SELECT c.id, c.status, (SELECT review_status FROM ad_creatives WHERE campaign_id = c.id ORDER BY id DESC LIMIT 1) AS review_status FROM ad_campaigns c WHERE c.id = ? AND c.account_id = ? LIMIT 1");
    $stmt->bind_param('ii', $cid, $accountId);
    $stmt->execute();
    $camp = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$camp) SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);

    if ($newStatus === 'active' && ($camp['review_status'] ?? '') !== 'approved') {
        $newStatus = 'pending_review';
        $conn->query("UPDATE ad_creatives SET review_status = 'pending' WHERE campaign_id = $cid AND review_status IN ('draft','changes_requested')");
    }

    $upd = $conn->prepare("UPDATE ad_campaigns SET status = ? WHERE id = ? AND account_id = ?");
    $upd->bind_param('sii', $newStatus, $cid, $accountId);
    $upd->execute();
    $upd->close();

    SGDB::jsonResponse(['success' => true, 'campaign_id' => $cid, 'status' => $newStatus]);
}

// Update Campaign + Ad Set + Primary Creative & Resubmit for Review
if ($action === 'update' && $method === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $chk = $conn->prepare("SELECT id FROM ad_campaigns WHERE id = ? AND account_id = ? LIMIT 1");
    $chk->bind_param('ii', $cid, $accountId);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) {
        $chk->close();
        SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);
    }
    $chk->close();

    $settings = SGDB::settings();
    $campName = trim((string)($input['campaign_name'] ?? ''));
    $dailyBudget = max((float)($settings['min_daily_budget_usd'] ?? 5), (float)($input['daily_budget_usd'] ?? 10));
    $billingModel = ($input['billing_model'] ?? 'cpc') === 'cpm' ? 'cpm' : 'cpc';
    $minBid = (float)($settings['min_' . $billingModel . '_usd'] ?? 0.08);
    $bidAmount = max($minBid, (float)($input['bid_amount_usd'] ?? $minBid));
    $freqCap = max(1, min(10, (int)($input['frequency_cap_day'] ?? 3)));
    $countries = json_encode(array_values(array_filter(array_map('strtoupper', array_map('trim', (array)($input['countries'] ?? []))))));
    $resubmit = !empty($input['resubmit']);

    if ($campName === '') SGDB::jsonResponse(['success' => false, 'error' => 'Campaign name is required.'], 422);

    $uCamp = $conn->prepare("UPDATE ad_campaigns SET name = ?, daily_budget_usd = ?" . ($resubmit ? ", status = 'pending_review'" : "") . " WHERE id = ? AND account_id = ?");
    $uCamp->bind_param('sdii', $campName, $dailyBudget, $cid, $accountId);
    $uCamp->execute();
    $uCamp->close();

    $uSet = $conn->prepare("UPDATE ad_sets SET billing_model = ?, bid_amount_usd = ?, frequency_cap_day = ?, target_countries_json = ? WHERE campaign_id = ? AND account_id = ?");
    $uSet->bind_param('sdisii', $billingModel, $bidAmount, $freqCap, $countries, $cid, $accountId);
    $uSet->execute();
    $uSet->close();

    if (!empty($input['creative_id'])) {
        $crId = (int)$input['creative_id'];
        $hl = trim((string)($input['headline'] ?? ''));
        $bd = trim((string)($input['body'] ?? ''));
        $ctaT = trim((string)($input['cta_text'] ?? 'Learn More'));
        $ctaU = trim((string)($input['cta_url'] ?? ''));
        $mUrl = trim((string)($input['media_url'] ?? ''));
        if ($hl !== '' && $bd !== '' && filter_var($ctaU, FILTER_VALIDATE_URL)) {
            $revSql = $resubmit ? ", review_status = 'pending', review_note = NULL" : "";
            $uCr = $conn->prepare("UPDATE ad_creatives SET headline = ?, body = ?, cta_text = ?, cta_url = ?, media_url = ? $revSql WHERE id = ? AND campaign_id = ? AND account_id = ?");
            $uCr->bind_param('sssssiii', $hl, $bd, $ctaT, $ctaU, $mUrl, $crId, $cid, $accountId);
            $uCr->execute();
            $uCr->close();
        }
    }

    SGDB::jsonResponse(['success' => true, 'message' => $resubmit ? 'Campaign updated and resubmitted for review!' : 'Campaign changes saved.']);
}

// Duplicate Campaign + Ad Set + Creatives (1-Click Clone as Draft)
if ($action === 'duplicate' && $method === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $camp = $conn->query("SELECT * FROM ad_campaigns WHERE id = $cid AND account_id = $accountId LIMIT 1")->fetch_assoc();
    if (!$camp) SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);
    $set = $conn->query("SELECT * FROM ad_sets WHERE campaign_id = $cid ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $creatives = $conn->query("SELECT * FROM ad_creatives WHERE campaign_id = $cid")->fetch_all(MYSQLI_ASSOC);

    $conn->begin_transaction();
    try {
        $newName = substr($camp['name'], 0, 235) . ' (Copy)';
        $cStmt = $conn->prepare("INSERT INTO ad_campaigns (account_id, name, objective, status, budget_type, daily_budget_usd, lifetime_budget_usd, pacing_mode) VALUES (?, ?, ?, 'draft', ?, ?, ?, ?)");
        $cStmt->bind_param('isssdds', $accountId, $newName, $camp['objective'], $camp['budget_type'], $camp['daily_budget_usd'], $camp['lifetime_budget_usd'], $camp['pacing_mode']);
        $cStmt->execute();
        $newCampId = (int)$cStmt->insert_id;
        $cStmt->close();

        $newSetId = 0;
        if ($set) {
            $sStmt = $conn->prepare("INSERT INTO ad_sets (campaign_id, account_id, name, status, billing_model, bid_strategy, bid_amount_usd, frequency_cap_day, placements_json, audience_mode, target_interests_json, target_countries_json, target_moods_json, semantic_prompt, targeting_embedding, estimated_reach) VALUES (?, ?, ?, 'active', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $sn = $newName . ' — Ad Set 1';
            $sStmt->bind_param('iisssdisssssssi', $newCampId, $accountId, $sn, $set['billing_model'], $set['bid_strategy'], $set['bid_amount_usd'], $set['frequency_cap_day'], $set['placements_json'], $set['audience_mode'], $set['target_interests_json'], $set['target_countries_json'], $set['target_moods_json'], $set['semantic_prompt'], $set['targeting_embedding'], $set['estimated_reach']);
            $sStmt->execute();
            $newSetId = (int)$sStmt->insert_id;
            $sStmt->close();
        }

        foreach ($creatives as $cr) {
            $crStmt = $conn->prepare("INSERT INTO ad_creatives (ad_set_id, campaign_id, account_id, format, headline, body, cta_text, cta_url, display_url, media_url, media_type, brand_name, brand_handle, brand_avatar, brand_color, creative_embedding, status, review_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', 'draft')");
            $crStmt->bind_param('iiisssssssssssss', $newSetId, $newCampId, $accountId, $cr['format'], $cr['headline'], $cr['body'], $cr['cta_text'], $cr['cta_url'], $cr['display_url'], $cr['media_url'], $cr['media_type'], $cr['brand_name'], $cr['brand_handle'], $cr['brand_avatar'], $cr['brand_color'], $cr['creative_embedding']);
            $crStmt->execute();
            $crStmt->close();
        }

        $conn->commit();
        SGDB::jsonResponse(['success' => true, 'campaign_id' => $newCampId, 'message' => 'Campaign duplicated as draft!']);
    } catch (\Throwable $e) {
        $conn->rollback();
        SGDB::jsonResponse(['success' => false, 'error' => 'Could not duplicate campaign.'], 500);
    }
}

// Add A/B Test Creative Variant to Existing Campaign
if ($action === 'add_creative' && $method === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $set = $conn->query("SELECT id, target_interests_json FROM ad_sets WHERE campaign_id = $cid AND account_id = $accountId ORDER BY id DESC LIMIT 1")->fetch_assoc();
    if (!$set) SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);

    $format = ($input['format'] ?? 'story_ad') === 'interstitial' ? 'interstitial' : 'story_ad';
    $headline = trim((string)($input['headline'] ?? ''));
    $body = trim((string)($input['body'] ?? ''));
    $ctaText = trim((string)($input['cta_text'] ?? 'Learn More'));
    $ctaUrl = trim((string)($input['cta_url'] ?? ''));
    $mediaUrl = trim((string)($input['media_url'] ?? ''));
    $brandName = trim((string)($input['brand_name'] ?? ($account['business_name'] ?: $account['display_name'] ?: 'Sponsor')));
    $brandHandle = ltrim(trim((string)($input['brand_handle'] ?? ($account['username'] ?: 'sponsor'))), '@');
    $brandColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($input['brand_color'] ?? '')) ? $input['brand_color'] : '#007AFF';

    if ($headline === '' || $body === '' || !filter_var($ctaUrl, FILTER_VALIDATE_URL)) {
        SGDB::jsonResponse(['success' => false, 'error' => 'Headline, copy, and valid destination URL are required.'], 422);
    }
    $displayUrl = parse_url($ctaUrl, PHP_URL_HOST) ?: 'socialgem.net';
    $mediaType = $mediaUrl !== '' ? 'image' : 'none';
    $adSetId = (int)$set['id'];
    $intIds = json_decode($set['target_interests_json'] ?? '[]', true) ?: [];
    $vec = VectorMatcher::embedText($headline . ' ' . $body, $intIds);
    $emb = $vec ? json_encode($vec) : null;

    $stmt = $conn->prepare("INSERT INTO ad_creatives (ad_set_id, campaign_id, account_id, format, headline, body, cta_text, cta_url, display_url, media_url, media_type, brand_name, brand_handle, brand_color, creative_embedding, status, review_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', 'pending')");
    $stmt->bind_param('iiissssssssssss', $adSetId, $cid, $accountId, $format, $headline, $body, $ctaText, $ctaUrl, $displayUrl, $mediaUrl, $mediaType, $brandName, $brandHandle, $brandColor, $emb);
    $stmt->execute();
    $newId = (int)$stmt->insert_id;
    $stmt->close();

    SGDB::jsonResponse(['success' => true, 'creative_id' => $newId, 'message' => 'A/B creative variant submitted for review!'], 201);
}

// Toggle or Delete Individual Creative Variant
if ($action === 'toggle_creative' && $method === 'POST') {
    $crId = (int)($input['creative_id'] ?? 0);
    $st = ($input['status'] ?? 'paused') === 'active' ? 'active' : 'paused';
    $stmt = $conn->prepare("UPDATE ad_creatives SET status = ? WHERE id = ? AND account_id = ?");
    $stmt->bind_param('sii', $st, $crId, $accountId);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true]);
}

if ($action === 'delete_creative' && $method === 'POST') {
    $crId = (int)($input['creative_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM ad_creatives WHERE id = ? AND account_id = ?");
    $stmt->bind_param('ii', $crId, $accountId);
    $stmt->execute();
    $stmt->close();
    SGDB::jsonResponse(['success' => true]);
}

// Delete Campaign
if ($action === 'delete' && $method === 'POST') {
    $cid = (int)($input['campaign_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM ad_campaigns WHERE id = ? AND account_id = ?");
    $stmt->bind_param('ii', $cid, $accountId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    if ($affected <= 0) SGDB::jsonResponse(['success' => false, 'error' => 'Campaign not found.'], 404);
    SGDB::jsonResponse(['success' => true, 'deleted_id' => $cid]);
}

SGDB::jsonResponse(['success' => false, 'error' => 'Unsupported action.'], 400);
