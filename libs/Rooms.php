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
    private const TECHNICAL = '/^(daten \\(|sicherung \\(|schalte alle|kindersicherung|anzeigemodus|countdown|zustand nach|gui |input source|surround)/iu';
    private const SWITCH_NAME = '/^(status|schaltvariable|power|betrieb|ein\/aus|schalter)$/iu';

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
            $floors[] = ['floor' => $name, 'name' => 'Allgemein', 'id' => $c, 'flat' => true];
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
     *         Eintrag: ['label', 'target' => Objekt, 'device' => Instanz oder 0, 'control' => bedienbar, 'controls' => bedienbare Werte einer Instanz, 'switch' => lässt sich ein- und ausschalten]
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
                        $items[$item['label']] = isset($items[$item['label']]) && $items[$item['label']]['control'] ? $items[$item['label']] : $item;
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
                    if ($s['variables'][$c]['type'] === 0 && preg_match(self::SWITCH_NAME, $cn)) {
                        $switch = true;
                    } else {
                        $controls[] = $cn;
                    }
                }
                $control = $switch || $controls !== [];
                break;
            case 2:
                $control = self::hasAction($s, $target);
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
        return $label === '' ? null : ['label' => $label, 'target' => $target, 'device' => self::deviceOf($s, $target), 'control' => $control, 'controls' => $controls, 'switch' => $switch];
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
