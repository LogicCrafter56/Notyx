<?php
/**
 * Encrypted notes stored on the file system (storage = files).
 *
 * A note's name is its file name (like Obsidian); the content is AES-256
 * encrypted. Nested folders are supported. On disk files use the .md.enc
 * extension.
 */
declare(strict_types=1);

require_once __DIR__ . '/Auth.php';

final class Notes
{
    /** Turn a relative note path into a safe absolute .enc path. */
    private static function resolvePath(string $relPath, bool $isNote = true): string
    {
        $relPath = str_replace('\\', '/', $relPath);
        $parts = [];
        foreach (explode('/', $relPath) as $seg) {
            $seg = trim($seg);
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                throw new RuntimeException('Invalid path.');
            }
            // Characters not allowed in file names.
            if (preg_match('/[<>:"|?*\x00-\x1F]/', $seg)) {
                throw new RuntimeException('Invalid characters in the name.');
            }
            $parts[] = $seg;
        }
        $clean = implode('/', $parts);
        if ($clean === '') {
            throw new RuntimeException('Empty path.');
        }
        $full = DATA_DIR . '/' . $clean;
        if ($isNote) {
            $full .= NOTE_EXT;
        }
        return $full;
    }

    /** Build the tree of notes and folders. */
    public static function tree(): array
    {
        return self::scan(DATA_DIR, '');
    }

    private static function scan(string $absDir, string $relDir): array
    {
        $items = [];
        $entries = @scandir($absDir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue; // hide dotfiles and internal files
            }
            $abs = $absDir . '/' . $entry;
            $rel = ($relDir === '' ? '' : $relDir . '/') . $entry;

            if (is_dir($abs)) {
                $items[] = [
                    'type'     => 'folder',
                    'name'     => $entry,
                    'path'     => $rel,
                    'children' => self::scan($abs, $rel),
                ];
            } elseif (str_ends_with($entry, NOTE_EXT)) {
                $name = substr($entry, 0, -strlen(NOTE_EXT));
                $items[] = [
                    'type'  => 'note',
                    'name'  => $name,
                    'path'  => substr($rel, 0, -strlen(NOTE_EXT)),
                    'mtime' => @filemtime($abs) ?: 0,
                ];
            }
        }
        // Folders first, then notes; alphabetical within each group.
        usort($items, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'folder' ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        return $items;
    }

    public static function read(string $relPath): string
    {
        $file = self::resolvePath($relPath);
        if (!is_file($file)) {
            throw new RuntimeException('Note not found.');
        }
        $blob = file_get_contents($file);
        if ($blob === false) {
            throw new RuntimeException('Could not read the file.');
        }
        return Auth::crypto()->decrypt($blob);
    }

    public static function save(string $relPath, string $content): void
    {
        $file = self::resolvePath($relPath);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $blob = Auth::crypto()->encrypt($content);
        if (file_put_contents($file, $blob, LOCK_EX) === false) {
            throw new RuntimeException('Could not save the note.');
        }
        @chmod($file, 0600);
    }

    public static function create(string $relPath): void
    {
        $file = self::resolvePath($relPath);
        if (is_file($file)) {
            throw new RuntimeException('A note with this name already exists.');
        }
        self::save($relPath, "# " . basename($relPath) . "\n\n");
    }

    /**
     * Import external content as a new note. If the name is taken, a numeric
     * suffix is appended so bulk imports never overwrite. Returns the path used.
     */
    public static function import(string $relPath, string $content): string
    {
        if (is_file(self::resolvePath($relPath))) {
            $i = 1;
            do {
                $candidate = $relPath . ' (' . $i . ')';
                $i++;
            } while (is_file(self::resolvePath($candidate)));
            $relPath = $candidate;
        }
        self::save($relPath, $content);
        return $relPath;
    }

    public static function delete(string $relPath): void
    {
        $file = self::resolvePath($relPath);
        if (!is_file($file)) {
            throw new RuntimeException('Note not found.');
        }
        if (!@unlink($file)) {
            throw new RuntimeException('Could not delete the note.');
        }
    }

    public static function rename(string $from, string $to): void
    {
        $src = self::resolvePath($from);
        $dst = self::resolvePath($to);
        if (!is_file($src)) {
            throw new RuntimeException('Source note not found.');
        }
        if (is_file($dst)) {
            throw new RuntimeException('The target name is already taken.');
        }
        $dir = dirname($dst);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        if (!@rename($src, $dst)) {
            throw new RuntimeException('Could not rename the note.');
        }
    }

    public static function createFolder(string $relPath): void
    {
        $dir = self::resolvePath($relPath, false);
        if (is_dir($dir)) {
            throw new RuntimeException('Folder already exists.');
        }
        if (!mkdir($dir, 0700, true)) {
            throw new RuntimeException('Could not create the folder.');
        }
    }

    public static function renameFolder(string $from, string $to): void
    {
        $src = self::resolvePath($from, false);
        $dst = self::resolvePath($to, false);
        if (!is_dir($src)) {
            throw new RuntimeException('Source folder not found.');
        }
        if (file_exists($dst)) {
            throw new RuntimeException('The target name is already taken.');
        }
        $parent = dirname($dst);
        if (!is_dir($parent)) {
            mkdir($parent, 0700, true);
        }
        if (!@rename($src, $dst)) {
            throw new RuntimeException('Could not rename the folder.');
        }
    }

    public static function deleteFolder(string $relPath): void
    {
        $dir = self::resolvePath($relPath, false);
        if (!is_dir($dir)) {
            throw new RuntimeException('Folder not found.');
        }
        self::removeTree($dir);
    }

    /** Recursively delete a folder and all its contents. */
    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                self::removeTree($path);
            } else {
                @unlink($path);
            }
        }
        if (!@rmdir($dir)) {
            throw new RuntimeException('Could not delete the folder.');
        }
    }
}
