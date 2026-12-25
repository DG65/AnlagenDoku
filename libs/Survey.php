<?php

declare(strict_types=1);

/**
 * Leistungsnachweis: Aufmaß der gefundenen Leistungen und Abgleich mit dem bestellten Umfang.
 * Reines PHP auf dem Snapshot. Gezählt werden Funktionen (Stück), keine Leitungen, keine Montage, keine Arbeitszeit.
 */
class ADOK_Survey
{
    /**
     * Katalog in der Reihenfolge des Dokuments. Quelle: room = in den Räumen gezählt, central = zentrale Technik,
     * system = ganze Anlage, manual = nicht erkennbar, wird von Hand bestätigt.
     */
    public const CATALOG = [
        'light'      => ['Switch lights', 'room'],
        'dim'        => ['Dim lights or change their color', 'room'],
        'blinds'     => ['Blinds and shutters', 'room'],
        'socket'     => ['Switchable sockets', 'room'],
        'heating'    => ['Control room temperature', 'room'],
        'motion'     => ['Motion and presence detectors', 'room'],
        'opening'    => ['Window and door contacts', 'room'],
        'hazard'     => ['Smoke and water detectors', 'room'],
        'climate'    => ['Sensors for temperature, humidity, air and light', 'room'],
        'camera'     => ['Cameras', 'room'],
        'sequence'   => ['Sequences at the push of a button', 'room'],
        'other'      => ['Other operable devices', 'room'],
        'inverter'   => ['Integrate inverter', 'central'],
        'battery'    => ['Integrate battery storage', 'central'],
        'heatpump'   => ['Integrate heat pump', 'central'],
        'wallbox'    => ['Integrate wallbox', 'central'],
        'aircon'     => ['Integrate air conditioning', 'central'],
        'airing'     => ['Integrate ventilation', 'central'],
        'meter'      => ['Integrate electricity or energy meter', 'central'],
        'weather'    => ['Integrate weather station', 'central'],
        'equipment'  => ['Integrate other central equipment', 'central'],
        'schedule'   => ['Weekly schedules', 'system'],
        'timer'      => ['Automations at fixed times', 'system'],
        'trigger'    => ['Automations triggered by values', 'system'],
        'archive'    => ['Recorded values', 'system'],
        'scenes'     => ['Scenes', 'manual'],
        'presence'   => ['Presence simulation', 'manual'],
        'absence'    => ['Absence and holiday mode', 'manual'],
        'alarm'      => ['Alarm and notifications', 'manual'],
        'surplus'    => ['Use solar surplus', 'manual'],
        'visual'     => ['Operation by smartphone or tablet', 'manual'],
        'voice'      => ['Voice control', 'manual'],
        'remote'     => ['Remote access', 'manual'],
    ];

    /** Kennungen aus ADOK_Guide::central() */
    private const CENTRAL = ['Inverter' => 'inverter', 'Battery storage' => 'battery', 'Heat pump' => 'heatpump', 'Wallbox' => 'wallbox',
        'Air conditioning' => 'aircon', 'Ventilation' => 'airing', 'Meter' => 'meter', 'Weather station' => 'weather'];

    private const BLINDS = '/jalousie|rollladen|rolladen|rollo|markise|raffstore|\bblinds?\b|shutter|awning/iu';
    private const LIGHT = '/licht|lampe|leuchte|beleuchtung|\blights?\b|\blamps?\b|\bled\b/iu';
    private const DIM = '/helligkeit|dimm|farb|brightness|colou?r|intensit/iu';
    private const HEATING = '/heizung|heizk(ö|oe)rper|thermostat|solltemperatur|temperatur soll|\bheating\b|radiator|target temperature|setpoint/iu';

    /** Anzeigen nach Namen, der erste Treffer gilt */
    private const READ = [
        'hazard'  => '/rauch|smoke|leckage|wassermelder|\bleak/iu',
        'opening' => '/fenster|\btür|haustür|window|\bdoors?\b/iu',
        'motion'  => '/bewegung|motion|anwesenheit|präsenz|presence|occupancy/iu',
        'climate' => '/temperatur|feuchte|feuchtigkeit|humidity|co2|luftqualit|air quality|helligkeit|brightness|illumina/iu',
    ];

    /** Vom Nutzer wählbarer Stand, '' = automatisch */
    public const STATES = ['', 'done', 'partly', 'open', 'dropped', 'existing'];

