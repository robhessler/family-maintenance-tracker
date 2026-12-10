<?php

declare(strict_types=1);

namespace FMT\Support;

use FMT\Storage\Database;
use Throwable;

/**
 * Host capability checks for the hosting checklist (docs/HOSTING_CHECKLIST.md).
 * Output is operational status only: no secrets, no personal data.
 */
final class Diagnostics
{
    public const OK = 'OK';
    public const WARN = 'WARN';
    public const FAIL = 'FAIL';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $results = [];

    public function __construct(private readonly ?Config $config)
    {
    }

    /** @return list<array{0: string, 1: string, 2: string}> [status, check, detail] */
    public function run(): array
    {
        $this->results = [];
        $this->php();
        $this->crypto();
        $this->limits();
        if ($this->config === null) {
            $this->add(self::FAIL, 'Configuration', 'Not found. Copy config/config.example.php first.');
            return $this->results;
        }
        $this->database();
        $this->storage();
        $this->tools();
        $this->smtp();
        return $this->results;
    }

    public function hasFailures(): bool
    {
        foreach ($this->results as [$status]) {
            if ($status === self::FAIL) {
                return true;
            }
        }
        return false;
    }

    private function add(string $status, string $check, string $detail): void
    {
        $this->results[] = [$status, $check, $detail];
    }

    private function php(): void
    {
        $v = PHP_VERSION;
        $this->add(version_compare($v, '8.4.0', '>=') ? self::OK : (version_compare($v, '8.3.0', '>=') ? self::WARN : self::FAIL), 'PHP version', $v . ' (target 8.4)');
        foreach (['pdo_mysql', 'sodium', 'mbstring', 'fileinfo', 'json', 'openssl'] as $ext) {
            $this->add(extension_loaded($ext) ? self::OK : self::FAIL, "Extension {$ext}", extension_loaded($ext) ? 'loaded' : 'missing (required)');
        }
        foreach (['intl' => 'locale formatting', 'gd' => 'safe image thumbnails', 'zip' => 'install/export packaging', 'curl' => 'off-server backup upload'] as $ext => $why) {
            $this->add(extension_loaded($ext) ? self::OK : self::WARN, "Extension {$ext}", extension_loaded($ext) ? 'loaded' : "missing (optional: {$why})");
        }
    }

    private function crypto(): void
    {
        $this->add(defined('PASSWORD_ARGON2ID') ? self::OK : self::WARN, 'Argon2id password hashing', defined('PASSWORD_ARGON2ID') ? 'available' : 'unavailable, bcrypt fallback with length guard');
        $stream = function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push');
        $this->add($stream ? self::OK : self::FAIL, 'Sodium secretstream (backup encryption)', $stream ? 'available' : 'missing');
        $aead = function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt');
        $this->add($aead ? self::OK : self::FAIL, 'Sodium XChaCha20-Poly1305 (field encryption)', $aead ? 'available' : 'missing');
    }

