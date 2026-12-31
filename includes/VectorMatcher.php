<?php
/**
 * SocialGem Ads Platform — 768-Dim Vector & Gemini Embedding Engine
 * Seamlessly compatible with SocialGem's existing 768-dim vectors in:
 * - notes.embedding
 * - folders.embedding
 * - interests.embedding
 * - user_preference_vectors.vector
 */

require_once __DIR__ . '/db.php';

class VectorMatcher
{
    public static function parseVector(?string $json): ?array
    {
        if (empty($json)) return null;
        $vec = json_decode($json, true);
        if (!is_array($vec) || empty($vec)) return null;

        $out = [];
        foreach ($vec as $v) {
            if (!is_numeric($v)) return null;
            $out[] = (float)$v;
        }
        return $out;
    }

    public static function normalize(array $vec): ?array
    {
        $sumSq = 0.0;
        foreach ($vec as $v) {
            $sumSq += $v * $v;
        }
        if ($sumSq <= 1e-12) return null;
        $norm = sqrt($sumSq);
        $out = [];
        foreach ($vec as $v) {
            $out[] = $v / $norm;
        }
        return $out;
    }

    public static function cosineSimilarity(?array $a, ?array $b): float
    {
        if (!$a || !$b || count($a) !== count($b)) return 0.0;

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $len = count($a);

        for ($i = 0; $i < $len; $i++) {
            $av = (float)$a[$i];
            $bv = (float)$b[$i];
            $dot += $av * $bv;
            $normA += $av * $av;
            $normB += $bv * $bv;
        }

        if ($normA <= 1e-12 || $normB <= 1e-12) return 0.0;
        return max(-1.0, min(1.0, $dot / (sqrt($normA) * sqrt($normB))));
    }

    public static function blendWeighted(array $items): ?array
    {
        if (empty($items)) return null;
        $dim = null;
        $acc = [];

        foreach ($items as $entry) {
            $vec = $entry['vec'] ?? null;
            $weight = (float)($entry['weight'] ?? 0.0);
            if (!is_array($vec) || $weight <= 0.0) continue;

            if ($dim === null) {
                $dim = count($vec);
                if ($dim === 0) return null;
                $acc = array_fill(0, $dim, 0.0);
            } elseif (count($vec) !== $dim) {
                continue;
            }

            for ($i = 0; $i < $dim; $i++) {
                $acc[$i] += $vec[$i] * $weight;
            }
        }

        return $dim ? self::normalize($acc) : null;
    }

    public static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $R = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
           + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
        return 2.0 * $R * asin(min(1.0, sqrt($a)));
    }

    /**
     * Generate a 768-dim embedding via Gemini API if GEMINI_API_KEY is configured.
     * Falls back to blending selected SocialGem interest embeddings if no API key is present.
     */
    public static function embedText(string $text, array $fallbackInterestIds = []): ?array
    {
        $text = trim($text);
        if ($text !== '') {
            $cfg = SGDB::config()['embeddings'];
            if (!empty($cfg['enabled']) && !empty($cfg['api_key'])) {
                $model = $cfg['model'] ?? 'text-embedding-004';
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:embedContent?key=" . urlencode($cfg['api_key']);

                $payload = json_encode([
                    'model'   => "models/{$model}",
                    'content' => [
                        'parts' => [['text' => mb_substr($text, 0, 2000)]]
                    ]
                ]);

                $ch = curl_init($endpoint);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $payload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => (int)($cfg['timeout'] ?? 12),
                    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                ]);
                $res = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($code === 200 && $res) {
                    $decoded = json_decode($res, true);
                    $values = $decoded['embedding']['values'] ?? null;
                    if (is_array($values) && count($values) >= 128) {
                        return self::normalize(array_map('floatval', $values));
                    }
                }
            }
        }

        // Graceful fallback: centroid of selected SocialGem interests.embedding
        if (!empty($fallbackInterestIds)) {
            return self::centroidFromInterestIds($fallbackInterestIds);
        }

        return null;
    }

    public static function centroidFromInterestIds(array $interestIds): ?array
    {
        $conn = SGDB::tryConn();
        if (!$conn) return null;

        $ids = array_values(array_unique(array_filter(array_map('intval', $interestIds), fn($v) => $v > 0)));
        if (empty($ids)) return null;

        $in = implode(',', $ids);
        $res = @$conn->query("SELECT embedding FROM interests WHERE id IN ($in) AND embedding IS NOT NULL AND embedding <> ''");
        if (!$res) return null;

        $items = [];
        while ($row = $res->fetch_assoc()) {
            $vec = self::parseVector($row['embedding']);
            if ($vec) {
                $items[] = ['vec' => $vec, 'weight' => 1.0];
            }
        }

        return self::blendWeighted($items);
    }
}
