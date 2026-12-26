<?php

declare(strict_types=1);

/**
 * Räume und ihre Ausstattung für die Betreiber-Doku.
 * Reines PHP auf dem Snapshot. In Symcon liegen Geräte oft nach Technik sortiert und die Räume enthalten
 * nur Verknüpfungen, deshalb zählen Verknüpfungen genauso wie Geräte, die direkt im Raum liegen.
 *
 * Raum: ['floor' => Etage oder '', 'name' => Raumname, 'id' => Kategorie]
 */
class ADOK_Rooms
{
    /** Ab so vielen Räumen gilt ein Objekt, das in mehr als der Hälfte vorkommt, als „ganzes Haus“. */
    private const COMMON_MIN = 3;

    /** Einstellungen, die ein Gerät mitbringt, die im Alltag aber niemand bedient */
    private const TECHNICAL = '/^(daten \\(|sicherung \\(|schalte alle|kindersicherung|anzeigemodus|countdown|zustand nach|gui |input source|surround|data \\(|child lock|display mode|power-on|tastensperre|key lock|anzeige um|automatische sommer|temperatur-offset|temperature offset)/iu';
    private const SWITCH_NAME = '/^(status|schaltvariable|power|betrieb|ein\/aus|schalter|state|on\/off|switch|main ?zone power)$/iu';

    /** Raumthermostate und Heizkörperregler */
    private const THERMOSTAT = '/thermostat|\btrvs?\b|heizk(ö|oe)rper|radiator/iu';
    /** So viel später muss ein anderes Modul gemeldet haben, damit das ältere Thermostat im selben Raum als abgelöst gilt */
    private const REPLACED_AFTER = 2 * 86400;

    /** Raumnamen, die dasselbe meinen, nach Abtrennen von „zimmer“ und „raum“ */
    private const SAME_ROOM = ['wohnen' => 'wohn', 'living' => 'wohn', 'essen' => 'ess', 'dining' => 'ess', 'schlafen' => 'schlaf', 'bed' => 'schlaf', 'kinder' => 'kind', 'kids' => 'kind', 'child' => 'kind',
        'hwr' => 'hauswirtschaft', 'hauswirtschafts' => 'hauswirtschaft', 'utility' => 'hauswirtschaft', 'toilette' => 'wc', 'toilet' => 'wc', 'bath' => 'bad', 'bade' => 'bad', 'kitchen' => 'küche', 'arbeiten' => 'arbeits', 'office' => 'büro',
        'heizen' => 'heiz', 'heizungs' => 'heiz', 'i' => '1', 'ii' => '2', 'iii' => '3', 'iv' => '4'];

    /** Nur der Übertragungsweg, sagt nichts über das Gerät */
    private const GENERIC_MODULE = '/z-?wave|zigbee|mqtt|modbus|knx|homematic|\bmodule?\b|\bdevice\b|\bger(ä|ae)t\b/iu';

    /** Eine Steckdose mit Messung liefert Leistung und Energie. Lampen mit Messung sind keine Steckdosen. */
    private const POWER = '/^(wirk)?leistung|^(active )?power$/iu';
    private const ENERGY = '/^(wirk)?energie|^(strom)?verbrauch|^(active )?energy|^consumption/iu';
    private const SOCKET_NAME = '/steckdose|zwischenstecker|\\bplug\\b|\\bsocket\\b|\\boutlet\\b/iu';
    private const NO_SOCKET = '/licht|lampe|leuchte|beleuchtung|jalousie|rollladen|rollo|markise|\\blights?\\b|\\blamps?\\b|\\bblinds?\\b|shutter|awning/iu';

