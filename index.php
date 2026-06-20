<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/I18n.php';
require_once __DIR__ . '/lib/Auth.php';

I18n::init($_COOKIE['lang'] ?? null);

$authed = Auth::check();
$create = !Auth::hasNotes(); // empty vault → password-creation mode

/** Escaped translation, for use in HTML/attributes. */
function __(string $s): string
{
    return htmlspecialchars(I18n::t($s), ENT_QUOTES);
}

/** Render a language <select> (shared on the login screen and in Settings). */
function lang_select(string $id): string
{
    $out = '<select id="' . $id . '" class="lang-select">';
    foreach (I18n::SUPPORTED as $code => $name) {
        $sel = $code === I18n::lang() ? ' selected' : '';
        $out .= '<option value="' . $code . '"' . $sel . '>' . htmlspecialchars($name) . '</option>';
    }
    return $out . '</select>';
}
?>
<!DOCTYPE html>
<html lang="<?= I18n::lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= __('Notyx — Notes') ?></title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/style.css">
    <!-- Markdown rendering for read mode -->
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>

    <!-- CodeMirror 6 (ESM). The `*` prefix forces dependencies to resolve via
         the import map so every package shares one @codemirror/state instance. -->
    <script type="importmap">
    {
      "imports": {
        "@codemirror/state":        "https://esm.sh/*@codemirror/state@6.4.1",
        "@codemirror/view":         "https://esm.sh/*@codemirror/view@6.28.4",
        "@codemirror/language":     "https://esm.sh/*@codemirror/language@6.10.2",
        "@codemirror/commands":     "https://esm.sh/*@codemirror/commands@6.6.0",
        "@lezer/common":            "https://esm.sh/*@lezer/common@1.2.1",
        "@lezer/highlight":         "https://esm.sh/*@lezer/highlight@1.2.0",
        "@lezer/lr":                "https://esm.sh/*@lezer/lr@1.4.1",
        "@lezer/markdown":          "https://esm.sh/*@lezer/markdown@1.3.1",
        "style-mod":                "https://esm.sh/*style-mod@4.1.2",
        "w3c-keyname":              "https://esm.sh/*w3c-keyname@2.2.8",
        "crelt":                    "https://esm.sh/*crelt@1.0.6"
      }
    }
    </script>
    <script type="module" src="assets/editor.js"></script>

    <!-- Translations exposed to the client -->
    <script>
    window.LANG = <?= json_encode(I18n::lang()) ?>;
    window.I18N = <?= json_encode(I18n::map(), JSON_UNESCAPED_UNICODE) ?>;
    </script>
</head>
<body data-authed="<?= $authed ? '1' : '0' ?>" data-autosave="<?= AUTOSAVE_SEC ?>">

<!-- Login screen -->
<div id="auth-screen" class="auth-screen<?= $authed ? ' hidden' : '' ?>">
    <div class="auth-card">
        <img class="auth-logo" src="assets/favicon.svg" width="60" height="60" alt="Notyx">
        <h1>Notyx</h1>
        <p class="auth-sub" id="auth-sub">
            <?= $create ? __('Create a password for the new vault') : __('Enter your password to open the vault') ?>
        </p>
        <form id="auth-form">
            <input type="password" id="auth-pass" placeholder="<?= __('Password') ?>"
                   autocomplete="<?= $create ? 'new-password' : 'current-password' ?>" required>
            <?php if ($create): ?>
            <input type="password" id="auth-pass2" placeholder="<?= __('Repeat password') ?>" autocomplete="new-password" required>
            <?php endif; ?>
            <button type="submit" id="auth-btn"><?= $create ? __('Create vault') : __('Unlock') ?></button>
        </form>
        <div class="auth-error" id="auth-error"></div>
        <p class="auth-note"><?= __('The password is the AES-256 encryption key itself and is never stored anywhere. Without it the data cannot be recovered.') ?></p>
        <label class="lang-field"><span><?= __('Language') ?></span><?= lang_select('lang-select') ?></label>
    </div>
</div>

