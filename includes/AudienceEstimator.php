<?php
/**
 * SocialGem Ads Platform — Live Audience Reach & Pricing Estimator
 * Queries real SocialGem signals: user_preference_vectors, user_interests,
 * user_interest_affinities, notes (context + geo), note_impressions, folder_followers.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/VectorMatcher.php';

class AudienceEstimator
{
    public static function estimate(array $params): array
    {
        $conn = SGDB::tryConn();
        $settings = SGDB::settings();

        $interestIds = array_values(array_unique(array_filter(array_map('intval', (array)($params['interest_ids'] ?? [])), fn($v) => $v > 0)));
        $moods       = array_values(array_filter(array_map('trim', (array)($params['moods'] ?? []))));
        $watching    = array_values(array_filter(array_map('trim', (array)($params['watching'] ?? []))));
        $listening   = array_values(array_filter(array_map('trim', (array)($params['listening'] ?? []))));
        $traveling   = array_values(array_filter(array_map('trim', (array)($params['traveling'] ?? []))));
        $playing     = array_values(array_filter(array_map('trim', (array)($params['playing'] ?? []))));
        $countries   = array_values(array_filter(array_map('strtoupper', array_map('trim', (array)($params['countries'] ?? [])))));
        $lat         = isset($params['lat']) && is_numeric($params['lat']) ? (float)$params['lat'] : null;
        $lng         = isset($params['lng']) && is_numeric($params['lng']) ? (float)$params['lng'] : null;
        $radiusKm    = isset($params['radius_km']) && is_numeric($params['radius_km']) ? max(5, min(2000, (int)$params['radius_km'])) : 50;
        $placements  = array_values(array_filter(array_map('trim', (array)($params['placements'] ?? ['feed_native']))));
        $audienceMode = in_array($params['audience_mode'] ?? 'targeted', ['broad', 'targeted', 'lookalike'], true) ? $params['audience_mode'] : 'targeted';
        $billingModel = in_array($params['billing_model'] ?? 'cpc', ['cpm', 'cpc', 'cpa'], true) ? $params['billing_model'] : 'cpc';
        $dailyBudget  = max((float)($settings['min_daily_budget_usd'] ?? 5.0), (float)($params['daily_budget_usd'] ?? 15.0));
        $semanticPrompt = trim((string)($params['semantic_prompt'] ?? ''));

        $totalUsers = 0;
        $activeVectorUsers = 0;
        $interestMatches = 0;
        $affinityMatches = 0;
        $contextMatches = 0;
        $geoMatches = 0;
        $semanticMatches = 0;
        $interestBreakdown = [];
        $hasLiveDb = false;

        if ($conn) {
            $hasLiveDb = true;

            // Count distinct addressable users across core SocialGem tables
            $uRes = @$conn->query("
                SELECT COUNT(DISTINCT uid) AS cnt FROM (
                    SELECT socialgem_id AS uid FROM users
                    UNION
                    SELECT user_socialgem_id AS uid FROM user_preference_vectors
                    UNION
                    SELECT user_socialgem_id AS uid FROM user_interests
                    UNION
                    SELECT user_socialgem_id AS uid FROM feed_user_state
                    UNION
                    SELECT DISTINCT user_socialgem_id AS uid FROM note_impressions
                ) t WHERE uid IS NOT NULL AND uid <> '' AND uid <> '0'
            ");
            if ($uRes && ($row = $uRes->fetch_assoc())) {
                $totalUsers = (int)$row['cnt'];
            }

            $vRes = @$conn->query("SELECT COUNT(*) AS cnt FROM user_preference_vectors");
            if ($vRes && ($row = $vRes->fetch_assoc())) {
                $activeVectorUsers = (int)$row['cnt'];
            }

            // Interest targeting (user_interests + user_interest_affinities)
            if (!empty($interestIds)) {
                $in = implode(',', $interestIds);
                $iRes = @$conn->query("
                    SELECT COUNT(DISTINCT user_socialgem_id) AS cnt FROM (
                        SELECT user_socialgem_id FROM user_interests WHERE interest_id IN ($in)
                        UNION
                        SELECT user_socialgem_id FROM user_interest_affinities WHERE interest_id IN ($in) AND affinity_score >= 0.5
                    ) m
                ");
                if ($iRes && ($row = $iRes->fetch_assoc())) {
                    $interestMatches = (int)$row['cnt'];
                }

                $bRes = @$conn->query("
                    SELECT i.id, i.title, i.icon, i.category,
                           (SELECT COUNT(*) FROM user_interests ui WHERE ui.interest_id = i.id) AS explicit_cnt,
                           (SELECT COUNT(*) FROM user_interest_affinities uia WHERE uia.interest_id = i.id) AS affinity_cnt
                    FROM interests i
                    WHERE i.id IN ($in)
                ");
                if ($bRes) {
                    while ($b = $bRes->fetch_assoc()) {
                        $interestBreakdown[] = [
                            'id'             => (int)$b['id'],
                            'title'          => $b['title'],
                            'icon'           => $b['icon'],
                            'category'       => $b['category'],
                            'explicit_users' => (int)$b['explicit_cnt'],
                            'affinity_users' => (int)$b['affinity_cnt'],
                        ];
                    }
                }
            }

            // Contextual mood / activity targeting against real notes
            $ctxWhere = [];
            $bindTypes = '';
            $bindVals = [];
            $map = [
                'postFeeling'   => $moods,
                'postWatching'  => $watching,
                'postListening' => $listening,
                'postTraveling' => $traveling,
                'postPlaying'   => $playing,
            ];
            foreach ($map as $col => $vals) {
                if (empty($vals)) continue;
                $orParts = [];
                foreach ($vals as $v) {
                    $orParts[] = "LOWER($col) LIKE ?";
                    $bindTypes .= 's';
                    $bindVals[] = '%' . strtolower($v) . '%';
                }
                $ctxWhere[] = '(' . implode(' OR ', $orParts) . ')';
            }
            if (!empty($ctxWhere)) {
                $sql = "SELECT COUNT(DISTINCT user_socialgem_id) AS cnt FROM notes WHERE is_secret = 0 AND user_socialgem_id <> '0' AND (" . implode(' OR ', $ctxWhere) . ")";
                $stmt = @$conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param($bindTypes, ...$bindVals);
                    $stmt->execute();
                    $r = $stmt->get_result()->fetch_assoc();
                    $contextMatches = (int)($r['cnt'] ?? 0);
                    $stmt->close();
                }
            }

            // Geo proximity targeting against notes lat/lng
            if ($lat !== null && $lng !== null) {
                $gStmt = @$conn->prepare("
                    SELECT DISTINCT user_socialgem_id, latitude, longitude
                    FROM notes
                    WHERE latitude IS NOT NULL AND longitude IS NOT NULL AND user_socialgem_id <> '0'
                    LIMIT 2000
                ");
                if ($gStmt) {
                    $gStmt->execute();
                    $gRes = $gStmt->get_result();
                    $matchedUsers = [];
                    while ($gr = $gRes->fetch_assoc()) {
                        $d = VectorMatcher::haversineKm($lat, $lng, (float)$gr['latitude'], (float)$gr['longitude']);
                        if ($d <= $radiusKm) {
                            $matchedUsers[$gr['user_socialgem_id']] = true;
                        }
                    }
                    $geoMatches = count($matchedUsers);
                    $gStmt->close();
                }
            }

            // Semantic vector match estimate (compare prompt or selected interest centroid against user_preference_vectors)
            if ($semanticPrompt !== '' || !empty($interestIds)) {
                $targetVec = VectorMatcher::embedText($semanticPrompt, $interestIds);
                if ($targetVec) {
                    $svRes = @$conn->query("SELECT vector FROM user_preference_vectors LIMIT 400");
                    if ($svRes) {
                        $checked = 0;
                        $hits = 0;
                        while ($sv = $svRes->fetch_assoc()) {
                            $uVec = VectorMatcher::parseVector($sv['vector']);
                            if ($uVec) {
                                $checked++;
                                if (VectorMatcher::cosineSimilarity($targetVec, $uVec) >= 0.48) {
                                    $hits++;
                                }
                            }
                        }
                        if ($checked > 0) {
                            $semanticMatches = (int)round(($hits / $checked) * max(1, $activeVectorUsers));
                        }
                    }
                }
            }
        }

        // Compute realistic reach estimate
        $baseTotal = max($totalUsers, 1);
        $hasFilters = (!empty($interestIds) || !empty($moods) || !empty($watching) || !empty($listening) || !empty($traveling) || !empty($playing) || ($lat !== null && $lng !== null) || $semanticPrompt !== '');

        if ($audienceMode === 'broad' || !$hasFilters) {
            $estimatedReach = $baseTotal;
            $precisionScore = 45;
        } else {
            $signals = [];
            if ($interestMatches > 0) $signals[] = $interestMatches;
            if ($semanticMatches > 0) $signals[] = $semanticMatches;
            if ($contextMatches > 0)  $signals[] = $contextMatches;
            if ($geoMatches > 0)      $signals[] = $geoMatches;

            if (!empty($signals)) {
                sort($signals);
                $primary = end($signals);
                // Blend narrowest & broadest signal for realistic union/intersection estimate
                $estimatedReach = (int)max(1, round(($primary * 0.72) + ($signals[0] * 0.28)));
                if ($audienceMode === 'lookalike') {
                    $estimatedReach = (int)min($baseTotal, round($estimatedReach * 1.45));
                }
            } else {
                $estimatedReach = (int)max(1, round($baseTotal * 0.35));
            }
            $precisionScore = min(98, 55 + (count($interestIds) * 6) + ($semanticPrompt !== '' ? 18 : 0) + (!empty($moods) ? 8 : 0) + ($lat !== null ? 10 : 0));
        }

        // Placement multiplier
        $placementMult = min(1.5, 0.8 + (count($placements) * 0.2));
        $estimatedImpressionsDay = (int)max(50, round(($dailyBudget / 2.60) * 1000 * $placementMult));

        // Suggested bid ranges based on precision & competition
        $minCpc = (float)($settings['min_cpc_usd'] ?? 0.08);
        $minCpm = (float)($settings['min_cpm_usd'] ?? 1.20);
        $demandFactor = 1.0 + (($precisionScore - 50) / 140.0);

        $suggestedCpmLow  = round(max($minCpm, 1.80 * $demandFactor), 2);
        $suggestedCpmHigh = round($suggestedCpmLow * 2.1, 2);
        $suggestedCpcLow  = round(max($minCpc, 0.14 * $demandFactor), 2);
        $suggestedCpcHigh = round($suggestedCpcLow * 2.2, 2);

        $estCtr = round(min(4.8, max(0.8, 1.15 + (($precisionScore - 45) * 0.042))), 2);
        $estClicksDay = (int)max(1, round($estimatedImpressionsDay * ($estCtr / 100)));

        $reachRatio = $baseTotal > 0 ? ($estimatedReach / $baseTotal) : 1;
        $audienceHealth = $reachRatio < 0.12 ? 'Specific' : ($reachRatio > 0.72 ? 'Broad' : 'Balanced');

        return [
            'has_live_db'                => $hasLiveDb,
            'total_network_users'        => $totalUsers,
            'active_vector_profiles'     => $activeVectorUsers,
            'estimated_reach'            => $estimatedReach,
            'audience_health'            => $audienceHealth,
            'precision_score'            => (int)$precisionScore,
            'estimated_daily_impressions'=> $estimatedImpressionsDay,
            'estimated_daily_clicks'     => $estClicksDay,
            'estimated_ctr_pct'          => $estCtr,
            'suggested_cpm_range'        => [$suggestedCpmLow, $suggestedCpmHigh],
            'suggested_cpc_range'        => [$suggestedCpcLow, $suggestedCpcHigh],
            'signals' => [
                'interest_matches' => $interestMatches,
                'semantic_matches' => $semanticMatches,
                'context_matches'  => $contextMatches,
                'geo_matches'      => $geoMatches,
            ],
            'interest_breakdown'         => $interestBreakdown,
        ];
    }
}