    /** Räume aus den Verträgen der Raumstruktur-Instanzen (RAUM_GetStructure). */
    public static function fromStructures(array $s, array $structures): array
    {
        $rooms = [];
        foreach ($structures as $st) {
            if (!is_array($st) || !is_array($st['rooms'] ?? null)) {
                continue;
            }
            $order = fn ($a, $b) => (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0);
            $levels = array_values(array_filter((array) ($st['levels'] ?? []), 'is_array'));
            usort($levels, $order);
            $list = array_values(array_filter($st['rooms'], fn ($r) => is_array($r) && self::isCategory($s, (int) ($r['categoryID'] ?? 0))));
            usort($list, $order);
            $known = array_column($levels, 'label', 'key');
            foreach (array_merge(array_keys($known), [null]) as $key) {
                foreach ($list as $r) {
                    $level = (string) ($r['level'] ?? '');
                    if ($key === null ? !isset($known[$level]) : $level === (string) $key) {
                        $rooms[] = ['floor' => $key === null ? '' : (string) $known[$key], 'name' => (string) ($r['label'] ?? ''), 'id' => (int) $r['categoryID']];
                    }
                }
            }
        }
        return $rooms;
    }

    /**
     * Räume aus einem Zweig des Objektbaums: Kategorien mit Unterkategorien sind Etagen, die übrigen Räume.
     * Liegt in einer Etage selbst etwas, bekommt sie zusätzlich eine Zeile „Allgemein“.
     */
    public static function fromCategory(array $s, int $root): array
    {
        $kids = self::children($s);
        $cats = fn (int $id) => array_values(array_filter($kids[$id] ?? [], fn ($c) => $s['objects'][$c]['type'] === 0 && !$s['objects'][$c]['hidden']));
        $single = [];
        $floors = [];
        foreach ($cats($root) as $c) {
            $sub = $cats($c);
            $name = self::clean($s['objects'][$c]['name']);
            if (!$sub) {
                $single[] = ['floor' => '', 'name' => $name, 'id' => $c];
                continue;
            }
            $floors[] = ['floor' => $name, 'name' => ADOK_Text::t('General'), 'id' => $c, 'flat' => true];
            foreach ($sub as $r) {
                $floors[] = ['floor' => $name, 'name' => self::clean($s['objects'][$r]['name']), 'id' => $r];
            }
        }
        return array_merge($single, $floors);
    }

    /**
     * Ausstattung je Raum. Leere Räume entfallen.
     *
     * @return array{rooms: array, common: array} rooms: je Raum zusätzlich 'items'; common: Einträge, die in den meisten Räumen vorkommen
     *         Eintrag: ['label', 'target' => Objekt, 'device' => Instanz oder 0, 'control' => bedienbar, 'controls' => bedienbare Werte einer Instanz, 'switch' => lässt sich ein- und ausschalten,
     *         'socket' => schaltet nur den Strom für ein angeschlossenes Gerät]
     */
    public static function equip(array $s, array $rooms): array
    {
        $kids = self::children($s);
        $seenIn = [];
        foreach ($rooms as $n => $room) {
            $items = [];
            $todo = [$room['id']];
            $visited = [];
            while ($todo) {
                $cat = array_shift($todo);
                if (isset($visited[$cat])) {
                    continue;
                }
                $visited[$cat] = true;
                foreach ($kids[$cat] ?? [] as $id) {
                    if ($s['objects'][$id]['hidden']) {
                        continue;
                    }
                    if ($s['objects'][$id]['type'] === 0) {
                        if (empty($room['flat'])) {
                            $todo[] = $id;
                        }
                        continue;
                    }
                    $item = self::item($s, $kids, $id);
                    if ($item !== null) {
                        // Gerät und Steckdose davor heißen oft gleich, beide gehören in die Doku
                        $key = $item['label'] . ($item['socket'] ? '|socket' : '');
                        $items[$key] = isset($items[$key]) && $items[$key]['control'] ? $items[$key] : $item;
                    }
                }
            }
            $rooms[$n]['items'] = array_values($items);
        }
        foreach (self::thermostats($s, $kids, $rooms) as $n => $items) {
            $rooms[$n]['items'] = array_merge($rooms[$n]['items'], $items);
        }
        foreach ($rooms as $room) {
            $items = $room['items'];
            foreach (array_unique(array_column($items, 'target')) as $t) {
                $seenIn[$t] = ($seenIn[$t] ?? 0) + 1;
            }
        }
        $rooms = array_values(array_filter($rooms, fn ($r) => $r['items'] !== []));
        $isCommon = fn (array $i) => $seenIn[$i['target']] >= self::COMMON_MIN && $seenIn[$i['target']] * 2 > count($rooms);
        $common = [];
        $out = [];
        foreach ($rooms as $r) {
            foreach (array_filter($r['items'], $isCommon) as $i) {
                $common[$i['target']] = $i;
            }
            $r['items'] = array_values(array_filter($r['items'], fn ($i) => !$isCommon($i)));
            if ($r['items']) {
                $out[] = $r;
            }
        }
        return ['rooms' => $out, 'common' => array_values($common)];
    }

