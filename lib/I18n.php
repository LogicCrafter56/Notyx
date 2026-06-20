<?php
/**
 * Tiny translation helper.
 *
 * English is the base language: English strings are used directly as keys.
 * Each language file (lang/<code>.php) returns an associative array mapping
 * the English string to its translation. English (en.php) is the identity
 * map and also serves as the master list of keys.
 */
declare(strict_types=1);

final class I18n
{
    /** Supported languages: code => native name. */
    public const SUPPORTED = [
        'en' => 'English',
        'uk' => 'Українська',
        'pt' => 'Português',
        'es' => 'Español',
        'de' => 'Deutsch',
    ];

    private static array $map = [];
    private static string $lang = 'en';

    /** Load the base (English) map and overlay the selected language. */
    public static function init(?string $lang): void
    {
        self::$lang = self::resolve($lang);
        self::$map = self::load('en');
        if (self::$lang !== 'en') {
            self::$map = array_merge(self::$map, self::load(self::$lang));
        }
    }

    /** Normalize a language code, falling back to English. */
    public static function resolve(?string $lang): string
    {
        return isset(self::SUPPORTED[$lang]) ? (string) $lang : 'en';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** Full map for the active language (used to feed the client). */
    public static function map(): array
    {
        return self::$map;
    }

    /** Translate an English string; supports printf-style placeholders. */
    public static function t(string $en, mixed ...$args): string
    {
        $s = self::$map[$en] ?? $en;
        return $args ? vsprintf($s, $args) : $s;
    }

    private static function load(string $code): array
    {
        $file = __DIR__ . '/../lang/' . $code . '.php';
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                return $data;
            }
        }
        return [];
    }
}