    /**
     * Zählt, was in der Anlage gefunden wurde. Jedes Gerät zählt einmal, auch wenn es in mehreren Räumen verknüpft ist:
     * im ersten Raum, der es enthält. Was in den meisten Räumen vorkommt, steht unter „ganzes Haus“.
     *
     * @param array $key zentrale Technik aus der Instanz, ergänzt die am Namen erkannte
     * @return array{counts: array<string,int>, rooms: array<int, array{floor:string, name:string, kinds:array<string, string[]>}>, central: array<string, string[]>}
     */
    public static function measure(array $s, array $rooms, array $key = []): array
    {
        $plan = ADOK_Rooms::equip($s, $rooms);
        $central = [];
        $centralIds = [];
        foreach (ADOK_Guide::central($s) as $c) {
            $central[self::CENTRAL[$c['kind']]][] = ADOK_Rooms::clean($s['objects'][$c['id']]['name']) ?: ADOK_Text::t('without name');
            $centralIds[$c['id']] = true;
        }
        foreach ($key as $k) {
            $device = isset($s['objects'][$k['id']]) ? ADOK_Rooms::deviceOf($s, $k['id']) : 0;
            if ($device === 0 || isset($centralIds[$device])) {
                continue;
            }
            $name = $s['objects'][$device]['name'];
            $kind = ADOK_Guide::centralKind($name) ?: ADOK_Guide::centralKind($s['instances'][$device]['moduleName'] . ' ' . $k['text']);
            $central[self::CENTRAL[$kind] ?? 'equipment'][] = ADOK_Rooms::clean($name) ?: ADOK_Text::t('without name');
            $centralIds[$device] = true;
        }
        $children = [];
        foreach ($s['objects'] as $id => $o) {
            $children[$o['parent']][] = $id;
        }

        $list = $plan['rooms'];
        usort($list, fn ($a, $b) => !empty($a['flat']) <=> !empty($b['flat'])); // eigener Raum vor „Allgemein“ der Etage
        if ($plan['common']) {
            array_unshift($list, ['floor' => '', 'name' => ADOK_Text::t('Entire house'), 'id' => 0, 'items' => $plan['common']]);
        }
        $units = [];
        foreach ($list as $r) {
            foreach ($r['items'] as $i) {
                $kind = isset($centralIds[$i['device']]) ? null : self::kind($s, $children, $i);
                if ($kind === null) {
                    continue;
                }
                $key = self::unit($s, $children, $i, $kind);
                if (!isset($units[$key])) {
                    $units[$key] = ['kind' => $kind, 'room' => $r['id'], 'label' => $i['label']];
                } elseif ($units[$key]['kind'] === 'other' || ($units[$key]['kind'] === 'light' && $kind === 'dim')) {
                    $units[$key]['kind'] = $kind; // dasselbe Gerät, aber genauer erkannt
                }
            }
        }

        $counts = array_fill_keys(array_keys(array_filter(self::CATALOG, fn ($c) => $c[1] !== 'manual')), 0);
        $byRoom = [];
        foreach ($units as $u) {
            $counts[$u['kind']]++;
            $byRoom[$u['room']][$u['kind']][] = $u['label'];
        }
        // Reihenfolge der Räume wie in der Betreiber-Doku
        $order = $plan['common'] ? array_merge([$list[0]], $plan['rooms']) : $plan['rooms'];
        $out = [];
        foreach ($order as $r) {
            if (isset($byRoom[$r['id']])) {
                $out[] = ['floor' => $r['floor'], 'name' => $r['name'], 'kinds' => array_intersect_key(array_replace(array_fill_keys(array_keys(self::CATALOG), null), $byRoom[$r['id']]), $byRoom[$r['id']])];
            }
        }
        foreach ($central as $kind => $names) {
            $counts[$kind] = count($names);
        }
        foreach ($s['events'] as $id => $e) {
            if ($e['active'] && empty($s['objects'][$id]['outOfScope'])) {
                if ($e['type'] === 2) {
                    $counts['schedule']++;
                } elseif ($e['type'] === 0) {
                    $counts['trigger']++;
                } elseif ($e['timeType'] === 0) {
                    $counts['timer']++; // Abfragen alle paar Minuten sind keine bestellte Leistung
                }
            }
        }
        $counts['archive'] = count($s['archive']['variables']);
        return ['counts' => $counts, 'rooms' => $out, 'central' => array_intersect_key(array_replace(array_fill_keys(array_keys(self::CATALOG), null), $central), $central)];
    }

