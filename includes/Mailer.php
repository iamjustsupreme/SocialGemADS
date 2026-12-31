<?php
/**
 * SocialGem Ads Platform — Transactional HTML Emailer
 * Supports Resend API or native PHP mail(), with branded Swiss Editorial HTML templates
 * and complete delivery logging in ad_email_logs.
 */

require_once __DIR__ . '/db.php';

class SGMailer
{
    public static function send(string $to, string $subject, string $headline, string $bodyHtml, string $ctaLabel = '', string $ctaUrl = '', ?int $accountId = null, string $template = 'general'): bool
    {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (SGDB::setting('email_enabled', '1') !== '1') {
            self::log($accountId, $to, $subject, $template, 'disabled', 'skipped', 'Email disabled in settings');
            return false;
        }

        $fromEmail = SGDB::setting('email_from_address', 'ads@socialgem.net');
        $fromName  = SGDB::setting('email_from_name', 'SocialGem Ads');
        $provider  = strtolower(trim((string)SGDB::setting('email_provider', 'php_mail')));
        $html      = self::renderTemplate($headline, $bodyHtml, $ctaLabel, $ctaUrl);

        $ok = false;
        $err = null;

        if ($provider === 'resend') {
            $apiKey = trim((string)SGDB::setting('resend_api_key', ''));
            if ($apiKey === '') {
                self::log($accountId, $to, $subject, $template, 'resend', 'failed', 'Missing Resend API key');
                return false;
            }
            $payload = json_encode([
                'from'    => "{$fromName} <{$fromEmail}>",
                'to'      => [$to],
                'subject' => $subject,
                'html'    => $html,
            ]);
            $ch = curl_init('https://api.resend.com/emails');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $apiKey,
                    'Content-Type: application/json',
                ],
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $ok = ($code >= 200 && $code < 300);
            if (!$ok) $err = substr((string)$raw, 0, 300);
        } else {
            $headers = [
                'MIME-Version: 1.0',
                'Content-type: text/html; charset=UTF-8',
                "From: {$fromName} <{$fromEmail}>",
                "Reply-To: {$fromEmail}",
            ];
            $ok = @mail($to, $subject, $html, implode("\r\n", $headers));
            if (!$ok) $err = 'PHP mail() returned false';
        }

        self::log($accountId, $to, $subject, $template, $provider, $ok ? 'sent' : 'failed', $err);
        return $ok;
    }

    public static function sendToAccount(int $accountId, string $subject, string $headline, string $bodyHtml, string $ctaLabel = '', string $ctaUrl = '', string $template = 'general'): bool
    {
        $conn = SGDB::tryConn();
        if (!$conn) return false;
        $r = @$conn->query("SELECT contact_email FROM ad_accounts WHERE id = $accountId LIMIT 1");
        $email = $r ? (string)($r->fetch_assoc()['contact_email'] ?? '') : '';
        if ($email === '') return false;
        return self::send($email, $subject, $headline, $bodyHtml, $ctaLabel, $ctaUrl, $accountId, $template);
    }

    private static function log(?int $accountId, string $to, string $subject, string $template, string $provider, string $status, ?string $err): void
    {
        $conn = SGDB::tryConn();
        if (!$conn || !SGDB::tableExists('ad_email_logs')) return;
        $stmt = @$conn->prepare("INSERT INTO ad_email_logs (account_id, recipient_email, subject, template, provider, status, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('issssss', $accountId, $to, $subject, $template, $provider, $status, $err);
            $stmt->execute();
            $stmt->close();
        }
    }

    private static function renderTemplate(string $headline, string $bodyHtml, string $ctaLabel, string $ctaUrl): string
    {
        $cta = '';
        if ($ctaLabel !== '' && $ctaUrl !== '') {
            $cta = '<div style="margin-top:24px;"><a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#141312;color:#ffffff;padding:12px 24px;border-radius:999px;font-size:12px;font-weight:700;text-decoration:none;text-transform:uppercase;letter-spacing:0.08em;">' . htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8') . '</a></div>';
        }
        return '<!DOCTYPE html><html><body style="margin:0;padding:32px 16px;background:#FAF9F6;font-family:-apple-system,BlinkMacSystemFont,Inter,sans-serif;color:#141312;">'
            . '<div style="max-width:540px;margin:0 auto;background:#ffffff;border:1px solid rgba(20,19,18,0.12);border-radius:22px;padding:32px;">'
            . '<div style="font-size:11px;font-weight:700;letter-spacing:0.18em;text-transform:uppercase;color:#007AFF;margin-bottom:12px;">SocialGem Ads</div>'
            . '<h1 style="font-size:24px;font-weight:600;line-height:1.25;margin:0 0 14px;color:#141312;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</h1>'
            . '<div style="font-size:14px;line-height:1.65;color:#52525B;">' . $bodyHtml . '</div>'
            . $cta
            . '<div style="margin-top:32px;padding-top:16px;border-top:1px solid rgba(20,19,18,0.08);font-size:11px;color:#A1A1AA;">SocialGem Ads Network &middot; The Social Journal</div>'
            . '</div></body></html>';
    }
}
