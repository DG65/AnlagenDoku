<?php

declare(strict_types=1);

/**
 * Wartungsplan: Was sich aus der Anlage ergibt (schwache Batterien, endende Lizenzen), ergänzt um wiederkehrende Arbeiten von Hand.
 * Reines PHP auf dem Snapshot.
 */
class ADOK_Maintenance
{
    /** Vorgegebene Arbeiten, die jede Anlage braucht. Abstand 0 im Formular nimmt sie aus dem Plan. */
    public const PRESETS = [
        'backup'   => ['Check the backup', 'Is there a current backup, and can it be restored?'],
        'update'   => ['Update Symcon and modules', 'Make a backup beforehand.'],
        'firmware' => ['Check the firmware of the devices', 'Gateways, inverter, heat pump and other devices with a network connection.'],
    ];
    public const DEFAULT_MONTHS = 12;
    /** So lange vorher gilt eine Arbeit als bald fällig */
    private const SOON_DAYS = 30;
    private const MAX_NAMES = 6;

    /** Gespeicherte Zeilen aus dem Formular, Unbekanntes wird leer. */
    public static function read(string $json): array
    {
        $list = json_decode($json, true);
        $text = fn (array $r, string $field) => is_scalar($r[$field] ?? '') ? trim((string) ($r[$field] ?? '')) : '';
        return array_map(fn ($r) => [
            'key' => $text($r, 'Key'), 'name' => $text($r, 'Name'), 'months' => max(0, min(120, (int) $text($r, 'Interval'))),
            'last' => ADOK_Terms::time($r['Last'] ?? ''), 'who' => isset(ADOK_Terms::HOLDERS[$text($r, 'Who')]) ? $text($r, 'Who') : '', 'note' => $text($r, 'Note'),
        ], array_values(array_filter(is_array($list) ? $list : [], 'is_array')));
    }

    /**
     * Vorgegebene Arbeiten zuerst, danach die eigenen.
     *
     * @param array $saved Zeilen aus read()
     * @return array<int, array{key:string, name:string, months:int, last:int, who:string, note:string}>
     */
    public static function rows(array $saved): array
    {
        $own = array_column(array_filter($saved, fn ($r) => $r['key'] !== ''), null, 'key');
        $out = [];
        foreach (self::PRESETS as $key => [$name, $note]) {
            $r = $own[$key] ?? ['months' => self::DEFAULT_MONTHS, 'last' => 0, 'who' => '', 'note' => ''];
            $out[] = ['key' => $key, 'name' => ADOK_Text::t($name), 'note' => $r['note'] !== '' ? $r['note'] : ADOK_Text::t($note)] + $r;
        }
        return array_merge($out, array_values(array_filter($saved, fn ($r) => $r['key'] === '' && $r['name'] !== '')));
    }

    /**
     * Der Plan, das Nächste zuerst, Arbeiten ohne Termin zuletzt.
     *
     * @param array $tasks aus rows()
     * @param array $terms aus ADOK_Terms::rows()
     * @return array<int, array{name:string, due:int, state:string, repeat:string, who:string, note:string}>
     *         state: now | expired | soon | open (kein Termin eingetragen) | ''
     */
    public static function plan(array $s, array $tasks, array $terms): array
    {
        $now = (int) $s['meta']['created'];
        $out = [];
        $names = function (array $list) use ($s): string {
            $n = array_map(fn ($b) => ADOK_Rooms::clean($s['objects'][$b['id']]['name']) ?: ADOK_Text::t('without name'), $list);
            $more = count($n) - self::MAX_NAMES;
            return implode(', ', $more > 1 ? array_slice($n, 0, self::MAX_NAMES) : $n) . ($more > 1 ? ' ' . ADOK_Text::t('and %d more', $more) : '');
        };
        $batteries = ADOK_Guide::batteries($s);
        $low = array_values(array_filter($batteries, fn ($b) => $b['low'] && !$b['silent']));
        $silent = array_values(array_filter($batteries, fn ($b) => $b['silent'] > 0));
        if ($low) {
            $out[] = ['name' => ADOK_Text::t('Replace batteries'), 'due' => 0, 'state' => 'now', 'repeat' => ADOK_Text::t('as needed'), 'who' => '', 'note' => $names($low)];
        }
        if ($silent) {
            $out[] = ['name' => ADOK_Text::t('Check silent devices'), 'due' => 0, 'state' => 'now', 'repeat' => ADOK_Text::t('as needed'), 'who' => '', 'note' => $names($silent)];
        }
        foreach ($terms as $t) {
            if ($t['expires'] > 0 && !in_array($t['renewal'], ['auto', 'none'], true)) {
                $out[] = ['name' => ADOK_Text::t('Renew: %s', $t['name']), 'due' => $t['expires'], 'state' => ADOK_Terms::state($t['expires'], $now),
                    'repeat' => ADOK_Text::t('at expiry'), 'who' => $t['renewal'], 'note' => ''];
            }
        }
        foreach ($tasks as $t) {
            if ($t['months'] <= 0) {
                continue;
            }
            $due = $t['last'] > 0 ? self::addMonths($t['last'], $t['months']) : 0;
            $out[] = ['name' => $t['name'], 'due' => $due, 'state' => $due > 0 ? ADOK_Terms::state($due, $now, self::SOON_DAYS) : 'open',
                'repeat' => $t['months'] === 1 ? ADOK_Text::t('monthly') : ($t['months'] === 12 ? ADOK_Text::t('yearly') : ADOK_Text::t('every %d months', $t['months'])), 'who' => $t['who'], 'note' => $t['note']];
        }
        $rank = fn ($r) => $r['state'] === 'now' ? 0 : ($r['due'] > 0 ? 1 : 2);
        usort($out, fn ($a, $b) => [$rank($a), $a['due']] <=> [$rank($b), $b['due']]);
        return $out;
    }

    /** Gleicher Tag im Zielmonat, am 31. der letzte Tag kürzerer Monate. */
    private static function addMonths(int $time, int $months): int
    {
        $first = (int) mktime(0, 0, 0, (int) date('n', $time) + $months, 1, (int) date('Y', $time));
        return (int) mktime(0, 0, 0, (int) date('n', $first), min((int) date('j', $time), (int) date('t', $first)), (int) date('Y', $first));
    }
}
