<?php

declare(strict_types=1);

/**
 * Lizenzen und Laufzeiten: automatisch erkannte Subskriptionen, ergänzt um die Einträge von Hand. Ohne Preise.
 */
class ADOK_Terms
{
    /** So lange vor dem Ablauf wird hervorgehoben */
    public const SOON_DAYS = 90;
    /** Wer Lizenznehmer ist oder verlängert, '' = nicht angegeben */
    public const HOLDERS = ['' => '–', 'operator' => 'Operator', 'installer' => 'Installer'];
    public const RENEWALS = ['' => '–', 'operator' => 'Operator', 'installer' => 'Installer', 'auto' => 'renews itself', 'none' => 'not necessary'];

    /**
     * Was sich auslesen lässt.
     *
     * @param array $license ADOK_Collector::license(), 'ipsview' nur wenn IPSView installiert ist
     * @return array<string, array{name:string, provider:string, expires:int, after:string}>
     */
    public static function detected(array $license): array
    {
        $out = [];
        if (($license['demo'] ?? 0) > 0) {
            $out['symcon'] = ['name' => ADOK_Text::t('Symcon trial version'), 'provider' => 'Symcon GmbH', 'expires' => $license['demo'],
                'after' => ADOK_Text::t('The trial ends. A license must have been bought by then.')];
        } elseif (isset($license['subscription'])) {
            $out['symcon'] = ['name' => ADOK_Text::t('Symcon subscription'), 'provider' => 'Symcon GmbH', 'expires' => $license['subscription'],
                'after' => ADOK_Text::t('The system keeps running. Updates, reinstallation, push notifications and remote access via Symcon Connect are no longer available.')];
        }
        if (isset($license['ipsview'])) {
            $out['ipsview'] = ['name' => ADOK_Text::t('IPSView subscription'), 'provider' => 'Andreas Brauneis', 'expires' => $license['ipsview'],
                'after' => ADOK_Text::t('IPSView keeps running, but there are no new versions.')];
        }
        return $out;
    }

    /**
     * Erkannte Einträge zuerst, danach die von Hand. Ein erkanntes Datum gilt immer, denn das gespeicherte veraltet
     * mit der nächsten Verlängerung. Alles andere darf der Nutzer überschreiben.
     *
     * @param array $saved Zeilen aus read()
     * @return array<int, array{key:string, name:string, edition:string, provider:string, holder:string, expires:int, renewal:string, after:string}>
     */
    public static function rows(array $license, array $saved): array
    {
        $empty = ['key' => '', 'name' => '', 'edition' => '', 'provider' => '', 'holder' => '', 'expires' => 0, 'renewal' => '', 'after' => ''];
        $own = array_column(array_filter($saved, fn ($r) => $r['key'] !== ''), null, 'key');
        $out = [];
        foreach (self::detected($license) as $key => $d) {
            $r = ($own[$key] ?? []) + $empty;
            $out[] = ['key' => $key, 'name' => $d['name'], 'provider' => $r['provider'] ?: $d['provider'], 'after' => $r['after'] ?: $d['after'],
                'expires' => $d['expires'] > 0 ? $d['expires'] : $r['expires']] + $r;
        }
        foreach ($saved as $r) {
            if ($r['key'] === '' && $r['name'] !== '') {
                $out[] = $r + $empty;
            }
        }
        return $out;
    }

    /** Gespeicherte Zeilen aus dem Formular, Unbekanntes wird leer. */
    public static function read(string $json): array
    {
        $list = json_decode($json, true);
        $text = fn (array $r, string $field) => is_scalar($r[$field] ?? '') ? trim((string) ($r[$field] ?? '')) : '';
        return array_map(fn ($r) => [
            'key' => $text($r, 'Key'), 'name' => $text($r, 'Name'), 'edition' => $text($r, 'Edition'), 'provider' => $text($r, 'Provider'),
            'holder' => isset(self::HOLDERS[$text($r, 'Holder')]) ? $text($r, 'Holder') : '', 'expires' => self::time($r['Expires'] ?? ''),
            'renewal' => isset(self::RENEWALS[$text($r, 'Renewal')]) ? $text($r, 'Renewal') : '', 'after' => $text($r, 'After'),
        ], array_values(array_filter(is_array($list) ? $list : [], 'is_array')));
    }

    /** Stand zum Zeitpunkt $now: '' | soon | expired. Der letzte Tag zählt noch. */
    public static function state(int $expires, int $now, int $soonDays = self::SOON_DAYS): string
    {
        if ($expires <= 0) {
            return '';
        }
        $end = (int) strtotime(date('Y-m-d', $expires) . ' +1 day');
        if ($end <= $now) {
            return 'expired';
        }
        return $end <= strtotime('+' . ($soonDays + 1) . ' days', (int) strtotime(date('Y-m-d', $now))) ? 'soon' : '';
    }

    /** Zeitpunkt als Wert für SelectDate. */
    public static function date(int $time): string
    {
        return (string) json_encode(['year' => $time > 0 ? (int) date('Y', $time) : 0, 'month' => $time > 0 ? (int) date('n', $time) : 0, 'day' => $time > 0 ? (int) date('j', $time) : 0]);
    }

    /** @param mixed $value Wert aus SelectDate, je nach Symcon-Version Text oder schon aufgelöst */
    public static function time($value): int
    {
        $d = is_string($value) ? json_decode($value, true) : $value;
        $d = is_array($d) ? array_map('intval', $d) : [];
        return checkdate($d['month'] ?? 0, $d['day'] ?? 0, $d['year'] ?? 0) ? (int) mktime(0, 0, 0, $d['month'], $d['day'], $d['year']) : 0;
    }
}