    /**
     * Raum, den ein Gerätename nennt: „TRV Kinderzimmer 2“ gehört zu „Kind II“. Der genaueste Treffer gilt.
     * Nennt der Name mehrere Räume oder gibt es den Raum zweimal, bleibt es offen.
     *
     * @return int|null Schlüssel in $rooms
     */
    public static function byName(array $rooms, string $name): ?int
    {
        $words = self::words($name);
        $best = 0;
        $hits = [];
        foreach ($rooms as $n => $room) {
            $need = empty($room['flat']) ? self::words($room['name']) : [];
            $size = preg_grep('/\D/', $need) ? count($need) : 0; // eine Zahl allein ist kein Raum
            for ($at = 0; $size > 0 && $size >= $best && $at + $size <= count($words); $at++) {
                if (array_slice($words, $at, $size) === $need) {
                    $hits = $size > $best ? [$n] : array_merge($hits, [$n]);
                    $best = $size;
                    break;
                }
            }
        }
        return count($hits) === 1 ? $hits[0] : null;
    }

    /** Wörter eines Namens in einheitlicher Form, ohne „Zimmer“ und „Raum“. @return string[] */
    private static function words(string $name): array
    {
        preg_match_all('/\p{L}+|\d+/u', mb_strtolower(self::clean($name)), $m);
        $out = [];
        foreach ($m[0] as $w) {
            $w = (string) preg_replace('/(zimmer|raum|räume|rooms?)$/u', '', $w);
            if ($w !== '') {
                $out[] = (string) (self::SAME_ROOM[$w] ?? $w);
            } elseif (!in_array(end($out), self::SAME_ROOM, true)) {
                $out[] = 'raum'; // „Zimmer 1“ ist mehr als „1“, aus „Living room“ wird nur „wohn“
            }
        }
        return $out;
    }

    /**
     * Thermostate, die in keinem Raum liegen oder verknüpft sind, nach ihrem Namen.
     * Hat ein Raum schon eines, gilt die Auswahl dort. Hängen im selben Raum Geräte mehrerer Module, zählen nur die,
     * die funktionieren und zuletzt gemeldet haben: Die übrigen sind abgelöst.
     *
     * @return array<int, array> je Schlüssel in $rooms die zusätzlichen Einträge
     */
    private static function thermostats(array $s, array $kids, array $rooms): array
    {
        $is = fn (int $id) => $id > 0 && preg_match(self::THERMOSTAT, $s['objects'][$id]['name'] . ' ' . $s['instances'][$id]['moduleName']);
        $placed = [];
        $has = [];
        foreach ($rooms as $n => $room) {
            foreach ($room['items'] as $i) {
                $placed[$i['device']] = true;
                $has[$n] = !empty($has[$n]) || $is($i['device']);
            }
        }
        $found = [];
        foreach ($s['instances'] as $id => $i) {
            if ($i['moduleType'] !== 3 || isset($placed[$id]) || !empty($s['objects'][$id]['outOfScope']) || $s['objects'][$id]['hidden'] || !$is($id)) {
                continue;
            }
            $n = self::byName($rooms, $s['objects'][$id]['name']);
            $item = $n === null || !empty($has[$n]) ? null : self::item($s, $kids, $id);
            if ($item !== null && $item['control']) {
                $time = max(array_merge([0], array_map(fn ($c) => (int) ($s['variables'][$c]['updated'] ?? 0), $kids[$id] ?? [])));
                $found[$n][] = ['item' => $item, 'module' => $i['moduleName'], 'time' => $time, 'works' => $i['status'] === 102];
            }
        }
        $out = [];
        foreach ($found as $n => $list) {
            $list = array_filter($list, fn ($t) => $t['works']) ?: $list;
            $last = [];
            foreach ($list as $t) {
                $last[$t['module']] = max($last[$t['module']] ?? 0, $t['time']);
            }
            $list = array_filter($list, fn ($t) => $last[$t['module']] >= max($last) - self::REPLACED_AFTER);
            $out[$n] = array_column($list, 'item');
            usort($out[$n], fn ($a, $b) => mb_strtolower($a['label']) <=> mb_strtolower($b['label']));
        }
        return $out;
    }

