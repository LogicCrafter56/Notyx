<?php
/**
 * JSON API for the notes app.
 * Every action except status/login/logout requires authentication.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/I18n.php';
require_once __DIR__ . '/lib/Auth.php';
require_once __DIR__ . '/lib/Notes.php';
require_once __DIR__ . '/lib/Settings.php';

I18n::init($_COOKIE['lang'] ?? null);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input(): array
{
    $raw = file_get_contents('php://input');
    $json = json_decode((string) $raw, true);
    if (is_array($json)) {
        return $json + $_REQUEST;
    }
    return $_REQUEST;
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$req = input();

try {
    switch ($action) {
        // --- Public actions ---
        case 'status':
            respond([
                'ok'       => true,
                'authed'   => Auth::check(),
                'hasNotes' => Auth::hasNotes(),
                'autosave' => AUTOSAVE_SEC,
            ]);

        case 'login':
            if (Auth::login((string) ($req['password'] ?? ''))) {
                respond(['ok' => true]);
            }
            respond(['ok' => false, 'error' => I18n::t('Invalid password.')], 401);

        case 'logout':
            Auth::logout();
            respond(['ok' => true]);
    }

    // --- Protected actions ---
    if (!Auth::check()) {
        respond(['ok' => false, 'error' => I18n::t('Authentication required.')], 401);
    }

    switch ($action) {
        case 'tree':
            respond(['ok' => true, 'tree' => Notes::tree()]);

        case 'read':
            respond(['ok' => true, 'content' => Notes::read((string) ($req['path'] ?? ''))]);

        case 'save':
            Notes::save((string) ($req['path'] ?? ''), (string) ($req['content'] ?? ''));
            respond(['ok' => true]);

        case 'create':
            Notes::create((string) ($req['path'] ?? ''));
            respond(['ok' => true]);

        case 'import':
            $path = Notes::import((string) ($req['path'] ?? ''), (string) ($req['content'] ?? ''));
            respond(['ok' => true, 'path' => $path]);

        case 'delete':
            Notes::delete((string) ($req['path'] ?? ''));
            respond(['ok' => true]);

        case 'rename':
            Notes::rename((string) ($req['from'] ?? ''), (string) ($req['to'] ?? ''));
            respond(['ok' => true]);

        case 'mkdir':
            Notes::createFolder((string) ($req['path'] ?? ''));
            respond(['ok' => true]);

        case 'renamedir':
            Notes::renameFolder((string) ($req['from'] ?? ''), (string) ($req['to'] ?? ''));
            respond(['ok' => true]);

        case 'rmdir':
            Notes::deleteFolder((string) ($req['path'] ?? ''));
            respond(['ok' => true]);

        case 'changepw':
            Auth::changePassword((string) ($req['current'] ?? ''), (string) ($req['new'] ?? ''));
            respond(['ok' => true]);

        case 'setinterval':
            $sec = Settings::setAutosave((float) ($req['seconds'] ?? 0));
            respond(['ok' => true, 'seconds' => $sec]);

        default:
            respond(['ok' => false, 'error' => I18n::t('Unknown action.')], 404);
    }
} catch (Throwable $e) {
    // Error messages are thrown in English and translated to the active language.
    respond(['ok' => false, 'error' => I18n::t($e->getMessage())], 400);
}
