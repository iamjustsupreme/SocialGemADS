<?php
/**
 * SocialGem Ads Platform — OpenRTB 2.5 Demand Partner Adapter
 * Fans out unmatched Publisher Network inventory to configured external DSPs.
 */

require_once __DIR__ . '/db.php';

class OpenRTBAdapter
{
    public static function requestExternalBid(array $ctx): ?array
    {
        if (SGDB::setting('openrtb_enabled', '0') !== '1') return null;
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_openrtb_partners')) return null;

        $res = @$conn->query("SELECT * FROM ad_openrtb_partners WHERE is_active = 1 LIMIT 3");
        if (!$res || $res->num_rows === 0) return null;

        $reqId = 'rtb_' . bin2hex(random_bytes(8));
        $bestBid = null;

        while ($partner = $res->fetch_assoc()) {
            $payload = json_encode([
                'id'  => $reqId,
                'imp' => [[
                    'id'          => '1',
                    'bidfloor'    => (float)$partner['bid_floor_cpm'],
                    'bidfloorcur' => 'USD',
                    'native'      => ['ver' => '1.2'],
                ]],
                'site' => [
                    'page'   => (string)($ctx['page_url'] ?? ''),
                    'domain' => (string)($ctx['publisher_domain'] ?? ''),
                ],
                'device' => [
                    'ua'  => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    'geo' => ['country' => (string)($ctx['country'] ?? '')],
                ],
                'tmax' => max(80, (int)$partner['timeout_ms']),
            ]);

            $headers = ['Content-Type: application/json', 'x-openrtb-version: 2.5'];
            if (!empty($partner['auth_header'])) $headers[] = $partner['auth_header'];

            $ch = curl_init($partner['endpoint_url']);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS     => max(100, (int)$partner['timeout_ms']),
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            $raw = @curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code === 200 && $raw) {
                $resp = json_decode($raw, true);
                $bid = $resp['seatbid'][0]['bid'][0] ?? null;
                if ($bid && (float)($bid['price'] ?? 0) >= (float)$partner['bid_floor_cpm']) {
                    if ($bestBid === null || (float)$bid['price'] > $bestBid['price']) {
                        $bestBid = [
                            'partner_id' => (int)$partner['id'],
                            'price'      => (float)$bid['price'],
                            'adm'        => (string)($bid['adm'] ?? ''),
                            'nurl'       => (string)($bid['nurl'] ?? ''),
                            'crid'       => (string)($bid['crid'] ?? ''),
                        ];
                    }
                }
            }
        }

        if ($bestBid) {
            @$conn->query("UPDATE ad_openrtb_partners SET total_wins = total_wins + 1 WHERE id = " . (int)$bestBid['partner_id']);
        }
        return $bestBid;
    }
}