    /**
     * Abgleich Bestellung gegen Aufmaß.
     *
     * @param array $orders je Katalogzeile ['key', 'ordered' => bool, 'count' => 0 = ohne Menge, 'state', 'note']
     * @param array $extras freie Zeilen ['text', 'count', 'ordered' => bool, 'state', 'note']
     * @return array{ordered: array, additional: array} Zeile: ['text', 'count' => bestellt, 'found' => ?int, 'state' => done|partly|open|dropped|existing, automatisch auch less|missing|confirm, 'more' => zusätzliche Stück, 'note']
     */
    public static function compare(array $counts, array $orders, array $extras): array
    {
        $ordered = [];
        $additional = [];
        $byKey = array_column($orders, null, 'key');
        foreach (self::CATALOG as $key => [$text]) {
            $o = ($byKey[$key] ?? []) + ['ordered' => false, 'count' => 0, 'state' => '', 'note' => ''];
            $found = $counts[$key] ?? null;
            $row = ['text' => ADOK_Text::t($text), 'count' => max(0, (int) $o['count']), 'found' => $found, 'more' => 0, 'note' => $o['note']];
            if (!$o['ordered']) {
                if (($found ?? 0) > 0 || in_array($o['state'], ['done', 'partly', 'existing'], true)) {
                    $state = in_array($o['state'], ['partly', 'existing'], true) ? $o['state'] : 'done';
                    $additional[] = ['count' => 0, 'state' => $state] + $row;
                }
                continue;
            }
            $row['more'] = $row['count'] > 0 && !in_array($o['state'], ['dropped', 'existing'], true) ? max(0, (int) $found - $row['count']) : 0;
            $row['state'] = $o['state'] !== '' ? $o['state'] : self::propose($row['count'], $found);
            $ordered[] = $row;
        }
        foreach ($extras as $e) {
            $row = ['text' => $e['text'], 'count' => max(0, (int) $e['count']), 'found' => null, 'more' => 0, 'note' => $e['note'], 'state' => $e['state'] !== '' ? $e['state'] : 'confirm'];
            if ($e['ordered']) {
                $ordered[] = $row;
            } else {
                $additional[] = $row;
            }
        }
        return ['ordered' => $ordered, 'additional' => $additional];
    }

    private static function propose(int $count, ?int $found): string
    {
        if ($found === null) {
            return 'confirm';
        }
        if ($found === 0) {
            return 'missing';
        }
        return $found < $count ? 'less' : 'done';
    }

    /** Leistung zu einem Eintrag aus ADOK_Rooms, null = zählt nicht (reine Anzeige). */
    private static function kind(array $s, array $children, array $i): ?string
    {
        $type = $s['objects'][$i['target']]['type'];
        if ($i['socket']) {
            return 'socket';
        }
        if ($type === 3) {
            return 'sequence';
        }
        if ($type === 5) {
            return 'camera';
        }
        $name = $i['label'] . ' ' . ($i['device'] > 0 ? $s['objects'][$i['device']]['name'] : '') . ' ' . $s['objects'][$i['target']]['name'];
        if ($i['control']) {
            if (preg_match(self::BLINDS, $name)) {
                return 'blinds';
            }
            $controls = implode(' ', $i['controls']);
            if (preg_match(self::LIGHT, $name)) {
                $number = in_array($s['variables'][$i['target']]['type'] ?? 0, [1, 2], true);
                return $number || preg_match(self::DIM, $controls) ? 'dim' : 'light';
            }
            return preg_match(self::HEATING, $name . ' ' . $controls) ? 'heating' : 'other';
        }
        // Heißt das Gerät nur wie der Raum, verraten seine Werte, was es misst
        $values = $type === 1 ? implode(' ', array_map(fn ($c) => $s['objects'][$c]['name'], array_filter($children[$i['target']] ?? [], fn ($c) => $s['objects'][$c]['type'] === 2))) : '';
        foreach ([$i['label'], $name, $values] as $text) {
            foreach (self::READ as $kind => $re) {
                if (preg_match($re, $text)) {
                    return $kind;
                }
            }
        }
        return null;
    }

    /** Woran ein Stück erkannt wird: am Gerät, bei Aktoren mit mehreren Kanälen am einzelnen Kanal. */
    private static function unit(array $s, array $children, array $i, string $kind): string
    {
        if ($i['device'] === 0) {
            return 't' . $i['target'];
        }
        if (!$i['control']) {
            return 'r' . $i['device'] . $kind;
        }
        $channels = array_filter($children[$i['device']] ?? [], fn ($c) => ($s['variables'][$c]['type'] ?? -1) === 0 && $s['variables'][$c]['action'] >= 10000);
        return count($channels) > 1 && $i['target'] !== $i['device'] ? 't' . $i['target'] : 'd' . $i['device'];
    }
}
