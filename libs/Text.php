<?php

declare(strict_types=1);

/**
 * Texte in der Sprache der Konsole. Im Code stehen sie englisch, Deutsch steht in AnlagenDoku/locale.json.
 * Das Modul meldet vor jedem Lauf seine Übersetzungsfunktion an. Jeder Text wird nur einmal nachgefragt.
 */
class ADOK_Text
{
    /** @var callable|null */
    private static $translate = null;
    /** @var array<string,string> */
    private static array $cache = [];

    public static function use(?callable $translate): void
    {
        self::$translate = $translate;
        self::$cache = [];
    }

    /** Übersetzt $text und setzt $args wie bei sprintf() ein. */
    public static function t(string $text, ...$args): string
    {
        if (!isset(self::$cache[$text])) {
            self::$cache[$text] = self::$translate !== null ? (string) (self::$translate)($text) : $text;
        }
        return $args ? vsprintf(self::$cache[$text], $args) : self::$cache[$text];
    }
}
