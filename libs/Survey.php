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
     * infra = Verbindungen zu den Geräten, system = ganze Anlage, manual = nicht erkennbar, wird von Hand bestätigt.
     */
    public const CATALOG = [
        'host'       => ['Supply computer (SymBox, Raspberry Pi, server)', 'manual'],
        'install'    => ['Set up Symcon on the customer’s computer', 'manual'],
        'license'    => ['Symcon license', 'manual'],
        'upgrade'    => ['License extension or subscription', 'manual'],
        'addons'     => ['Licenses for add-on modules and services', 'manual'],
        'ipslicense' => ['IPSView license', 'manual'],
        'gateway'    => ['Gateways and radio sticks', 'infra'],
        'network'    => ['Set up network and Wi-Fi', 'manual'],
        'backup'     => ['Set up data backup', 'manual'],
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
        'tilevisu'   => ['Set up Symcon visualizations', 'system'],
        'ipsview'    => ['Set up IPSView views', 'system'],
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

    /** Übergänge zu Funk und Bus. Reine Netzwerkverbindungen, Cloud-Konten und in Symcon eingebaute Dienste (MQTT, Modbus) zählen nicht. */
    private const GATEWAY = '/z-?wave|zigbee|z2m|deconz|homematic|\bccu\d?\b|knx|\beib\b|enocean|matter controller|\blcn\b|\bdmx\b|dali|m-?bus gateway|1-?wire|owserver|bacnet|\bhue\b|tradfri|dirigera|loxone|somfy|tahoma|connexoon|velux|klf ?200|homee|bidcos|max!? ?cube|rfxcom|\bsignalduino\b|gateway-?stick|eebus/iu';

    /** Kurze Bezeichnungen für die Zeile je Raum */
    public const SHORT = ['light' => 'Light', 'dim' => 'Dimmable light', 'blinds' => 'Blind', 'socket' => 'Socket', 'heating' => 'Room temperature', 'motion' => 'Motion detector',
        'opening' => 'Window/door contact', 'hazard' => 'Smoke/water detector', 'climate' => 'Sensor', 'camera' => 'Camera', 'sequence' => 'Sequence', 'other' => 'Other device'];

    /** Kachel-Visualisierung und WebFront */
    private const VISUALIZATION = ['{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}', '{3565B1F2-8F7B-4311-A4B6-1BF1D868F39E}'];
    /** Aufgehobene Zwischenstände einer IPSView-Ansicht sind keine Leistung */
    private const VIEW_COPY = '/sicherung|\bbackup|\bkopie\b|\bcopy\b/iu';

    /** Nur der Übertragungsweg, sagt nichts über das Gerät */
    private const GENERIC_MODULE = '/z-?wave|zigbee|mqtt|modbus|knx|homematic|\bmodule?\b|\bdevice\b|\bger(ä|ae)t\b/iu';

    /** Vom Nutzer wählbarer Stand, '' = automatisch */
    public const STATES = ['', 'done', 'partly', 'open', 'dropped', 'existing'];

    /**
     * Zählt, was in der Anlage gefunden wurde. Jedes Gerät zählt einmal, auch wenn es in mehreren Räumen verknüpft ist:
     * im ersten Raum, der es enthält,
     * und mit seiner wichtigsten Funktion (ein Bewegungsmelder, der auch die Helligkeit misst, ist ein Melder). Was in den meisten Räumen vorkommt, steht unter „ganzes Haus“.
     *
     * @param array $key  zentrale Technik aus der Instanz, ergänzt die am Namen erkannte
     * @param int[] $skip abgewählte Visualisierungen und Ansichten
     * @return array{counts: array<string,int>, rooms: array<int, array{floor:string, name:string, kinds:array<string, string[]>}>, central: array<string, string[]>, gateways: array<int, array{name:string, kind:string, devices:int}>, visuals: array<string, string[]>}
     */
    public static function measure(array $s, array $rooms, array $key = [], array $skip = []): array
    {
        $plan = ADOK_Rooms::equip($s, $rooms);
        $central = [];
        $centralIds = [];
        foreach (ADOK_Guide::central($s) as $c) {
            $central[self::CENTRAL[$c['kind']]][$c['id']] = ADOK_Rooms::clean($s['objects'][$c['id']]['name']) ?: ADOK_Text::t('without name');
            $centralIds[$c['id']] = true;
        }
        foreach ($key as $k) {
            $device = isset($s['objects'][$k['id']]) ? ADOK_Rooms::deviceOf($s, $k['id']) : 0;
            if ($device === 0 || isset($centralIds[$device])) {
                continue;
            }
            $name = $s['objects'][$device]['name'];
            $kind = ADOK_Guide::centralKind($name) ?: ADOK_Guide::centralKind($s['instances'][$device]['moduleName'] . ' ' . $k['text']);
            $central[self::CENTRAL[$kind] ?? 'equipment'][$device] = ADOK_Rooms::clean($name) ?: ADOK_Text::t('without name');
            $centralIds[$device] = true;
        }
        if (isset($central['heatpump'])) {
            $central['heatpump'] = self::mergeHeatPumps($s, $central['heatpump']);
        }
        if (!isset($central['battery']) && ($storages = self::storages($s, $central['inverter'] ?? []))) {
            $central['battery'] = $storages;
        }
        $central = array_map('array_values', $central);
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
                    $units[$key] = ['kind' => $kind, 'room' => $r['id'], 'label' => self::label($s, $i, $kind, $r['name']), 'device' => $i['device'], 'control' => $i['control']];
                } elseif (self::better($kind, $units[$key]['kind'])) {
                    // dasselbe Gerät, aber genauer erkannt
                    $units[$key]['kind'] = $kind;
                    $units[$key]['label'] = self::label($s, $i, $kind, $r['name']);
                }
            }
        }

        // Dasselbe Gerät wird bedient und abgelesen: Die Bedienung zählt, außer es ist nur eine Nebenfunktion des Melders
        foreach ($units as $key => $u) {
            if ($u['control'] || $u['device'] === 0) {
                continue;
            }
            $same = array_filter($units, fn ($x) => $x['control'] && $x['device'] === $u['device']);
            if (array_filter($same, fn ($x) => $x['kind'] !== 'other')) {
                unset($units[$key]);
            } else {
                $units = array_diff_key($units, $same);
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
        $gateways = self::gateways($s);
        $counts['gateway'] = count($gateways);
        $visuals = self::visuals($s, $skip);
        foreach ($visuals as $kind => $names) {
            $counts[$kind] = count($names);
        }
        return ['visuals' => array_filter($visuals), 'gateways' => $gateways, 'counts' => $counts, 'rooms' => $out, 'central' => array_intersect_key(array_replace(array_fill_keys(array_keys(self::CATALOG), null), $central), $central)];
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

    /**
     * Dieselbe Wärmepumpe ist oft über zwei Module eingebunden, zum Beispiel örtlich und über die Hersteller-Cloud.
     * Gleicher Hersteller über verschiedene Module gilt als ein Gerät, zwei Instanzen desselben Moduls bleiben zwei.
     *
     * @param array<int,string> $names Name je Instanz
     * @return array<int,string>
     */
    public static function mergeHeatPumps(array $s, array $names): array
    {
        $brands = [];
        foreach (array_keys($names) as $id) {
            $module = $s['instances'][$id]['moduleName'];
            // HeishaMon ist ein Aufsatz für Panasonic und nennt sich selbst als Hersteller
            $brand = preg_match('/heishamon/i', $module) ? 'panasonic' : mb_strtolower(ADOK_Parts::vendor($s, $id));
            if ($brand !== '') {
                $brands[$brand][$module][] = $id;
            }
        }
        foreach ($brands as $modules) {
            uasort($modules, fn ($a, $b) => count($b) <=> count($a));
            $keep = array_shift($modules);
            $others = array_merge([], ...array_values($modules));
            if ($others) {
                $names[$keep[0]] .= ' (' . ADOK_Text::t('also integrated via %s', implode(', ', array_intersect_key($names, array_flip($others)))) . ')';
                $names = array_diff_key($names, array_flip($others));
            }
        }
        return $names;
    }

    /**
     * Speicher ohne eigenes Gerät, seine Werte liefert der Wechselrichter.
     *
     * @param array<int,string> $inverters Name je Instanz
     * @return array<int,string>
     */
    public static function storages(array $s, array $inverters): array
    {
        return array_map(fn ($name) => ADOK_Text::t('connected to %s', $name), array_filter($inverters, fn ($id) => !empty($s['instances'][$id]['storage']), ARRAY_FILTER_USE_KEY));
    }

    /** Art einer Visualisierung (Schlüssel im Katalog) nach Modul der Instanz, '' = keine */
    public static function visualOfModule(string $moduleId): string
    {
        return in_array($moduleId, self::VISUALIZATION, true) ? 'tilevisu' : '';
    }

    /** Dasselbe für eine Mediendatei. Aufgehobene Zwischenstände sind keine Ansicht. */
    public static function visualOfMedia(string $file, string $name): string
    {
        return preg_match('/\.ipsView$/i', $file) && !preg_match(self::VIEW_COPY, $name) ? 'ipsview' : '';
    }

    public static function viewName(string $name): string
    {
        return (string) preg_replace('/\.ipsView$/i', '', $name) ?: ADOK_Text::t('without name');
    }

    /**
     * @param int[] $skip im Formular abgewählt
     * @return array{tilevisu: string[], ipsview: string[]} Namen der Visualisierungen und IPSView-Ansichten
     */
    private static function visuals(array $s, array $skip): array
    {
        $out = ['tilevisu' => [], 'ipsview' => []];
        foreach ($s['instances'] as $id => $i) {
            if (!in_array($id, $skip, true) && self::visualOfModule($i['moduleId'] ?? '') !== '' && empty($s['objects'][$id]['outOfScope'])) {
                $out['tilevisu'][] = ADOK_Rooms::clean($s['objects'][$id]['name']) ?: ADOK_Text::t('without name');
            }
        }
        foreach ($s['media'] ?? [] as $id => $m) {
            $name = $s['objects'][$id]['name'];
            if (!in_array($id, $skip, true) && self::visualOfMedia($m['file'], $name) !== '') {
                $out['ipsview'][] = self::viewName($name);
            }
        }
        foreach ($out as &$names) {
            natcasesort($names);
            $names = array_values($names);
        }
        return $out;
    }

    /**
     * Gateways mit der Zahl ihrer Geräte. Ein Gateway besteht in Symcon oft aus mehreren Instanzen übereinander, gezählt wird die unterste erkannte.
     *
     * @return array<int, array{name:string, kind:string, devices:int}>
     */
    private static function gateways(array $s): array
    {
        $is = [];
        $devices = [];
        $bridged = 0;
        foreach ($s['instances'] as $id => $i) {
            $module = $i['moduleName'];
            if (in_array($i['moduleType'], [1, 2], true) && empty($s['objects'][$id]['outOfScope']) && preg_match(self::GATEWAY, $module)) {
                $is[$id] = true;
            }
            if ($i['moduleType'] === 3) {
                $devices[$i['connectionId']] = ($devices[$i['connectionId']] ?? 0) + 1;
                $bridged += preg_match('/zigbee2mqtt|\bz2m/iu', $module) ? 1 : 0;
            }
        }
        $out = [];
        foreach (array_keys($is) as $id) {
            $root = $id;
            for ($guard = 0; isset($is[$s['instances'][$root]['connectionId'] ?? 0]) && $guard < 10; $guard++) {
                $root = $s['instances'][$root]['connectionId'];
            }
            $out[$root] = $out[$root] ?? ['name' => ADOK_Rooms::clean($s['objects'][$root]['name']), 'kind' => $s['instances'][$root]['moduleName'], 'devices' => 0];
            $out[$root]['devices'] += $devices[$id] ?? 0;
        }
        // Zigbee2MQTT läuft neben Symcon und ist nur an seinen Geräten zu erkennen
        if ($bridged > 0 && !preg_grep('/zigbee|z2m/iu', array_column($out, 'kind'))) {
            $out[] = ['name' => 'Zigbee2MQTT', 'kind' => 'Zigbee', 'devices' => $bridged];
        }
        usort($out, fn ($a, $b) => [-$a['devices'], mb_strtolower($a['name'])] <=> [-$b['devices'], mb_strtolower($b['name'])]);
        return $out;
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
        if ($i['device'] > 0 && preg_match('/kachel|\btile\b/iu', $s['instances'][$i['device']]['moduleName'])) {
            return null; // Anzeigekachel, kein Gerät
        }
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

    /** Ist $new die genauere Erkennung desselben Geräts? */
    private static function better(string $new, string $old): bool
    {
        if (isset(self::READ[$new], self::READ[$old])) {
            $rank = array_flip(array_keys(self::READ));
            return $rank[$new] < $rank[$old];
        }
        return $old === 'other' || ($old === 'light' && $new === 'dim');
    }

    /** Bezeichnung zum Nachprüfen. Nennt der Name nur einen Raum oder ist die Art unbekannt, kommt dazu, was für ein Gerät es ist. */
    private static function label(array $s, array $i, string $kind, string $room): string
    {
        $label = $i['label'];
        if ($i['device'] === 0 || strpos($label, '(') !== false || ($kind !== 'other' && mb_strtolower($label) !== mb_strtolower($room) && !preg_match('/^\S*(zimmer|raum|room)( ?\d+)?$/iu', $label))) {
            return $label;
        }
        $module = $s['instances'][$i['device']]['moduleName'];
        // „DenonAVRTelnet“ → „Denon AVR Telnet“, „MieleAtHomeDevice“ → „Miele At Home“
        $module = preg_match(self::GENERIC_MODULE, $module) ? '' : trim((string) preg_replace(['/(Device|Ger(ae|ä)t)$/u', '/(?<=[a-zäöü])(?=[A-ZÄÖÜ])|(?<=[A-Z])(?=[A-Z][a-z])/u'], ['', ' '], $module));
        foreach ([ADOK_Parts::vendor($s, $i['device']), $module, ADOK_Rooms::clean($s['objects'][$i['device']]['name'])] as $more) {
            if ($more !== '' && mb_stripos($label, $more) === false && mb_stripos($more, $label) === false) {
                return $label . ' – ' . $more;
            }
        }
        return $label;
    }

    /** Woran ein Stück erkannt wird: am Gerät, bei Aktoren mit mehreren Kanälen am einzelnen Kanal. */
    private static function unit(array $s, array $children, array $i, string $kind): string
    {
        if ($i['device'] === 0) {
            return 't' . $i['target'];
        }
        if (!$i['control']) {
            return 'r' . $i['device'];
        }
        $channels = array_filter($children[$i['device']] ?? [], fn ($c) => ($s['variables'][$c]['type'] ?? -1) === 0 && $s['variables'][$c]['action'] >= 10000);
        return count($channels) > 1 && $i['target'] !== $i['device'] ? 't' . $i['target'] : 'd' . $i['device'];
    }
}