    private function limits(): void
    {
        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));
        $this->add($upload >= 10 * 1024 * 1024 ? self::OK : self::WARN, 'upload_max_filesize', ini_get('upload_max_filesize') . ' (need >= 10M)');
        $this->add($post > $upload ? self::OK : self::WARN, 'post_max_size', ini_get('post_max_size') . ' (should exceed upload_max_filesize)');
        $this->add(self::OK, 'memory_limit', (string) ini_get('memory_limit'));
        $this->add(self::OK, 'max_execution_time (web)', (string) ini_get('max_execution_time'));
        $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
        $this->add(self::OK, 'disable_functions', $disabled === [] ? 'none' : implode(', ', $disabled));
        $this->add(self::OK, 'open_basedir', ini_get('open_basedir') ?: 'not set');
        $this->add(ini_get('display_errors') && $this->config?->get('app.env') === 'production' ? self::FAIL : self::OK, 'display_errors', ini_get('display_errors') ? 'on' : 'off');
    }

    private function database(): void
    {
        try {
            $db = Database::fromConfig($this->config);
        } catch (Throwable $e) {
            $this->add(self::FAIL, 'Database connection', 'failed: ' . $e::class);
            return;
        }
        $version = (string) $db->one('SELECT VERSION() AS v')['v'];
        $isMaria = stripos($version, 'mariadb') !== false;
        $num = (string) preg_replace('/[^0-9.].*$/', '', $version);
        $checkOk = $isMaria ? version_compare($num, '10.4', '>=') : version_compare($num, '8.0.16', '>=');
        $this->add($checkOk ? self::OK : self::FAIL, 'Database version', $version . ($checkOk ? '' : ' (need MariaDB 10.4+ or MySQL 8.0.16+ for CHECK constraints)'));
        $engine = (string) $db->one('SELECT @@default_storage_engine AS e')['e'];
        $this->add(strtolower($engine) === 'innodb' ? self::OK : self::WARN, 'Default storage engine', $engine . ' (tables declare InnoDB explicitly)');
        $charset = $db->one('SELECT @@character_set_database AS c, @@collation_database AS k');
        $this->add($charset['c'] === 'utf8mb4' ? self::OK : self::WARN, 'Database charset', "{$charset['c']} / {$charset['k']}");
        try {
            $db->pdo()->exec('CREATE TEMPORARY TABLE fmt_diag_check (a INT, CONSTRAINT c CHECK (a > 0)) ENGINE=InnoDB');
            $enforced = true;
            try {
                $db->pdo()->exec('INSERT INTO fmt_diag_check VALUES (0)');
                $enforced = false;
            } catch (Throwable) {
            }
            $db->pdo()->exec('DROP TEMPORARY TABLE fmt_diag_check');
            $this->add($enforced ? self::OK : self::FAIL, 'CHECK constraints enforced', $enforced ? 'yes' : 'no');
        } catch (Throwable $e) {
            $this->add(self::WARN, 'CHECK constraints enforced', 'could not test (no TEMPORARY TABLE privilege?)');
        }
    }

    private function storage(): void
    {
        $path = (string) $this->config->get('app.storage_path', '');
        if ($path === '' || !is_dir($path)) {
            $this->add(self::FAIL, 'Storage path', 'missing or not a directory');
            return;
        }
        $this->add(is_writable($path) ? self::OK : self::FAIL, 'Storage path writable', is_writable($path) ? 'yes' : 'no');
        $public = realpath(dirname(__DIR__, 2) . '/public') ?: '';
        $real = realpath($path) ?: $path;
        $inside = $public !== '' && str_starts_with($real . '/', $public . '/');
        $this->add($inside ? self::FAIL : self::OK, 'Storage outside web root', $inside ? 'NO: storage is inside public/' : 'yes');
        $free = @disk_free_space($path);
        $this->add($free !== false && $free > 1024 ** 3 ? self::OK : self::WARN, 'Free disk space', $free === false ? 'unknown' : round($free / 1024 ** 3, 1) . ' GB (quota may be lower; check cPanel)');
    }

    private function tools(): void
    {
        $canExec = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
        if (!$canExec) {
            $this->add(self::WARN, 'mysqldump', 'exec() disabled; backups will use the PHP dumper');
            return;
        }
        foreach (['mysqldump', 'mariadb-dump'] as $bin) {
            $out = [];
            @exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $out);
            if ($out !== []) {
                $this->add(self::OK, 'Dump tool', $bin . ' found');
                return;
            }
        }
        $this->add(self::WARN, 'Dump tool', 'mysqldump not found; backups will use the PHP dumper');
    }

    private function smtp(): void
    {
        if ($this->config->get('mail.transport') !== 'smtp') {
            $this->add(self::WARN, 'SMTP', 'transport is "' . $this->config->get('mail.transport', 'sink') . '" (no real email)');
            return;
        }
        $host = (string) $this->config->get('mail.smtp.host', '');
        $port = (int) $this->config->get('mail.smtp.port', 587);
        $conn = @fsockopen($host, $port, $errno, $errstr, 5);
        if ($conn) {
            fclose($conn);
        }
        $this->add($conn ? self::OK : self::FAIL, 'SMTP reachable', "{$host}:{$port} " . ($conn ? 'open' : 'unreachable'));
    }

    public static function bytes(string $ini): int
    {
        $ini = trim($ini);
        if ($ini === '' || $ini === '-1') {
            return PHP_INT_MAX;
        }
        $unit = strtolower(substr($ini, -1));
        $n = (int) $ini;
        return match ($unit) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
