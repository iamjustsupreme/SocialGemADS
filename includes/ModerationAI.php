<?php
/**
 * SocialGem Ads Platform — Automated Creative Pre-Moderation Engine
 * Screens headlines, copy, and URLs for prohibited/scam signals before human review.
 * Returns ['score' => 0..100, 'flags' => [...], 'auto_reject' => bool]
 */

require_once __DIR__ . '/db.php';

class ModerationAI
{
    private const HIGH_RISK_TERMS = [
        'double your money', 'guaranteed profit', '100% free crypto', 'free bitcoin giveaway',
        'send usdt', 'porn', 'xxx video', 'escort service', 'hack any account', 'buy fake id',
        'miracle cure cancer', 'instant loan no check', 'whatsapp flip cash', 'ponzi',
    ];

    private const MEDIUM_RISK_TERMS = [
        'act now!!!', 'limited time only!!!', 'click here immediately', 'free money',
        'casino', 'betting tips', 'forex signal guaranteed', 'weight loss overnight',
    ];

    public static function evaluate(string $headline, string $body, string $ctaUrl): array
    {
        if (SGDB::setting('ai_premoderation_enabled', '1') !== '1') {
            return ['score' => 100.0, 'flags' => [], 'auto_reject' => false];
        }

        $blob = strtolower($headline . ' ' . $body . ' ' . $ctaUrl);
        $score = 100.0;
        $flags = [];

        foreach (self::HIGH_RISK_TERMS as $term) {
            if (strpos($blob, $term) !== false) {
                $score -= 45.0;
                $flags[] = 'prohibited_term:' . $term;
            }
        }
        foreach (self::MEDIUM_RISK_TERMS as $term) {
            if (strpos($blob, $term) !== false) {
                $score -= 18.0;
                $flags[] = 'sensational_claim:' . $term;
            }
        }

        // Excessive ALL-CAPS shouting check
        $letters = preg_replace('/[^a-zA-Z]/', '', $headline);
        if (strlen($letters) >= 12) {
            $upper = preg_replace('/[^A-Z]/', '', $letters);
            if ((strlen($upper) / strlen($letters)) > 0.78) {
                $score -= 15.0;
                $flags[] = 'excessive_caps';
            }
        }

        // Suspicious URL shorteners or raw IP URLs
        $host = strtolower((string)(parse_url($ctaUrl, PHP_URL_HOST) ?: ''));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $score -= 40.0;
            $flags[] = 'raw_ip_destination';
        }

        $score = max(0.0, min(100.0, $score));
        return [
            'score'       => $score,
            'flags'       => $flags,
            'auto_reject' => ($score < 45.0),
        ];
    }
}
