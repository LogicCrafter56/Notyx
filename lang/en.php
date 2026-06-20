<?php
/**
 * English — base language and master list of translation keys.
 * Every other language file overrides these same keys.
 */
declare(strict_types=1);

return [
    // --- Login screen ---
    'Notyx — Notes' => 'Notyx — Notes',
    'Create a password for the new vault' => 'Create a password for the new vault',
    'Enter your password to open the vault' => 'Enter your password to open the vault',
    'Password' => 'Password',
    'Repeat password' => 'Repeat password',
    'Create vault' => 'Create vault',
    'Unlock' => 'Unlock',
    'The password is the AES-256 encryption key itself and is never stored anywhere. Without it the data cannot be recovered.'
        => 'The password is the AES-256 encryption key itself and is never stored anywhere. Without it the data cannot be recovered.',
    'Language' => 'Language',

    // --- Sidebar / workspace ---
    'New note' => 'New note',
    'New folder' => 'New folder',
    'Refresh' => 'Refresh',
    'Search notes…' => 'Search notes…',
    'Settings' => 'Settings',
    'Lock' => 'Lock',
    'No note open' => 'No note open',
    'Edit' => 'Edit',
    'Read' => 'Read',
    'Toggle sidebar' => 'Toggle sidebar',
    'Select a note on the left or create a new one' => 'Select a note on the left or create a new one',
    'Start writing in Markdown…' => 'Start writing in Markdown…',
    'Import .md files' => 'Import .md files',
    'Drop .md files here to import' => 'Drop .md files here to import',

    // --- Settings dialog ---
    'Close' => 'Close',
    'Autosave' => 'Autosave',
    'Interval, seconds' => 'Interval, seconds',
    'How many seconds of inactivity before changes are saved.' => 'How many seconds of inactivity before changes are saved.',
    'Change password' => 'Change password',
    'Current password' => 'Current password',
    'New password' => 'New password',
    'Repeat new password' => 'Repeat new password',
    'All notes will be re-encrypted with the new key. The password is never stored anywhere.'
        => 'All notes will be re-encrypted with the new key. The password is never stored anywhere.',

    // --- Client messages / prompts ---
    'Server response error' => 'Server response error',
    'Passwords do not match.' => 'Passwords do not match.',
    'Password must be at least 4 characters.' => 'Password must be at least 4 characters.',
    'New note name:' => 'New note name:',
    'Untitled' => 'Untitled',
    'New folder name:' => 'New folder name:',
    'New name:' => 'New name:',
    'Rename' => 'Rename',
    'Delete' => 'Delete',
    'New note here' => 'New note here',
    'New subfolder' => 'New subfolder',
    'Rename folder' => 'Rename folder',
    'Delete folder' => 'Delete folder',
    'Unsaved' => 'Unsaved',
    'Saving…' => 'Saving…',
    'Saved' => 'Saved',
    'Error' => 'Error',
    'The new passwords do not match.' => 'The new passwords do not match.',
    'Re-encrypting notes…' => 'Re-encrypting notes…',
    'Password changed.' => 'Password changed.',
    'Could not change password.' => 'Could not change password.',
    'Could not save the interval.' => 'Could not save the interval.',
    'Delete note “%s”? This action cannot be undone.' => 'Delete note “%s”? This action cannot be undone.',
    'Delete folder “%s” and all its contents? This action cannot be undone.'
        => 'Delete folder “%s” and all its contents? This action cannot be undone.',

    // --- Server-side messages ---
    'Insufficient key material length.' => 'Insufficient key material length.',
    'Encryption failed.' => 'Encryption failed.',
    'Corrupted encrypted file.' => 'Corrupted encrypted file.',
    'Invalid MAC — file was tampered with or the password is wrong.' => 'Invalid MAC — file was tampered with or the password is wrong.',
    'Decryption failed.' => 'Decryption failed.',
    'Not authenticated.' => 'Not authenticated.',
    'New password must be at least 4 characters.' => 'New password must be at least 4 characters.',
    'Current password is incorrect.' => 'Current password is incorrect.',
    'Invalid path.' => 'Invalid path.',
    'Invalid characters in the name.' => 'Invalid characters in the name.',
    'Empty path.' => 'Empty path.',
    'Note not found.' => 'Note not found.',
    'Could not read the file.' => 'Could not read the file.',
    'Could not save the note.' => 'Could not save the note.',
    'A note with this name already exists.' => 'A note with this name already exists.',
    'Could not delete the note.' => 'Could not delete the note.',
    'Source note not found.' => 'Source note not found.',
    'The target name is already taken.' => 'The target name is already taken.',
    'Could not rename the note.' => 'Could not rename the note.',
    'Folder already exists.' => 'Folder already exists.',
    'Could not create the folder.' => 'Could not create the folder.',
    'Source folder not found.' => 'Source folder not found.',
    'Could not rename the folder.' => 'Could not rename the folder.',
    'Folder not found.' => 'Folder not found.',
    'Could not delete the folder.' => 'Could not delete the folder.',
    'Invalid interval value.' => 'Invalid interval value.',
    'Could not read config.php.' => 'Could not read config.php.',
    'AUTOSAVE_SEC parameter not found in config.php.' => 'AUTOSAVE_SEC parameter not found in config.php.',
    'Could not write config.php (check file permissions).' => 'Could not write config.php (check file permissions).',
    'Authentication required.' => 'Authentication required.',
    'Unknown action.' => 'Unknown action.',
    'Invalid password.' => 'Invalid password.',
];
