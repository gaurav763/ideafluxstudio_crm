<?php
/**
 * Authenticated encryption helper for API keys & sensitive settings.
 * Uses AES-256-GCM with a protected local key file excluded from backups.
 */

declare(strict_types=1);

final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LEN = 12;
    private const TAG_LEN = 16;

    private static function getKey(): string
    {
        $envKey = getenv('YBT_APP_KEY');
        if (is_string($envKey) && strlen($envKey) >= 32) {
            return hash('sha256', $envKey, true);
        }

        $keyFile = (string)app_config('security.key_file');
        if (!is_file($keyFile)) {
            $dir = dirname($keyFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            $generated = base64_encode(random_bytes(32));
            if (@file_put_contents($keyFile, $generated, LOCK_EX) === false) {
                throw new RuntimeException('Encryption key file could not be created.');
            }
            @chmod($keyFile, 0600);
        }

        $raw = trim((string)@file_get_contents($keyFile));
        $decoded = base64_decode($raw, true);
        if ($decoded === false || strlen($decoded) < 32) {
            throw new RuntimeException('Application encryption key is invalid or unavailable.');
        }

        return substr($decoded, 0, 32);
    }

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = self::getKey();
        $iv = random_bytes(self::IV_LEN);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LEN);
        if ($ciphertext === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return 'v1:' . base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(string $payload): string
    {
        if ($payload === '') {
            return '';
        }
        if (!str_starts_with($payload, 'v1:')) {
            throw new RuntimeException('Unsupported encrypted payload format.');
        }
        $blob = base64_decode(substr($payload, 3), true);
        if ($blob === false || strlen($blob) <= (self::IV_LEN + self::TAG_LEN)) {
            throw new RuntimeException('Corrupted encrypted payload.');
        }
        $key = self::getKey();
        $iv = substr($blob, 0, self::IV_LEN);
        $tag = substr($blob, self::IV_LEN, self::TAG_LEN);
        $ciphertext = substr($blob, self::IV_LEN + self::TAG_LEN);
        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed. Application key may have changed.');
        }
        return $plaintext;
    }

    public static function maskKey(string $last4): string
    {
        if ($last4 === '') {
            return 'Not configured';
        }
        return '••••••••••••' . $last4;
    }
}
