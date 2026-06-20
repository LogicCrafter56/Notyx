<?php
/**
 * Authenticated AES-256 encryption (Encrypt-then-MAC).
 *
 * On-disk block format (binary):
 *   [IV: 16 bytes][HMAC-SHA256: 32 bytes][ciphertext: rest]
 *
 * The encryption and HMAC keys are derived from the master password via PBKDF2.
 */
declare(strict_types=1);

final class Crypto
{
    private string $encKey;   // 32 bytes — AES-256 key
    private string $macKey;   // 32 bytes — HMAC key

    public function __construct(string $masterKey)
    {
        // masterKey is the 64-byte material already derived via PBKDF2.
        if (strlen($masterKey) < 64) {
            throw new InvalidArgumentException('Insufficient key material length.');
        }
        $this->encKey = substr($masterKey, 0, 32);
        $this->macKey = substr($masterKey, 32, 32);
    }

    /** Derive 64 bytes of key material from a password and salt. */
    public static function deriveKey(string $password, string $salt): string
    {
        return hash_pbkdf2('sha256', $password, $salt, PBKDF2_ITERATIONS, 64, true);
    }

    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, CIPHER, $this->encKey, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new RuntimeException('Encryption failed.');
        }
        $mac = hash_hmac('sha256', $iv . $ciphertext, $this->macKey, true);
        return $iv . $mac . $ciphertext;
    }

    public function decrypt(string $blob): string
    {
        if (strlen($blob) < 48) {
            throw new RuntimeException('Corrupted encrypted file.');
        }
        $iv = substr($blob, 0, 16);
        $mac = substr($blob, 16, 32);
        $ciphertext = substr($blob, 48);

        $calcMac = hash_hmac('sha256', $iv . $ciphertext, $this->macKey, true);
        if (!hash_equals($calcMac, $mac)) {
            throw new RuntimeException('Invalid MAC — file was tampered with or the password is wrong.');
        }

        $plaintext = openssl_decrypt($ciphertext, CIPHER, $this->encKey, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed.');
        }
        return $plaintext;
    }
}
