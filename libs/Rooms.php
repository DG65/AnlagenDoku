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
    private const TECHNICAL = '/^(daten \\(|sicherung \\(|schalte alle|kindersicherung|anzeigemodus|countdown|zustand nach|gui |input source|surround|data \\(|child lock|display mode|power-on)/iu';
    private const SWITCH_NAME = '/^(status|schaltvariable|power|betrieb|ein\/aus|schalter|state|on\/off|switch)$/iu';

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

    /** Name ohne Platzhalter: Symcon meldet unbenannte Objekte als „Unnamed Object (ID: 12345)“. */
    public static function clean(string $name): string
    {
        return trim((string) preg_replace('/^(Unnamed Object|Unbenanntes Objekt) \(ID: ?\d+\)$/u', '', trim($name)));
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