    /** Heißt ein Eintrag nur wie ein Raum, kommt Hersteller oder Modul dazu: „Wohnzimmer – Denon“. */
    public static function describe(array $s, array $i, string $room): string
    {
        $label = $i['label'];
        $isRoom = mb_strtolower($label) === mb_strtolower($room) || preg_match('/^\S*(zimmer|raum|room)( ?\d+)?$/iu', $label);
        return $isRoom ? self::withDevice($s, $i) : $label;
    }

    /** Bezeichnung mit Hersteller, sonst Modul, sonst Gerätename, wenn sie das nicht schon nennt. */
    public static function withDevice(array $s, array $i): string
    {
        $label = $i['label'];
        if ($i['device'] === 0 || strpos($label, '(') !== false) {
            return $label;
        }
        $module = $s['instances'][$i['device']]['moduleName'];
        // „DenonAVRTelnet“ → „Denon AVR Telnet“, „MieleAtHomeDevice“ → „Miele At Home“
        $module = preg_match(self::GENERIC_MODULE, $module) ? '' : trim((string) preg_replace(['/(Device|Ger(ae|ä)t)$/u', '/(?<=[a-zäöü])(?=[A-ZÄÖÜ])|(?<=[A-Z])(?=[A-Z][a-z])/u'], ['', ' '], $module));
        foreach ([ADOK_Parts::vendor($s, $i['device']), $module, self::clean($s['objects'][$i['device']]['name'])] as $more) {
            if ($more !== '' && mb_stripos($label, $more) === false && mb_stripos($more, $label) === false) {
                return $label . ' – ' . $more;
            }
        }
        return $label;
    }

    /** Name ohne Platzhalter: Symcon meldet unbenannte Objekte als „Unnamed Object (ID: 12345)“, Z-Wave nennt Messwerte „Sensor Multilevel (Lufttemperatur)“. */
    public static function clean(string $name): string
    {
        return trim((string) preg_replace(['/^(Unnamed Object|Unbenanntes Objekt) \(ID: ?\d+\)$/u', '/\bSensor (?:Multilevel|Bin(?:är|ary)) \(([^()]+)\)/iu'], ['', '$1'], trim($name)));
    }

    /** Instanz, zu der ein Objekt gehört, sonst 0. */
    public static function deviceOf(array $s, int $id): int
    {
        for ($guard = 0; $id > 0 && isset($s['objects'][$id]) && $guard < 50; $guard++) {
            if ($s['objects'][$id]['type'] === 1) {
                return $id;
            }
            $id = (int) $s['objects'][$id]['parent'];
        }
        return 0;
    }

