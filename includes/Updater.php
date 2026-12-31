<?php
/**
 * SocialGem Ads Platform — 1-Click GitHub Platform & Database Updater
 * Pulls latest code zipball from GitHub (preserving config/config.php & uploads/)
 * and automatically executes any unapplied SQL migrations in sql/.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Cache.php';

class SGUpdater
{
    private const PROTECTED_PATHS = [
        'config/config.php',
        'uploads',
        '.env',
        '.git',
    ];

    public static function localVersion(): array
    {
        $path = dirname(__DIR__) . '/version.json';
        $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
        return [
            'version'     => $data['version'] ?? SGDB::setting('app_version', '1.0.0'),
            'released_at' => $data['released_at'] ?? '',
            'changelog'   => $data['changelog'] ?? '',
            'last_commit' => SGDB::setting('last_updated_commit', ''),
        ];
    }

    private static function githubGet(string $url, string $token = '', bool $binary = false): array
    {
        $headers = [
            'User-Agent: SocialGemAds-Updater/1.0',
            'Accept: ' . ($binary ? '*/*' : 'application/vnd.github+json'),
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => $binary ? 60 : 12,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return ['code' => $code, 'body' => $body, 'error' => $err];
    }

    /**
     * Check local version vs GitHub latest commit & version.json + list pending SQL migrations.
     */
    public static function checkStatus(): array
    {
        $settings = SGDB::settings(true);
        $owner    = trim((string)($settings['github_repo_owner'] ?? ''));
        $repo     = trim((string)($settings['github_repo_name'] ?? 'SocialGemADS'));
        $branch   = trim((string)($settings['github_branch'] ?? 'main'));
        $token    = trim((string)($settings['github_token'] ?? ''));

        $local = self::localVersion();
        $pendingSql = self::getPendingMigrations();

        $remote = [
            'configured'   => ($owner !== '' && $repo !== ''),
            'reachable'    => false,
            'commit_sha'   => '',
            'commit_msg'   => '',
            'commit_date'  => '',
            'version'      => '',
            'changelog'    => '',
            'update_avail' => false,
            'error'        => null,
        ];

        if ($owner !== '' && $repo !== '') {
            $cRes = self::githubGet("https://api.github.com/repos/{$owner}/{$repo}/commits/{$branch}", $token);
            if ($cRes['code'] === 200 && $cRes['body']) {
                $cData = json_decode($cRes['body'], true);
                $remote['reachable']   = true;
                $remote['commit_sha']  = substr((string)($cData['sha'] ?? ''), 0, 7);
                $remote['commit_msg']  = (string)($cData['commit']['message'] ?? '');
                $remote['commit_date'] = (string)($cData['commit']['committer']['date'] ?? '');

                // Try reading remote version.json
                $vRes = self::githubGet("https://api.github.com/repos/{$owner}/{$repo}/contents/version.json?ref={$branch}", $token);
                if ($vRes['code'] === 200 && $vRes['body']) {
                    $vWrap = json_decode($vRes['body'], true);
                    if (!empty($vWrap['content'])) {
                        $vData = json_decode((string)base64_decode($vWrap['content']), true);
                        $remote['version']   = (string)($vData['version'] ?? '');
                        $remote['changelog'] = (string)($vData['changelog'] ?? '');
                    }
                }

                $remote['update_avail'] = (
                    ($remote['commit_sha'] !== '' && $remote['commit_sha'] !== $local['last_commit'])
                    || ($remote['version'] !== '' && version_compare($remote['version'], $local['version'], '>'))
                    || !empty($pendingSql)
                );
            } else {
                $remote['error'] = "GitHub API returned HTTP {$cRes['code']}" . ($cRes['error'] ? " ({$cRes['error']})" : '');
            }
        }

        return [
            'local'              => $local,
            'remote'             => $remote,
            'pending_migrations' => $pendingSql,
            'zip_supported'      => class_exists('ZipArchive'),
            'repo_slug'          => $owner !== '' ? "{$owner}/{$repo}@{$branch}" : '',
        ];
    }

    /**
     * List all SQL migration files not yet recorded in ad_schema_migrations.
     */
    public static function getPendingMigrations(): array
    {
        $conn = SGDB::tryConn();
        if (!$conn) return [];

        @$conn->query("CREATE TABLE IF NOT EXISTS `ad_schema_migrations` (`migration_name` varchar(160) NOT NULL, `applied_at` timestamp NOT NULL DEFAULT current_timestamp(), PRIMARY KEY (`migration_name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $applied = [];
        $res = @$conn->query("SELECT migration_name FROM ad_schema_migrations");
        if ($res) {
            while ($r = $res->fetch_assoc()) $applied[$r['migration_name']] = true;
        }

        $sqlDir = dirname(__DIR__) . '/sql';
        $candidates = array_merge(
            glob($sqlDir . '/ads_upgrade_*.sql') ?: [],
            glob($sqlDir . '/migrations/*.sql') ?: []
        );
        sort($candidates);

        $pending = [];
        foreach ($candidates as $file) {
            $name = basename($file);
            if (!isset($applied[$name])) {
                $pending[] = $name;
            }
        }
        return $pending;
    }

    /**
     * Execute all pending SQL migrations safely and record them.
     */
    public static function runPendingMigrations(): array
    {
        $conn = SGDB::conn();
        $pending = self::getPendingMigrations();
        $applied = [];
        $errors  = [];

        foreach ($pending as $name) {
            $path = dirname(__DIR__) . '/sql/' . $name;
            if (!is_file($path)) {
                $path = dirname(__DIR__) . '/sql/migrations/' . $name;
            }
            if (!is_file($path)) continue;

            $sql = (string)file_get_contents($path);
            // Strip single-line SQL comments
            $sql = preg_replace('/^\s*--.*$/m', '', $sql);
            // Skip USE statements in case DB name differs from default
            $sql = preg_replace('/^\s*USE\s+`?[^;`]+`?\s*;/im', '', $sql);

            $statements = array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql)));
            $fileOk = true;

            foreach ($statements as $stmt) {
                if ($stmt === '') continue;
                if (!@$conn->query($stmt)) {
                    $errno = (int)$conn->errno;
                    // Ignore idempotent "already exists" / "duplicate column/key" MariaDB codes
                    if (!in_array($errno, [1050, 1060, 1061, 1062], true)) {
                        $errors[] = "{$name}: [{$errno}] {$conn->error}";
                        $fileOk = false;
                    }
                }
            }

            if ($fileOk) {
                $ins = $conn->prepare("INSERT IGNORE INTO ad_schema_migrations (migration_name) VALUES (?)");
                $ins->bind_param('s', $name);
                $ins->execute();
                $ins->close();
                $applied[] = $name;
            }
        }

        return ['applied' => $applied, 'errors' => $errors];
    }

    /**
     * 1-Click Update Platform Files from GitHub + Run Pending DB Migrations.
     */
    public static function updateFromGitHub(): array
    {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'error' => 'PHP ZipArchive extension is required for 1-click file updates.'];
        }

        $settings = SGDB::settings(true);
        $owner    = trim((string)($settings['github_repo_owner'] ?? ''));
        $repo     = trim((string)($settings['github_repo_name'] ?? 'SocialGemADS'));
        $branch   = trim((string)($settings['github_branch'] ?? 'main'));
        $token    = trim((string)($settings['github_token'] ?? ''));

        if ($owner === '' || $repo === '') {
            return ['success' => false, 'error' => 'Set your GitHub Repo Owner and Repo Name first.'];
        }

        // Fetch latest commit SHA for tracking
        $status = self::checkStatus();
        $latestSha = $status['remote']['commit_sha'] ?? '';

        $zipRes = self::githubGet("https://api.github.com/repos/{$owner}/{$repo}/zipball/{$branch}", $token, true);
        if ($zipRes['code'] !== 200 || empty($zipRes['body'])) {
            return ['success' => false, 'error' => "Failed to download GitHub archive (HTTP {$zipRes['code']}). Check repo name, branch, or token."];
        }

        $tmpDir = rtrim(sys_get_temp_dir(), '/\\') . '/sg_update_' . bin2hex(random_bytes(5));
        @mkdir($tmpDir, 0755, true);
        $zipPath = $tmpDir . '/release.zip';
        file_put_contents($zipPath, $zipRes['body']);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['success' => false, 'error' => 'Downloaded archive could not be extracted.'];
        }
        $extractDir = $tmpDir . '/src';
        $zip->extractTo($extractDir);
        $zip->close();

        // GitHub zipball puts all files inside a single top-level folder
        $entries = array_values(array_filter(glob($extractDir . '/*') ?: [], 'is_dir'));
        if (empty($entries)) {
            return ['success' => false, 'error' => 'Unexpected archive structure.'];
        }
        $sourceRoot = $entries[0];
        $targetRoot = dirname(__DIR__);

        $updatedFiles = 0;
        $skippedFiles = [];

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $item) {
            $relPath = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($sourceRoot))), '/');
            if ($relPath === '') continue;

            // Skip protected paths (never overwrite live config/config.php or uploads/)
            $isProtected = false;
            foreach (self::PROTECTED_PATHS as $prot) {
                if ($relPath === $prot || str_starts_with($relPath, $prot . '/')) {
                    $isProtected = true;
                    break;
                }
            }
            if ($isProtected) {
                $skippedFiles[] = $relPath;
                continue;
            }

            $destPath = $targetRoot . '/' . $relPath;
            if ($item->isDir()) {
                if (!is_dir($destPath)) @mkdir($destPath, 0755, true);
            } else {
                $parent = dirname($destPath);
                if (!is_dir($parent)) @mkdir($parent, 0755, true);
                if (@copy($item->getPathname(), $destPath)) {
                    $updatedFiles++;
                }
            }
        }

        // Cleanup temp zip
        @unlink($zipPath);

        // Automatically run any newly pulled SQL migrations
        $dbResult = self::runPendingMigrations();

        // Record new version & commit SHA
        $newLocal = self::localVersion();
        $conn = SGDB::conn();
        $uStmt = $conn->prepare("INSERT INTO ad_platform_settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'updater') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ([['app_version', $newLocal['version']], ['last_updated_commit', $latestSha]] as $kv) {
            $uStmt->bind_param('ss', $kv[0], $kv[1]);
            $uStmt->execute();
        }
        $uStmt->close();
        SGCache::forget('settings');

        return [
            'success'           => true,
            'files_updated'     => $updatedFiles,
            'protected_skipped' => count($skippedFiles),
            'migrations_applied'=> $dbResult['applied'],
            'migration_errors'  => $dbResult['errors'],
            'new_version'       => $newLocal['version'],
            'commit_sha'        => $latestSha,
            'message'           => "Updated {$updatedFiles} files & applied " . count($dbResult['applied']) . " DB migration(s)!",
        ];
    }
}
