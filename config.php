<?php
/**
 * Global configuration for the notes app.
 */
declare(strict_types=1);

// Directory where encrypted notes (*.enc) are stored.
define('DATA_DIR', __DIR__ . '/data');

// Extension of encrypted note files.
define('NOTE_EXT', '.md.enc');

// AES-256 parameters.
define('CIPHER', 'aes-256-cbc');
define('PBKDF2_ITERATIONS', 200000);

// Fixed salt used to derive the key from the password.
// It lives only in the code — no hash or salt is ever stored on disk.
// The user's password is used directly as the note encryption key.
define('KDF_SALT', 'Notyx::static-kdf-salt::v1');

// Autosave interval (seconds). The line below is rewritten automatically
// from "Settings" — its format must stay constant.
define('AUTOSAVE_SEC', 0.8);

// Absolute path to this file (needed to persist settings).
define('CONFIG_FILE', __FILE__);

// Session lifetime (seconds).
define('SESSION_LIFETIME', 3600 * 8);

if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0700, true);
}

// Session hardening before start.
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
session_set_cookie_params(['lifetime' => SESSION_LIFETIME, 'samesite' => 'Strict']);