<!-- Main interface -->
<div id="app" class="app<?= $authed ? '' : ' hidden' ?>">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <span class="vault-name">📓 Notyx</span>
            <div class="sidebar-actions">
                <button class="icon-btn" id="btn-new-note" title="<?= __('New note') ?>">＋</button>
                <button class="icon-btn" id="btn-new-folder" title="<?= __('New folder') ?>">📁</button>
                <button class="icon-btn" id="btn-import" title="<?= __('Import .md files') ?>">⬆</button>
                <button class="icon-btn" id="btn-refresh" title="<?= __('Refresh') ?>">⟳</button>
                <input type="file" id="import-input" accept=".md,.markdown,.txt" multiple hidden>
            </div>
        </div>
        <div class="search-box">
            <input type="text" id="search" placeholder="<?= __('Search notes…') ?>">
        </div>
        <nav class="file-tree" id="file-tree"></nav>
        <div class="sidebar-footer">
            <button class="icon-btn" id="btn-settings" title="<?= __('Settings') ?>">⚙ <?= __('Settings') ?></button>
            <button class="icon-btn" id="btn-logout" title="<?= __('Lock') ?>">⎋ <?= __('Lock') ?></button>
        </div>
    </aside>

    <!-- Workspace -->
    <main class="workspace">
        <div class="tabbar" id="tabbar">
            <button class="icon-btn nav-toggle" id="btn-toggle-nav" title="<?= __('Toggle sidebar') ?>">☰</button>
            <span class="active-title" id="active-title"><?= __('No note open') ?></span>
            <div class="view-toggle">
                <button class="toggle-btn active" data-mode="edit" id="mode-edit">✎ <?= __('Edit') ?></button>
                <button class="toggle-btn" data-mode="preview" id="mode-preview">👁 <?= __('Read') ?></button>
            </div>
            <span class="save-status" id="save-status"></span>
        </div>
        <div class="editor-area" id="editor-area">
            <div class="empty-state" id="empty-state">
                <div class="empty-icon">🗒️</div>
                <p><?= __('Select a note on the left or create a new one') ?></p>
            </div>
            <!-- Host for CodeMirror (live mode) -->
            <div id="cm-host" class="cm-host hidden"></div>
            <!-- Fallback editor if CodeMirror fails to load -->
            <textarea id="editor" class="editor hidden" spellcheck="false"
                      placeholder="<?= __('Start writing in Markdown…') ?>"></textarea>
            <div id="preview" class="preview hidden markdown-body"></div>
        </div>
    </main>
</div>

<!-- Drag-and-drop import overlay -->
<div id="drop-overlay" class="drop-overlay hidden">
    <div class="drop-box">
        <span class="drop-ico">⬇</span>
        <?= __('Drop .md files here to import') ?>
    </div>
</div>

<!-- Context menu -->
<div id="context-menu" class="context-menu hidden"></div>

<!-- Settings modal -->
<div id="settings-modal" class="modal hidden">
    <div class="modal-card">
        <div class="modal-head">
            <h2><?= __('Settings') ?></h2>
            <button class="icon-btn" id="settings-close" title="<?= __('Close') ?>">✕</button>
        </div>

        <section class="modal-section">
            <h3><?= __('Language') ?></h3>
            <label class="field-row">
                <span><?= __('Language') ?></span>
                <?= lang_select('lang-select-settings') ?>
            </label>
        </section>

        <section class="modal-section">
            <h3><?= __('Autosave') ?></h3>
            <label class="field-row">
                <span><?= __('Interval, seconds') ?></span>
                <input type="number" id="set-interval" min="0.3" max="30" step="0.1">
            </label>
            <p class="hint"><?= __('How many seconds of inactivity before changes are saved.') ?></p>
        </section>

        <section class="modal-section">
            <h3><?= __('Change password') ?></h3>
            <input type="password" id="cur-pass" placeholder="<?= __('Current password') ?>" autocomplete="current-password">
            <input type="password" id="new-pass" placeholder="<?= __('New password') ?>" autocomplete="new-password">
            <input type="password" id="new-pass2" placeholder="<?= __('Repeat new password') ?>" autocomplete="new-password">
            <button class="primary-btn" id="change-pw-btn"><?= __('Change password') ?></button>
            <div class="modal-msg" id="pw-msg"></div>
            <p class="hint"><?= __('All notes will be re-encrypted with the new key. The password is never stored anywhere.') ?></p>
        </section>
    </div>
</div>

<script type="module" src="assets/app.js"></script>
</body>
</html>
