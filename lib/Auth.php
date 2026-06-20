<?php
/**
 * Authentication without storing any data on disk.
 *
 * The user's password is turned directly into an AES-256 key (PBKDF2 with a
 * fixed, in-code salt). No hash, salt or verification blob is stored in files.
 *
 * Whether the password is correct is determined by trying to decrypt the first
 * existing note: if the MAC does not match, the password is wrong. For an empty
 * vault any password is accepted (it becomes the key for future notes).
 *
 * The derived key is kept in the session only for the duration of the session.
 */
declare(strict_types=1);

require_once __DIR__ . '/Crypto.php';

final class Auth
{
    /** Log in: the password becomes the encryption key. Returns true on success. */
    public static function login(string $password): bool
    {
        if ($password === '') {
            return false;
        }
        $key = Crypto::deriveKey($password, KDF_SALT);
        $crypto = new Crypto($key);

        // Verify the password by probing the first existing note. For an empty
        // vault any password is accepted (it becomes the key for new notes —
        // the "create a new vault" mode).
        $probe = self::firstNote(DATA_DIR);
        if ($probe !== null) {
            try {
                $crypto->decrypt((string) file_get_contents($probe));
            } catch (Throwable $e) {
                return false; // wrong password or corrupted file
            }
        }
        self::startSessionWithKey($key);
        return true;
    }

    /** Whether at least one note exists (decides create vs unlock mode). */
    public static function hasNotes(): bool
    {
        return self::firstNote(DATA_DIR) !== null;
    }

    public static function logout(): void
    {
        self::ensureSession();
        $_SESSION = [];
        session_destroy();
    }

    public static function check(): bool
    {
        self::ensureSession();
        if (empty($_SESSION['key']) || empty($_SESSION['ts'])) {
            return false;
        }
        if (time() - (int) $_SESSION['ts'] > SESSION_LIFETIME) {
            self::logout();
            return false;
        }
        $_SESSION['ts'] = time();
        return true;
    }

    /** Crypto object for the current session. */
    public static function crypto(): Crypto
    {
        self::ensureSession();
        if (empty($_SESSION['key'])) {
            throw new RuntimeException('Not authenticated.');
        }
        return new Crypto(base64_decode($_SESSION['key']));
    }

    /**
     * Change the password: verify the current one, re-encrypt every note with
     * the new key and update the key held in the session.
     */
    public static function changePassword(string $current, string $new): void
    {
        self::ensureSession();
        if (strlen($new) < 4) {
            throw new RuntimeException('New password must be at least 4 characters.');
        }
        $curKey = Crypto::deriveKey($current, KDF_SALT);
        if (empty($_SESSION['key']) || !hash_equals((string) $_SESSION['key'], base64_encode($curKey))) {
            throw new RuntimeException('Current password is incorrect.');
        }
        $newKey = Crypto::deriveKey($new, KDF_SALT);
        $old = new Crypto($curKey);
        $newCrypto = new Crypto($newKey);

        // Two passes: first decrypt everything (a failure breaks nothing), then
        // write the re-encrypted content back.
        $plains = [];
        foreach (self::collectNotes(DATA_DIR) as $file) {
            $plains[$file] = $old->decrypt((string) file_get_contents($file));
        }
        foreach ($plains as $file => $plain) {
            file_put_contents($file, $newCrypto->encrypt($plain), LOCK_EX);
        }

        $_SESSION['key'] = base64_encode($newKey);
        $_SESSION['ts'] = time();
    }

    private static function firstNote(string $dir): ?string
    {
        foreach (self::collectNotes($dir) as $file) {
            return $file;
        }
        return null;
    }

    /** Recursively collect absolute paths of all encrypted notes. */
    private static function collectNotes(string $dir): array
    {
        $out = [];
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $out = array_merge($out, self::collectNotes($path));
            } elseif (str_ends_with($entry, NOTE_EXT)) {
                $out[] = $path;
            }
        }
        return $out;
    }

    private static function startSessionWithKey(string $key): void
    {
        self::ensureSession();
        session_regenerate_id(true);
        $_SESSION['key'] = base64_encode($key);
        $_SESSION['ts'] = time();
    }

    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}
