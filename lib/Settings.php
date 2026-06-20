<?php
/**
 * Server-side settings persisted directly in config.php.
 */
declare(strict_types=1);

final class Settings
{
    /** Write the autosave interval (seconds) into config.php. Returns the stored value. */
    public static function setAutosave(float $sec): float
    {
        if ($sec < 0.3) $sec = 0.3;
        if ($sec > 30)  $sec = 30;
        $sec = round($sec, 1);

        // Number format: "2", "0.8", "1.5" (no trailing zeros).
        $value = rtrim(rtrim(sprintf('%.1f', $sec), '0'), '.');
        if ($value === '' || $value === '-') {
            throw new RuntimeException('Invalid interval value.');
        }

        $code = file_get_contents(CONFIG_FILE);
        if ($code === false) {
            throw new RuntimeException('Could not read config.php.');
        }

        $new = preg_replace(
            "/define\\('AUTOSAVE_SEC',\\s*[0-9.]+\\);/",
            "define('AUTOSAVE_SEC', {$value});",
            $code,
            1,
            $count
        );
        if ($new === null || $count !== 1) {
            throw new RuntimeException('AUTOSAVE_SEC parameter not found in config.php.');
        }
        if (file_put_contents(CONFIG_FILE, $new, LOCK_EX) === false) {
            throw new RuntimeException('Could not write config.php (check file permissions).');
        }
        return $sec;
    }
}
