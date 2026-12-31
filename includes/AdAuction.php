<?php
/**
 * SocialGem Ads Platform — Auction, Contextual Targeting & Billing Engine (v2)
 * - Placements: tidings (always ON), socialgem_app, publisher_network
 * - Formats: story_ad, interstitial
 * - Billing: CPC & CPM only (CPA removed)
 * - Contextual page URL/content + visitor location matching
 * - Publisher CPC revenue share (Net-30) + FraudGuard real-traffic protection
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/VectorMatcher.php';
require_once __DIR__ . '/FraudGuard.php';

class AdAuction
{
    /**
     * Extract significant keywords from a publisher page's URL, title, and content.
     */
    public static function extractPageKeywords(string $url, string $title, string $content): array
    {
        $stop = [
            'the','and','for','that','this','with','from','your','have','will','what','when','where','which',
            'about','into','more','some','very','just','over','also','than','then','them','they','their',
            'been','were','would','could','should','https','http','www','com','net','org','html','php',
        ];
        $blob = strtolower($title . ' ' . $content . ' ' . str_replace(['/', '-', '_', '.', '?', '&', '='], ' ', $url));
        $blob = preg_replace('/[^a-z0-9\s]+/', ' ', $blob);
        $words = preg_split('/\s+/', trim($blob));
        $counts = [];
        foreach ($words as $w) {
            if (strlen($w) < 3 || in_array($w, $stop, true) || ctype_digit($w)) continue;
            $counts[$w] = ($counts[$w] ?? 0) + 1;
        }
        arsort($counts);
        return array_slice(array_keys($counts), 0, 25);
    }

    public static function selectAds(array $ctx): array
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_creatives')) return [];

        $settings = SGDB::settings();
        if (($settings['platform_enabled'] ?? '1') !== '1') return [];

        $placement = strtolower(trim((string)($ctx['placement'] ?? 'tidings')));
        if ($placement === 'feed_native') $placement = 'socialgem_app';

        // Enforce placement master toggles (tidings can NEVER be turned off)
        if ($placement === 'socialgem_app' && ($settings['socialgem_app_enabled'] ?? '1') !== '1') return [];
        if ($placement === 'publisher_network' && ($settings['publisher_network_enabled'] ?? '1') !== '1') return [];

        // Real-traffic bot check before serving ads
        $ua = (string)($ctx['ua'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (($settings['fraud_shield_enabled'] ?? '1') === '1' && FraudGuard::isBotUserAgent($ua)) {
            return [];
        }

        $requestedFormat = strtolower(trim((string)($ctx['format'] ?? '')));
        if ($requestedFormat === 'story_ad' && ($settings['story_ad_format_enabled'] ?? '1') !== '1') return [];
        if ($requestedFormat === 'interstitial' && ($settings['interstitial_format_enabled'] ?? '1') !== '1') return [];

        $userId        = trim((string)($ctx['user_socialgem_id'] ?? ''));
        $limit         = max(1, min(5, (int)($ctx['limit'] ?? 2)));
        $hiddenAdIds   = array_map('strval', (array)($ctx['hidden_ad_ids'] ?? []));
        $deviceType    = strtolower(trim((string)($ctx['device_type'] ?? FraudGuard::detectDevice($ua))));
        $country       = strtoupper(trim((string)($ctx['country'] ?? SGDB::detectVisitorCountry())));
        $lat           = isset($ctx['lat']) && is_numeric($ctx['lat']) ? (float)$ctx['lat'] : null;
        $lng           = isset($ctx['lng']) && is_numeric($ctx['lng']) ? (float)$ctx['lng'] : null;
        $contextMood   = strtolower(trim((string)($ctx['context_mood'] ?? '')));
        $contextNoteId = isset($ctx['context_note_id']) ? (int)$ctx['context_note_id'] : 0;
        $pageUrl       = trim((string)($ctx['page_url'] ?? ''));
        $pageTitle     = trim((string)($ctx['page_title'] ?? ''));
        $pageContent   = trim((string)($ctx['page_content'] ?? ''));

        $wSemantic = (float)($settings['semantic_match_weight'] ?? 0.40);
        $wInterest = (float)($settings['interest_match_weight'] ?? 0.30);
        $wContext  = (float)($settings['context_match_weight'] ?? 0.20);
        $wGeo      = (float)($settings['geo_match_weight'] ?? 0.10);

        $contextualEnabled = ($settings['contextual_matching_enabled'] ?? '1') === '1';
        $geoEnabled        = ($settings['geo_targeting_enabled'] ?? '1') === '1';

        // Contextual page keywords & vector (for publisher websites & web pages)
        $pageKeywords = [];
        $pageVec = null;
        if ($contextualEnabled && ($pageUrl !== '' || $pageTitle !== '' || $pageContent !== '')) {
            $pageKeywords = self::extractPageKeywords($pageUrl, $pageTitle, $pageContent);
            $pageSnippet = trim($pageTitle . ' ' . mb_substr($pageContent, 0, 800));
            if ($pageSnippet !== '') {
                $pageVec = VectorMatcher::embedText($pageSnippet);
            }
        }

        // Load viewer profile vector + interest affinities for logged-in SocialGem users
        $userVec = null;
        $userInterests = [];
        $userMoodTokens = [];

        if ($userId !== '' && $userId !== '0') {
            $uvStmt = @$conn->prepare("SELECT vector FROM user_preference_vectors WHERE user_socialgem_id = ? LIMIT 1");
            if ($uvStmt) {
                $uvStmt->bind_param('s', $userId);
                $uvStmt->execute();
                $uvRow = $uvStmt->get_result()->fetch_assoc();
                $uvStmt->close();
                if ($uvRow && !empty($uvRow['vector'])) {
                    $userVec = VectorMatcher::parseVector($uvRow['vector']);
                }
            }

            $uiStmt = @$conn->prepare("SELECT interest_id FROM user_interests WHERE user_socialgem_id = ?");
            if ($uiStmt) {
                $uiStmt->bind_param('s', $userId);
                $uiStmt->execute();
                $res = $uiStmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $userInterests[(int)$r['interest_id']] = max($userInterests[(int)$r['interest_id']] ?? 0.0, 1.5);
                }
                $uiStmt->close();
            }

            $uaStmt = @$conn->prepare("SELECT interest_id, affinity_score FROM user_interest_affinities WHERE user_socialgem_id = ?");
            if ($uaStmt) {
                $uaStmt->bind_param('s', $userId);
                $uaStmt->execute();
                $res = $uaStmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $iid = (int)$r['interest_id'];
                    $userInterests[$iid] = max($userInterests[$iid] ?? 0.0, (float)$r['affinity_score']);
                }
                $uaStmt->close();
            }

            $nStmt = @$conn->prepare("
                SELECT postFeeling, postWatching, postListening, postTraveling, postPlaying, latitude, longitude
                FROM notes WHERE user_socialgem_id = ? AND is_secret = 0 ORDER BY id DESC LIMIT 10
            ");
            if ($nStmt) {
                $nStmt->bind_param('s', $userId);
                $nStmt->execute();
                $res = $nStmt->get_result();
                while ($nr = $res->fetch_assoc()) {
                    foreach (['postFeeling', 'postWatching', 'postListening', 'postTraveling', 'postPlaying'] as $cf) {
                        if (!empty($nr[$cf])) {
                            $userMoodTokens[strtolower(trim((string)$nr[$cf]))] = true;
                        }
                    }
                    if ($lat === null && $nr['latitude'] !== null && $nr['longitude'] !== null) {
                        $lat = (float)$nr['latitude'];
                        $lng = (float)$nr['longitude'];
                    }
                }
                $nStmt->close();
            }
        }

        if ($contextMood !== '') {
            $userMoodTokens[$contextMood] = true;
        }

        $contextVec = null;
        if ($contextNoteId > 0) {
            $cnStmt = @$conn->prepare("SELECT embedding FROM notes WHERE id = ? LIMIT 1");
            if ($cnStmt) {
                $cnStmt->bind_param('i', $contextNoteId);
                $cnStmt->execute();
                $cnRow = $cnStmt->get_result()->fetch_assoc();
                $cnStmt->close();
                if ($cnRow && !empty($cnRow['embedding'])) {
                    $contextVec = VectorMatcher::parseVector($cnRow['embedding']);
                }
            }
        }

        // Load interest titles for keyword-to-interest matching on external publisher pages
        $interestTitles = [];
        if (!empty($pageKeywords)) {
            $iRes = @$conn->query("SELECT id, title, category FROM interests");
            if ($iRes) {
                while ($ir = $iRes->fetch_assoc()) {
                    $interestTitles[(int)$ir['id']] = strtolower($ir['title'] . ' ' . $ir['category']);
                }
            }
        }

        $today = gmdate('Y-m-d');
        $sql = "
            SELECT
                c.*,
                s.name AS ad_set_name,
                s.billing_model,
                s.bid_strategy,
                s.bid_amount_usd,
                s.frequency_cap_day,
                s.placements_json,
                s.audience_mode,
                s.target_interests_json,
                s.target_countries_json,
                s.target_lat,
                s.target_lng,
                s.target_radius_km,
                s.target_moods_json,
                s.target_watching_json,
                s.target_listening_json,
                s.target_traveling_json,
                s.target_playing_json,
                s.target_devices_json,
                s.target_keywords,
                s.targeting_embedding,
                s.dayparting_json,
                s.target_languages_json,
                s.target_os_json,
                s.excluded_domains_json,
                s.retargeting_audience_id,
                s.auto_utm_enabled,
                s.auto_bid_mode,
                camp.name AS campaign_name,
                camp.objective,
                camp.budget_type,
                camp.pacing_mode,
                camp.daily_budget_usd,
                camp.lifetime_budget_usd,
                camp.spent_usd AS campaign_spent_usd,
                IF(camp.spent_today_date = '$today', camp.spent_today_usd, 0) AS campaign_spent_today,
                acc.wallet_balance_usd,
                acc.is_verified AS advertiser_verified
            FROM ad_creatives c
            INNER JOIN ad_sets s ON s.id = c.ad_set_id AND s.status = 'active'
            INNER JOIN ad_campaigns camp ON camp.id = c.campaign_id AND camp.status = 'active'
            INNER JOIN ad_accounts acc ON acc.id = c.account_id AND acc.status = 'active'
            WHERE c.review_status = 'approved'
              AND c.status = 'active'
              AND acc.wallet_balance_usd > 0.05
              AND (camp.start_at IS NULL OR camp.start_at <= UTC_TIMESTAMP())
              AND (camp.end_at IS NULL OR camp.end_at >= UTC_TIMESTAMP())
              AND (
                  (camp.budget_type = 'daily' AND IF(camp.spent_today_date = '$today', camp.spent_today_usd, 0) < camp.daily_budget_usd)
                  OR
                  (camp.budget_type = 'lifetime' AND camp.lifetime_budget_usd IS NOT NULL AND camp.spent_usd < camp.lifetime_budget_usd)
              )
            ORDER BY c.id DESC
            LIMIT 120
        ";

        $res = @$conn->query($sql);
        if (!$res) return [];

        // Frequency cap lookup (24h)
        $freqCounts = [];
        if ($userId !== '' && $userId !== '0') {
            $fqStmt = @$conn->prepare("
                SELECT creative_id, COUNT(*) AS cnt FROM ad_events
                WHERE user_socialgem_id = ? AND event_type = 'impression' AND created_at >= (NOW() - INTERVAL 24 HOUR)
                GROUP BY creative_id
            ");
            if ($fqStmt) {
                $fqStmt->bind_param('s', $userId);
                $fqStmt->execute();
                $fqRes = $fqStmt->get_result();
                while ($fr = $fqRes->fetch_assoc()) {
                    $freqCounts[(int)$fr['creative_id']] = (int)$fr['cnt'];
                }
                $fqStmt->close();
            }
        }

        $scored = [];
        while ($row = $res->fetch_assoc()) {
            $cid = (int)$row['id'];
            $adKey = 'sg_ad_' . $cid;

            if (in_array((string)$cid, $hiddenAdIds, true) || in_array($adKey, $hiddenAdIds, true)) continue;

            // Format filter (only story_ad and interstitial exist)
            $adFormat = ($row['format'] === 'interstitial') ? 'interstitial' : 'story_ad';
            if ($adFormat === 'story_ad' && ($settings['story_ad_format_enabled'] ?? '1') !== '1') continue;
            if ($adFormat === 'interstitial' && ($settings['interstitial_format_enabled'] ?? '1') !== '1') continue;
            if ($requestedFormat !== '' && $adFormat !== $requestedFormat) continue;

            // Placement filter — tidings is ALWAYS eligible for every campaign
            $placements = json_decode($row['placements_json'] ?? '[]', true) ?: ['tidings'];
            if (!in_array('tidings', $placements, true)) {
                $placements[] = 'tidings';
            }
            if (!in_array($placement, $placements, true) && !in_array('all', $placements, true)) {
                continue;
            }

            // Device filter
            $devices = json_decode($row['target_devices_json'] ?? '[]', true) ?: [];
            if (!empty($devices) && $deviceType !== 'unknown' && !in_array($deviceType, $devices, true)) {
                continue;
            }

            // Country filter (strict when geo targeting is enabled and visitor country is known)
            $countries = array_map('strtoupper', json_decode($row['target_countries_json'] ?? '[]', true) ?: []);
            if ($geoEnabled && !empty($countries) && $country !== '' && !in_array($country, $countries, true)) {
                continue;
            }

            // Frequency cap
            $cap = max(1, (int)($row['frequency_cap_day'] ?: ($settings['default_frequency_cap_day'] ?? 3)));
            if (($freqCounts[$cid] ?? 0) >= $cap) continue;

            // Skip ads with broken landing pages
            if (($row['landing_status'] ?? 'ok') === 'broken') continue;

            // Dayparting (Hour-of-Day & Day-of-Week UTC)
            if (!empty($row['dayparting_json'])) {
                $dp = json_decode($row['dayparting_json'], true);
                if (is_array($dp)) {
                    $curDow = (int)gmdate('w'); // 0=Sun..6=Sat
                    $curHr  = (int)gmdate('G'); // 0..23
                    if (!empty($dp['days']) && !in_array($curDow, array_map('intval', $dp['days']), true)) continue;
                    if (!empty($dp['hours']) && !in_array($curHr, array_map('intval', $dp['hours']), true)) continue;
                }
            }

            // Language targeting
            $langs = array_map('strtolower', json_decode($row['target_languages_json'] ?? '[]', true) ?: []);
            $acceptLang = strtolower(substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
            if (!empty($langs) && $acceptLang !== '' && !in_array($acceptLang, $langs, true)) continue;

            // Advertiser Domain Blocklist (Brand Safety on Publisher Network)
            $pubDomain = strtolower((string)($ctx['publisher_domain'] ?? (parse_url($pageUrl, PHP_URL_HOST) ?: '')));
            $exclDomains = array_map('strtolower', json_decode($row['excluded_domains_json'] ?? '[]', true) ?: []);
            if ($pubDomain !== '' && !empty($exclDomains) && in_array(preg_replace('/^www\./', '', $pubDomain), $exclDomains, true)) continue;

            // Publisher Competitor Advertiser Blocklist
            $adHost = strtolower(preg_replace('/^www\./', '', (string)(parse_url($row['cta_url'], PHP_URL_HOST) ?: '')));
            $pubBlocked = array_map('strtolower', (array)($ctx['publisher_blocked_domains'] ?? []));
            if ($adHost !== '' && !empty($pubBlocked) && in_array($adHost, $pubBlocked, true)) continue;

            // Smooth Intraday Budget Pacing (standard pacing throttles if spending far ahead of clock)
            if (($settings['intraday_pacing_enabled'] ?? '1') === '1' && ($row['pacing_mode'] ?? 'standard') === 'standard' && $row['budget_type'] === 'daily') {
                $dayElapsedPct = max(0.05, ((int)gmdate('G') * 60 + (int)gmdate('i')) / 1440.0);
                $dailyBudget   = max(1.0, (float)$row['daily_budget_usd']);
                $spentPct      = ((float)$row['campaign_spent_today']) / $dailyBudget;
                if ($spentPct > ($dayElapsedPct + 0.18) && (mt_rand(1, 100) <= 65)) {
                    continue;
                }
            }

            // 1. Relevance via internal vector matching (user profile + contextual story/page)
            $semanticScore = 0.5;
            $adVec = VectorMatcher::parseVector($row['targeting_embedding'] ?? null)
                  ?: VectorMatcher::parseVector($row['creative_embedding'] ?? null);
            if ($adVec) {
                $best = 0.0;
                if ($userVec)    $best = max($best, VectorMatcher::cosineSimilarity($userVec, $adVec));
                if ($contextVec) $best = max($best, VectorMatcher::cosineSimilarity($contextVec, $adVec));
                if ($pageVec)    $best = max($best, VectorMatcher::cosineSimilarity($pageVec, $adVec));
                if ($best > 0) {
                    $semanticScore = min(1.0, max(0.0, ($best - 0.15) / 0.70));
                }
            }

            // 2. Interest matching (reader affinities + publisher page keyword overlap)
            $interestScore = 0.5;
            $targetInterests = array_map('intval', json_decode($row['target_interests_json'] ?? '[]', true) ?: []);
            if (!empty($targetInterests)) {
                $hits = 0;
                $affSum = 0.0;
                foreach ($targetInterests as $iid) {
                    if (isset($userInterests[$iid])) {
                        $hits++;
                        $affSum += min(2.0, $userInterests[$iid]);
                    } elseif (!empty($pageKeywords) && isset($interestTitles[$iid])) {
                        foreach ($pageKeywords as $kw) {
                            if (strpos($interestTitles[$iid], $kw) !== false) {
                                $hits++;
                                $affSum += 1.0;
                                break;
                            }
                        }
                    }
                }
                $interestScore = $hits > 0 ? min(1.0, 0.35 + ($affSum / (count($targetInterests) * 1.4))) : 0.20;
            }

            // 3. Context / Mood / Page Keywords matching
            $contextScore = 0.5;
            $targetTokens = array_merge(
                json_decode($row['target_moods_json'] ?? '[]', true) ?: [],
                json_decode($row['target_watching_json'] ?? '[]', true) ?: [],
                json_decode($row['target_listening_json'] ?? '[]', true) ?: [],
                json_decode($row['target_traveling_json'] ?? '[]', true) ?: [],
                json_decode($row['target_playing_json'] ?? '[]', true) ?: []
            );
            if (!empty($targetTokens)) {
                $matched = false;
                foreach ($targetTokens as $tok) {
                    $lt = strtolower(trim((string)$tok));
                    if ($lt !== '' && (isset($userMoodTokens[$lt]) || in_array($lt, $pageKeywords, true))) {
                        $matched = true;
                        break;
                    }
                }
                $contextScore = $matched ? 1.0 : 0.25;
            } elseif (!empty($pageKeywords)) {
                // Compare ad headline/body/keywords against page content
                $adBlob = strtolower(($row['headline'] ?? '') . ' ' . ($row['body'] ?? '') . ' ' . ($row['target_keywords'] ?? ''));
                $kwHits = 0;
                foreach ($pageKeywords as $kw) {
                    if (strpos($adBlob, $kw) !== false) $kwHits++;
                }
                if ($kwHits > 0) $contextScore = min(1.0, 0.50 + ($kwHits * 0.12));
            }

            // 4. Geo proximity score
            $geoScore = 0.5;
            if ($geoEnabled) {
                if (!empty($countries) && $country !== '' && in_array($country, $countries, true)) {
                    $geoScore = 1.0;
                } elseif ($row['target_lat'] !== null && $row['target_lng'] !== null) {
                    $rad = (float)($row['target_radius_km'] ?: 50);
                    if ($lat !== null && $lng !== null) {
                        $dist = VectorMatcher::haversineKm($lat, $lng, (float)$row['target_lat'], (float)$row['target_lng']);
                        $geoScore = $dist <= $rad ? (1.0 - ($dist / max(1.0, $rad)) * 0.4) : 0.05;
                    } else {
                        $geoScore = 0.30;
                    }
                }
            }

            $relevance = ($semanticScore * $wSemantic)
                       + ($interestScore * $wInterest)
                       + ($contextScore * $wContext)
                       + ($geoScore * $wGeo);

            // Retargeting Audience Boost (if visitor belongs to advertiser's custom audience)
            $retargetMult = 1.0;
            if (!empty($row['retargeting_audience_id']) && !empty($ctx['visitor_token'])) {
                $vHash = FraudGuard::hashIp((string)$ctx['visitor_token']);
                $audId = (int)$row['retargeting_audience_id'];
                $amRes = @$conn->query("SELECT 1 FROM ad_audience_members WHERE audience_id = $audId AND visitor_hash = '$vHash' LIMIT 1");
                if ($amRes && $amRes->num_rows > 0) $retargetMult = 1.35;
            }

            // Unified eCPM ranking (CPC & CPM only) + Auto-Bid Maximize Clicks
            $qualityScore = max(1.0, min(10.0, (float)($row['quality_score'] ?? 7.5)));
            $pCtr = max(0.002, min(0.15, (float)($row['predicted_ctr'] ?? 0.018)));
            $bid = (float)$row['bid_amount_usd'];
            $model = ($row['billing_model'] === 'cpm') ? 'cpm' : 'cpc';
            if (($row['auto_bid_mode'] ?? 'manual') === 'maximize_clicks' && $model === 'cpc') {
                $bid = min($bid, max((float)($settings['min_cpc_usd'] ?? 0.08), round($bid * (0.85 + ($relevance * 0.25)), 4)));
            }

            $baseEcpm = ($model === 'cpm') ? $bid : ($bid * $pCtr * 1000.0);
            $ecpm = $baseEcpm * (0.55 + ($relevance * 0.90)) * ($qualityScore / 7.5) * $retargetMult;
            if ((int)$row['advertiser_verified'] === 1) $ecpm *= 1.08;

            $row['_relevance'] = round($relevance, 4);
            $row['_ecpm'] = round($ecpm, 4);
            $row['_effective_bid'] = $bid;
            $row['_ad_key'] = $adKey;
            $row['_format'] = $adFormat;
            $scored[] = $row;
        }

        usort($scored, fn($a, $b) => $b['_ecpm'] <=> $a['_ecpm']);

        // Generalized Second-Price (GSP) Clearing Price calculation
        $gspEnabled = ($settings['gsp_second_price_enabled'] ?? '1') === '1';
        $winners = array_slice($scored, 0, $limit);
        $output = [];
        foreach ($winners as $idx => $w) {
            $clearingBid = (float)$w['_effective_bid'];
            if ($gspEnabled && isset($scored[$idx + 1])) {
                $runnerUpEcpm = (float)$scored[$idx + 1]['_ecpm'];
                $winEcpm = max(0.0001, (float)$w['_ecpm']);
                $minFloor = ($w['billing_model'] === 'cpm') ? (float)($settings['min_cpm_usd'] ?? 1.20) : (float)($settings['min_cpc_usd'] ?? 0.08);
                $gspPrice = ($clearingBid * ($runnerUpEcpm / $winEcpm)) + 0.01;
                $clearingBid = round(max($minFloor, min($clearingBid, $gspPrice)), 4);
            }

            // Auto-UTM & sg_click_id Builder
            $ctaUrl = (string)$w['cta_url'];
            $clickId = 'sgc_' . bin2hex(random_bytes(6));
            if ((int)($w['auto_utm_enabled'] ?? 1) === 1) {
                $sep = strpos($ctaUrl, '?') === false ? '?' : '&';
                $ctaUrl .= $sep . http_build_query([
                    'utm_source'   => 'socialgem',
                    'utm_medium'   => $w['_format'],
                    'utm_campaign' => 'camp_' . $w['campaign_id'],
                    'sg_click_id'  => $clickId,
                ]);
            }

            $output[] = [
                'type'               => 'ad',
                'ad_id'              => $w['_ad_key'],
                'click_id'           => $clickId,
                'creative_id'        => (int)$w['id'],
                'campaign_id'        => (int)$w['campaign_id'],
                'ad_set_id'          => (int)$w['ad_set_id'],
                'format'             => $w['_format'],
                'placement'          => $placement,
                'is_sponsored'       => true,
                'is_house_ad'        => false,
                'headline'           => $w['headline'],
                'body'               => $w['body'],
                'cta_text'           => $w['cta_text'],
                'cta_url'            => $ctaUrl,
                'display_url'        => $w['display_url'] ?: (parse_url($w['cta_url'], PHP_URL_HOST) ?: 'socialgem.net'),
                'media_url'          => $w['media_url'],
                'media_type'         => $w['media_type'],
                'brand_name'         => $w['brand_name'],
                'brand_handle'       => $w['brand_handle'] ?: 'sponsored',
                'brand_avatar'       => $w['brand_avatar'] ?: 'https://socialgem.org/logo.jpg',
                'brand_color'        => $w['brand_color'] ?: '#007AFF',
                'promoted_folder_id' => $w['promoted_folder_id'] ? (int)$w['promoted_folder_id'] : null,
                'mood_tag'           => $w['mood_tag'],
                'music_track_id'     => $w['music_track_id'],
                'match_score'        => $w['_relevance'],
                'ecpm_score'         => $w['_ecpm'],
                'clearing_bid_usd'   => $clearingBid,
                'billing_model'      => ($w['billing_model'] === 'cpm') ? 'cpm' : 'cpc',
                'visitor_country'    => $country,
            ];
        }

        // House Ads Fallback Backfill when zero paid ads match
        if (empty($output) && ($settings['house_ads_fallback_enabled'] ?? '1') === '1' && SGDB::tableExists('ad_house_ads')) {
            $fmtSql = $requestedFormat !== '' ? "AND format = '" . $conn->real_escape_string($requestedFormat) . "'" : '';
            $hRes = @$conn->query("SELECT * FROM ad_house_ads WHERE is_active = 1 $fmtSql ORDER BY RAND() LIMIT 1");
            if ($hRes && ($h = $hRes->fetch_assoc())) {
                @$conn->query("UPDATE ad_house_ads SET impressions = impressions + 1 WHERE id = " . (int)$h['id']);
                $output[] = [
                    'type'         => 'ad',
                    'ad_id'        => 'house_' . $h['id'],
                    'creative_id'  => 0,
                    'format'       => $h['format'],
                    'placement'    => $placement,
                    'is_sponsored' => true,
                    'is_house_ad'  => true,
                    'headline'     => $h['headline'],
                    'body'         => $h['body'],
                    'cta_text'     => $h['cta_text'],
                    'cta_url'      => $h['cta_url'],
                    'display_url'  => parse_url($h['cta_url'], PHP_URL_HOST) ?: 'socialgem.net',
                    'media_url'    => $h['media_url'],
                    'brand_name'   => $h['brand_name'],
                    'brand_handle' => $h['brand_handle'],
                    'brand_color'  => $h['brand_color'],
                ];
            }
        }

        return $output;
    }

    /**
     * Record ad event with FraudGuard verification, atomic wallet charge, and publisher CPC rev-share credit (Net-30).
     */
    public static function recordEvent(array $params): array
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_events')) {
            return ['success' => false, 'error' => 'Ad tracking unavailable'];
        }

        $creativeId = (int)($params['creative_id'] ?? 0);
        if ($creativeId <= 0 && !empty($params['ad_id']) && preg_match('/(\d+)/', (string)$params['ad_id'], $m)) {
            $creativeId = (int)$m[1];
        }
        $eventType = strtolower(trim((string)($params['event_type'] ?? '')));
        if ($creativeId <= 0 || !in_array($eventType, ['impression', 'viewable', 'click', 'conversion', 'hide'], true)) {
            return ['success' => false, 'error' => 'Invalid creative_id or event_type'];
        }

        $ua          = (string)($params['ua'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $ip          = (string)($params['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''));
        $ipHash      = FraudGuard::hashIp($ip);
        $uaHash      = FraudGuard::hashUa($ua);
        $visitorTok  = trim((string)($params['visitor_token'] ?? ''));
        $visitorHash = $visitorTok !== '' ? FraudGuard::hashIp($visitorTok) : '';

        $userId      = trim((string)($params['user_socialgem_id'] ?? ''));
        $placement   = substr(trim((string)($params['placement'] ?? 'tidings')), 0, 50);
        if ($placement === 'feed_native') $placement = 'socialgem_app';
        $pageUrl     = isset($params['page_url']) ? substr(trim((string)$params['page_url']), 0, 500) : null;
        $pageTitle   = isset($params['page_title']) ? substr(trim((string)$params['page_title']), 0, 255) : null;
        $pubSiteId   = !empty($params['publisher_site_id']) ? (int)$params['publisher_site_id'] : null;
        $adUnitId    = !empty($params['ad_unit_id']) ? (int)$params['ad_unit_id'] : null;
        $contextNoteId = isset($params['context_note_id']) ? (int)$params['context_note_id'] : null;
        $contextMood   = isset($params['context_mood']) ? substr(trim((string)$params['context_mood']), 0, 60) : null;
        $dwellSeconds  = max(0, (int)($params['dwell_seconds'] ?? 0));
        $timeToClickMs = isset($params['time_to_click_ms']) ? max(0, (int)$params['time_to_click_ms']) : null;
        $matchScore    = isset($params['match_score']) ? (float)$params['match_score'] : null;
        $ecpmScore     = isset($params['ecpm_score']) ? (float)$params['ecpm_score'] : null;
        $deviceType    = in_array($params['device_type'] ?? '', ['ios', 'android', 'web', 'unknown'], true)
            ? $params['device_type'] : FraudGuard::detectDevice($ua);
        $country       = strtoupper(substr(trim((string)($params['country'] ?? SGDB::detectVisitorCountry())), 0, 4)) ?: null;

        // Fetch ad creative + advertiser owner
        $cStmt = $conn->prepare("
            SELECT c.id, c.ad_set_id, c.campaign_id, c.account_id, c.format,
                   s.billing_model, s.bid_amount_usd,
                   acc.wallet_balance_usd, acc.user_socialgem_id AS owner_uid
            FROM ad_creatives c
            INNER JOIN ad_sets s ON s.id = c.ad_set_id
            INNER JOIN ad_accounts acc ON acc.id = c.account_id
            WHERE c.id = ? LIMIT 1
        ");
        $cStmt->bind_param('i', $creativeId);
        $cStmt->execute();
        $ad = $cStmt->get_result()->fetch_assoc();
        $cStmt->close();
        if (!$ad) return ['success' => false, 'error' => 'Ad creative not found'];

        $adFormat = ($ad['format'] === 'interstitial') ? 'interstitial' : 'story_ad';

        // Fetch publisher site owner if served on Publisher Network
        $pubAccountId = 0;
        $pubOwnerUid = '';
        if ($pubSiteId) {
            $psRes = @$conn->query("
                SELECT ps.id, ps.account_id, ps.status, acc.user_socialgem_id
                FROM ad_publisher_sites ps
                INNER JOIN ad_accounts acc ON acc.id = ps.account_id
                WHERE ps.id = $pubSiteId LIMIT 1
            ");
            if ($psRes && ($ps = $psRes->fetch_assoc())) {
                $pubAccountId = (int)$ps['account_id'];
                $pubOwnerUid = (string)$ps['user_socialgem_id'];
                if ($ps['status'] !== 'approved') {
                    // Do not pay earnings for unapproved/suspended sites
                    $pubAccountId = 0;
                }
            } else {
                $pubSiteId = null;
            }
        }

        // Run FraudGuard real-traffic verification
        $fg = FraudGuard::evaluateEvent($conn, [
            'event_type'         => $eventType,
            'ua'                 => $ua,
            'ip_hash'            => $ipHash,
            'visitor_token_hash' => $visitorHash,
            'user_socialgem_id'  => $userId,
            'creative_id'        => $creativeId,
            'owner_uid'          => (string)$ad['owner_uid'],
            'pub_owner_uid'      => $pubOwnerUid,
            'pub_account_id'     => $pubAccountId,
            'publisher_site_id'  => $pubSiteId ?: 0,
            'time_to_click_ms'   => $timeToClickMs,
            'had_interaction'    => $params['had_interaction'] ?? null,
            'hp_triggered'       => !empty($params['hp_triggered']),
        ]);

        $isValid = $fg['valid'] ? 1 : 0;
        $fraudReason = $fg['reason'];

        // Billable calculation (GSP clearing bid when passed & <= max bid)
        $settings = SGDB::settings();
        $revShare = max(0.05, min(0.95, ((float)($settings['publisher_rev_share_pct'] ?? 65)) / 100.0));

        $chargedUsd = 0.0;
        $pubEarningUsd = 0.0;
        if ($isValid === 1) {
            $maxBid = (float)$ad['bid_amount_usd'];
            $bid = (isset($params['clearing_bid_usd']) && is_numeric($params['clearing_bid_usd']))
                ? min($maxBid, max(0.01, (float)$params['clearing_bid_usd']))
                : $maxBid;
            $model = ($ad['billing_model'] === 'cpm') ? 'cpm' : 'cpc';
            if ($eventType === 'impression' && $model === 'cpm') {
                $chargedUsd = round($bid / 1000.0, 5);
            } elseif ($eventType === 'click' && $model === 'cpc') {
                $chargedUsd = round($bid, 5);
                if ($pubAccountId > 0) {
                    $pubEarningUsd = round($chargedUsd * $revShare, 5);
                }
            }
        }

        $loggedEventType = ($eventType === 'click' && $isValid === 0) ? 'invalid_click' : $eventType;
        $adSetId = (int)$ad['ad_set_id'];
        $campaignId = (int)$ad['campaign_id'];
        $accountId = (int)$ad['account_id'];
        $today = gmdate('Y-m-d');

        $conn->begin_transaction();
        try {
            $ins = $conn->prepare("
                INSERT INTO ad_events
                (creative_id, ad_set_id, campaign_id, account_id, publisher_site_id, ad_unit_id, event_type,
                 user_socialgem_id, placement, ad_format, context_note_id, page_url, page_title, context_mood,
                 match_score, ecpm_score, dwell_seconds, time_to_click_ms, charged_usd, publisher_earning_usd,
                 device_type, country, ip_hash, ua_hash, visitor_token_hash, is_valid, fraud_reason)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param(
                'iiiiiissssisssddiiddsssssis',
                $creativeId, $adSetId, $campaignId, $accountId, $pubSiteId, $adUnitId, $loggedEventType,
                $userId, $placement, $adFormat, $contextNoteId, $pageUrl, $pageTitle, $contextMood,
                $matchScore, $ecpmScore, $dwellSeconds, $timeToClickMs, $chargedUsd, $pubEarningUsd,
                $deviceType, $country, $ipHash, $uaHash, $visitorHash, $isValid, $fraudReason
            );
            $ins->execute();
            $ins->close();

            if ($isValid === 0 && $eventType === 'click') {
                $conn->query("UPDATE ad_creatives SET invalid_clicks = invalid_clicks + 1 WHERE id = $creativeId");
                $conn->query("
                    INSERT INTO ad_daily_stats (stat_date, creative_id, campaign_id, account_id, placement, ad_format, invalid_clicks)
                    VALUES ('$today', $creativeId, $campaignId, $accountId, '" . $conn->real_escape_string($placement) . "', '$adFormat', 1)
                    ON DUPLICATE KEY UPDATE invalid_clicks = invalid_clicks + 1
                ");
                if ($pubSiteId) {
                    $conn->query("UPDATE ad_publisher_sites SET total_invalid_clicks = total_invalid_clicks + 1 WHERE id = $pubSiteId");
                    if ($pubAccountId > 0) {
                        $conn->query("
                            INSERT INTO ad_publisher_daily_stats (stat_date, site_id, account_id, ad_format, invalid_clicks)
                            VALUES ('$today', $pubSiteId, $pubAccountId, '$adFormat', 1)
                            ON DUPLICATE KEY UPDATE invalid_clicks = invalid_clicks + 1
                        ");
                    }
                }
                FraudGuard::recordFraudAndMaybeRestrict($conn, [
                    'creative_id'       => $creativeId,
                    'account_id'        => $pubAccountId > 0 ? $pubAccountId : $accountId,
                    'publisher_site_id' => $pubSiteId ?: 0,
                    'user_socialgem_id' => $userId,
                    'reason'            => $fraudReason ?: 'invalid_click',
                    'severity'          => $fg['severity'],
                    'risk_delta'        => $fg['risk_delta'],
                    'ip_hash'           => $ipHash,
                    'details'           => "Blocked click on {$placement} ({$adFormat}) URL: " . ($pageUrl ?: 'app'),
                ]);
            }

            if ($isValid === 1) {
                $impInc  = $eventType === 'impression' ? 1 : 0;
                $viewInc = $eventType === 'viewable' ? 1 : 0;
                $clkInc  = $eventType === 'click' ? 1 : 0;
                $convInc = $eventType === 'conversion' ? 1 : 0;
                $hideInc = $eventType === 'hide' ? 1 : 0;

                $uCr = $conn->prepare("
                    UPDATE ad_creatives
                    SET impressions = impressions + ?, viewable_impressions = viewable_impressions + ?,
                        clicks = clicks + ?, conversions = conversions + ?, hides = hides + ?, spent_usd = spent_usd + ?
                    WHERE id = ?
                ");
                $uCr->bind_param('iiiiidi', $impInc, $viewInc, $clkInc, $convInc, $hideInc, $chargedUsd, $creativeId);
                $uCr->execute();
                $uCr->close();

                $uCp = $conn->prepare("
                    UPDATE ad_campaigns
                    SET total_impressions = total_impressions + ?, total_clicks = total_clicks + ?,
                        total_conversions = total_conversions + ?, spent_usd = spent_usd + ?,
                        spent_today_usd = IF(spent_today_date = ?, spent_today_usd + ?, ?),
                        spent_today_date = ?
                    WHERE id = ?
                ");
                $uCp->bind_param('iiidsddsi', $impInc, $clkInc, $convInc, $chargedUsd, $today, $chargedUsd, $chargedUsd, $today, $campaignId);
                $uCp->execute();
                $uCp->close();

                $uDs = $conn->prepare("
                    INSERT INTO ad_daily_stats
                    (stat_date, creative_id, campaign_id, account_id, placement, ad_format, impressions, viewable_impressions, clicks, conversions, hides, spend_usd, publisher_earning_usd)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        impressions = impressions + VALUES(impressions),
                        viewable_impressions = viewable_impressions + VALUES(viewable_impressions),
                        clicks = clicks + VALUES(clicks),
                        conversions = conversions + VALUES(conversions),
                        hides = hides + VALUES(hides),
                        spend_usd = spend_usd + VALUES(spend_usd),
                        publisher_earning_usd = publisher_earning_usd + VALUES(publisher_earning_usd)
                ");
                $uDs->bind_param('siiissiiiiidd', $today, $creativeId, $campaignId, $accountId, $placement, $adFormat, $impInc, $viewInc, $clkInc, $convInc, $hideInc, $chargedUsd, $pubEarningUsd);
                $uDs->execute();
                $uDs->close();

                // Advertiser wallet charge
                if ($chargedUsd > 0) {
                    $uAcc = $conn->prepare("UPDATE ad_accounts SET wallet_balance_usd = GREATEST(0, wallet_balance_usd - ?), lifetime_spent_usd = lifetime_spent_usd + ? WHERE id = ?");
                    $uAcc->bind_param('ddi', $chargedUsd, $chargedUsd, $accountId);
                    $uAcc->execute();
                    $uAcc->close();

                    $bRes = $conn->query("SELECT wallet_balance_usd FROM ad_accounts WHERE id = $accountId LIMIT 1");
                    $newBal = $bRes ? (float)($bRes->fetch_assoc()['wallet_balance_usd'] ?? 0) : 0;
                    $negAmt = -$chargedUsd;
                    $desc = ucfirst($eventType) . " charge ({$placement})";
                    $txStmt = $conn->prepare("INSERT INTO ad_wallet_transactions (account_id, tx_type, amount_usd, balance_after_usd, status, campaign_id, description) VALUES (?, 'spend_charge', ?, ?, 'completed', ?, ?)");
                    $txStmt->bind_param('iddis', $accountId, $negAmt, $newBal, $campaignId, $desc);
                    $txStmt->execute();
                    $txStmt->close();
                }

                // Publisher site & Net-30 daily earnings credit
                if ($pubSiteId && $pubAccountId > 0) {
                    $conn->query("UPDATE ad_publisher_sites SET total_impressions = total_impressions + $impInc, total_clicks = total_clicks + $clkInc, total_earnings_usd = total_earnings_usd + $pubEarningUsd, last_seen_at = NOW() WHERE id = $pubSiteId");
                    if ($adUnitId) {
                        $conn->query("UPDATE ad_publisher_units SET total_impressions = total_impressions + $impInc, total_clicks = total_clicks + $clkInc, total_earnings_usd = total_earnings_usd + $pubEarningUsd WHERE id = $adUnitId");
                    }
                    $pds = $conn->prepare("
                        INSERT INTO ad_publisher_daily_stats (stat_date, site_id, account_id, ad_format, impressions, valid_clicks, earnings_usd)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            impressions = impressions + VALUES(impressions),
                            valid_clicks = valid_clicks + VALUES(valid_clicks),
                            earnings_usd = earnings_usd + VALUES(earnings_usd)
                    ");
                    $pds->bind_param('siisiid', $today, $pubSiteId, $pubAccountId, $adFormat, $impInc, $clkInc, $pubEarningUsd);
                    $pds->execute();
                    $pds->close();
                }
            }

            $conn->commit();
            return [
                'success'             => true,
                'event_type'          => $loggedEventType,
                'is_valid'            => (bool)$isValid,
                'charged_usd'         => $chargedUsd,
                'publisher_earning'   => $pubEarningUsd,
                'fraud_reason'        => $fraudReason,
            ];
        } catch (\Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'error' => 'Tracking failed'];
        }
    }
}
