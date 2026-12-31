<?php
/**
 * SocialGem Ads Platform — Automated Publisher Payout Disbursement (Paystack Transfers)
 */

require_once __DIR__ . '/db.php';

class PayoutDisburser
{
    /**
     * Initiate a real NGN bank transfer via Paystack Transfers API.
     * Requires admin setting auto_payout_paystack_enabled = 1 and paystack_secret_key.
     * Destination format: "BANK_CODE:ACCOUNT_NUMBER" (e.g., "058:0123456789") or recipient code "RCP_..."
     */
    public static function disbursePaystack(array $payout): array
    {
        $settings = SGDB::settings();
        if (($settings['auto_payout_paystack_enabled'] ?? '0') !== '1') {
            return ['ok' => false, 'error' => 'Automated Paystack payouts are disabled in Admin Settings.'];
        }
        $secret = trim((string)($settings['paystack_secret_key'] ?? ''));
        if ($secret === '') {
            return ['ok' => false, 'error' => 'Paystack Secret Key is not configured.'];
        }

        $dest = trim((string)($payout['payout_destination'] ?? ''));
        $recipientCode = '';

        if (str_starts_with($dest, 'RCP_')) {
            $recipientCode = $dest;
        } elseif (preg_match('/^(\d{3,6}):(\d{10})$/', $dest, $m)) {
            // Create transfer recipient first
            $rcpRes = self::paystackPost('/transferrecipient', $secret, [
                'type'           => 'nuban',
                'name'           => $payout['display_name'] ?: ('Publisher #' . $payout['account_id']),
                'account_number' => $m[2],
                'bank_code'      => $m[1],
                'currency'       => 'NGN',
            ]);
            if (empty($rcpRes['status']) || empty($rcpRes['data']['recipient_code'])) {
                return ['ok' => false, 'error' => $rcpRes['message'] ?? 'Could not create Paystack transfer recipient.'];
            }
            $recipientCode = $rcpRes['data']['recipient_code'];
        } else {
            return ['ok' => false, 'error' => 'For automated Paystack transfer, destination must be BANK_CODE:ACCOUNT_NUMBER (e.g., 058:0123456789) or RCP_xxx.'];
        }

        $fx = max(1.0, (float)($settings['usd_to_ngn_rate'] ?? 1600));
        $amountNgnKobo = (int)round(((float)$payout['amount_usd']) * $fx * 100);
        $ref = 'SGPO-' . $payout['id'] . '-' . strtoupper(bin2hex(random_bytes(3)));

        $txRes = self::paystackPost('/transfer', $secret, [
            'source'    => 'balance',
            'amount'    => $amountNgnKobo,
            'recipient' => $recipientCode,
            'reference' => $ref,
            'reason'    => 'SocialGem Publisher Net-30 Payout #' . $payout['id'],
        ]);

        if (!empty($txRes['status'])) {
            return [
                'ok'        => true,
                'reference' => $txRes['data']['reference'] ?? $ref,
                'transfer_code' => $txRes['data']['transfer_code'] ?? '',
            ];
        }
        return ['ok' => false, 'error' => $txRes['message'] ?? 'Paystack transfer failed.'];
    }

    private static function paystackPost(string $path, string $secret, array $payload): array
    {
        $ch = curl_init('https://api.paystack.co' . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $secret,
                'Content-Type: application/json',
            ],
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
