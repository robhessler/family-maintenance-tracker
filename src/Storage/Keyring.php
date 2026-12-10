<?php

declare(strict_types=1);

namespace FMT\Storage;

use RuntimeException;

/**
 * Server-side keys, kept in a server-only folder (config keys.path), never in Git.
 *
 * keys.json: {"current": 1, "keys": {"1": "<base64 32 bytes>"}, "hmac": "<base64 32 bytes>"}
 *  - versioned data keys encrypt secrets (TOTP seeds) and medical content (later stages)
 *  - hmac key derives CSRF tokens and hashes of rate-limit subjects
 * Rotation adds a new version; old versions stay until re-encryption finishes.
 */
final class Keyring
{
    /** @param array<int, string> $keys */
    private function __construct(private readonly int $current, private readonly array $keys, private readonly string $hmac)
    {
    }

    public static function load(string $dir): self
    {
        $file = rtrim($dir, '/') . '/keys.json';
        if (!is_file($file)) {
            throw new RuntimeException('Key file not found. Run php bin/generate-keys.php.');
        }
        $data = json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
        $keys = [];
        foreach ($data['keys'] as $version => $b64) {
            $keys[(int) $version] = self::decode($b64);
        }
        return new self((int) $data['current'], $keys, self::decode($data['hmac']));
    }

    /** Creates a fresh key file; refuses to overwrite an existing one. */
    public static function generate(string $dir): void
    {
        $file = rtrim($dir, '/') . '/keys.json';
        if (file_exists($file)) {
            throw new RuntimeException('Key file already exists; refusing to overwrite.');
        }
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new RuntimeException('Cannot create key folder.');
        }
        $json = json_encode([
            'current' => 1,
            'keys' => ['1' => base64_encode(sodium_crypto_aead_xchacha20poly1305_ietf_keygen())],
            'hmac' => base64_encode(random_bytes(32)),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $old = umask(0077);
        try {
            file_put_contents($file, $json, LOCK_EX);
        } finally {
            umask($old);
        }
        chmod($file, 0600);
    }

    /** For tests only. */
    public static function ephemeral(): self
    {
        return new self(1, [1 => sodium_crypto_aead_xchacha20poly1305_ietf_keygen()], random_bytes(32));
    }

    /**
     * Authenticated encryption. $context is bound as associated data (e.g. "totp:<user id>"),
     * so a ciphertext copied into another row or field fails to decrypt.
     * Format: version (2 bytes) || nonce (24) || ciphertext+tag.
     */
    public function encrypt(string $plaintext, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $context, $nonce, $this->keys[$this->current]);
        return pack('n', $this->current) . $nonce . $cipher;
    }

    public function decrypt(string $blob, string $context): string
    {
        if (strlen($blob) < 2 + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + 16) {
            throw new RuntimeException('Ciphertext too short');
        }
        $version = unpack('n', substr($blob, 0, 2))[1];
        $key = $this->keys[$version] ?? throw new RuntimeException('Unknown key version');
        $nonce = substr($blob, 2, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($blob, 2 + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES), $context, $nonce, $key);
        if ($plain === false) {
            throw new RuntimeException('Decryption failed');
        }
        return $plain;
    }

    public function currentVersion(): int
    {
        return $this->current;
    }

    public function hmac(string $purpose, string $data): string
    {
        return hash_hmac('sha256', $purpose . "\0" . $data, $this->hmac, true);
    }

    private static function decode(string $b64): string
    {
        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('Malformed key');
        }
        return $raw;
    }
}
