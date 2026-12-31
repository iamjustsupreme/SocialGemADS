<?php
/**
 * SocialGem Ads Platform — Advertiser Webhook Dispatcher (Slack / Zapier / Custom)
 */

require_once __DIR__ . '/db.php';

class WebhookDispatcher
{
    public static function dispatch(int $accountId, string $eventName, array $data): int
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_webhooks')) return 0;

        $res = @$conn->query("SELECT * FROM ad_webhooks WHERE account_id = $accountId AND is_active = 1");
        if (!$res) return 0;

        $sent = 0;
        while ($wh = $res->fetch_assoc()) {
            $events = json_decode($wh['events_json'] ?? '[]', true) ?: [];
            if (!empty($events) && !in_array('*', $events, true) && !in_array($eventName, $events, true)) {
                continue;
            }

            $isSlack = strpos($wh['target_url'], 'hooks.slack.com') !== false;
            $payloadArr = $isSlack
                ? ['text' => "*[SocialGem Ads]* `{$eventName}` — " . ($data['message'] ?? json_encode($data))]
                : ['event' => $eventName, 'timestamp' => gmdate('c'), 'account_id' => $accountId, 'data' => $data];

            $body = json_encode($payloadArr, JSON_UNESCAPED_SLASHES);
            $sig = hash_hmac('sha256', $body, (string)$wh['signing_secret']);

            $ch = curl_init($wh['target_url']);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'X-SG-Webhook-Event: ' . $eventName,
                    'X-SG-Webhook-Signature: sha256=' . $sig,
                ],
            ]);
            @curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $wid = (int)$wh['id'];
            @$conn->query("UPDATE ad_webhooks SET last_status_code = $code, last_fired_at = NOW() WHERE id = $wid");
            if ($code >= 200 && $code < 300) $sent++;
        }
        return $sent;
    }
}