    private static function item(array $s, array $kids, int $id): ?array
    {
        $o = $s['objects'][$id];
        $label = self::clean($o['name']);
        $target = $id;
        if ($o['type'] === 6) {
            $target = (int) ($s['links'][$id]['target'] ?? 0);
            if (!isset($s['objects'][$target])) {
                return null; // tote Verknüpfung, steht in der Technik-Doku
            }
        }
        $t = $s['objects'][$target];
        $name = self::clean($t['name']);
        $controls = [];
        $switch = false;
        switch ($t['type']) {
            case 1:
                if (($s['instances'][$target]['moduleType'] ?? 0) !== 3) {
                    return null; // Verbindungen und Kernmodule sagen dem Betreiber nichts
                }
                if (preg_match('/kachel|\btile\b/iu', $label)) {
                    return null; // reine Anzeigekachel
                }
                foreach ($kids[$target] ?? [] as $c) {
                    $cn = self::clean($s['objects'][$c]['name']);
                    if ($cn === '' || $s['objects'][$c]['hidden'] || !self::hasAction($s, $c) || preg_match(self::TECHNICAL, $cn)) {
                        continue;
                    }
                    if (($s['variables'][$c]['type'] === 0 && preg_match(self::SWITCH_NAME, $cn)) || mb_strtolower($cn) === 'spannungsversorgung') {
                        $switch = true;
                    } else {
                        $controls[] = $cn;
                    }
                }
                if ($switch) {
                    $controls = array_values(array_diff($controls, ['Status'])); // sagt neben dem Schalter nichts
                }
                $control = $switch || $controls !== [];
                break;
            case 2:
                // „Daten (Boolean)“ eines Rauchmelders ist technisch schaltbar, zu bedienen gibt es dort nichts
                $control = self::hasAction($s, $target) && !preg_match(self::TECHNICAL, $name);
                $parent = $s['objects'][$t['parent']] ?? null;
                if ($parent && $parent['type'] === 1) {
                    $name = trim(self::clean($parent['name']) . ' – ' . $name, ' –');
                }
                break;
            case 3:
                $control = true;
                break;
            case 5:
                if (($s['media'][$target]['type'] ?? 0) !== 3) {
                    return null; // nur Kamerabilder (Stream), keine Diagramme und Dokumente
                }
                $control = false;
                break;
            default:
                return null;
        }
        $label = $label !== '' ? $label : $name;
        $device = self::deviceOf($s, $target);
        $isSwitch = $t['type'] === 1 ? $switch && !$controls : $t['type'] === 2 && $control && $s['variables'][$target]['type'] === 0;
        $socket = $isSwitch && $device > 0 && !preg_match(self::NO_SOCKET, $label . ' ' . $s['objects'][$device]['name']) && self::isSocket($s, $kids, $device);
        return $label === '' ? null : ['label' => $label, 'target' => $target, 'device' => $device, 'control' => $control, 'controls' => $controls, 'switch' => $switch, 'socket' => $socket];
    }

    /** Schaltet die Instanz nur den Strom? Erkennbar am Namen oder an der eigenen Messung von Leistung und Energie. */
    private static function isSocket(array $s, array $kids, int $device): bool
    {
        if (preg_match(self::SOCKET_NAME, $s['objects'][$device]['name'] . ' ' . $s['instances'][$device]['moduleName'])) {
            return true;
        }
        $names = array_map(fn ($c) => self::clean($s['objects'][$c]['name']), array_filter($kids[$device] ?? [], fn ($c) => in_array($s['variables'][$c]['type'] ?? -1, [1, 2], true)));
        return preg_grep(self::POWER, $names) && preg_grep(self::ENERGY, $names);
    }

    private static function hasAction(array $s, int $id): bool
    {
        $v = $s['variables'][$id] ?? null;
        if ($v === null) {
            return false;
        }
        // Eigene Aktion: ab 10000 Objekt-ID, 1 = ausdrücklich gesperrt, 0 = Aktion des Moduls gilt
        return $v['customAction'] >= 10000 || ($v['customAction'] === 0 && $v['action'] >= 10000);
    }

    private static function isCategory(array $s, int $id): bool
    {
        return isset($s['objects'][$id]) && $s['objects'][$id]['type'] === 0;
    }

    /** Kinder je Objekt in der Reihenfolge der Konsole. */
    private static function children(array $s): array
    {
        $kids = [];
        foreach ($s['objects'] as $id => $o) {
            if ($id !== 0) {
                $kids[$o['parent']][] = $id;
            }
        }
        foreach ($kids as &$list) {
            usort($list, fn ($a, $b) => [$s['objects'][$a]['position'], mb_strtolower($s['objects'][$a]['name'])] <=> [$s['objects'][$b]['position'], mb_strtolower($s['objects'][$b]['name'])]);
        }
        return $kids;
    }
}
