<?php

declare(strict_types=1);

/** Auswertungen auf dem Snapshot. Reines PHP. */
class ADOK_Analyzer
{
    public const OBJECT_TYPES = ['Kategorie', 'Instanz', 'Variable', 'Skript', 'Ereignis', 'Medium', 'Link'];
    public const MODULE_TYPES = ['Kern', 'I/O', 'Splitter', 'Gerät', 'Konfigurator', 'Discovery', 'Visualisierung'];
    public const VARIABLE_TYPES = ['Boolean', 'Integer', 'Float', 'String'];
    public const EVENT_TYPES = ['Auslöser', 'Zyklisch', 'Wochenplan'];
    public const AGGREGATION = ['Standard', 'Zähler'];

    /**
     * Index „wird verwendet von“.
     *
     * @return array<int, array<int, array{by:int, how:string}>>
     */
    public static function usedBy(array $s): array
    {
        $idx = [];
        $add = function (int $target, int $by, string $how) use (&$idx, $s) {
            if ($target <= 0 || $target === $by) {
                return;
            }
            $idx[$target][$by . '|' . $how] = ['by' => $by, 'how' => $how];
        };
        $archiveId = (int) ($s['archive']['instanceId'] ?? 0);

        foreach ($s['events'] as $id => $e) {
            $add((int) $e['triggerVar'], $id, 'Auslöser');
            foreach ($e['conditionVars'] as $v) {
                $add((int) $v, $id, 'Bedingung');
            }
            $parent = (int) ($s['objects'][$id]['parent'] ?? 0);
            if ($parent > 0 && isset($s['objects'][$parent]) && $s['objects'][$parent]['type'] !== 0) {
                $add($parent, $id, 'Ziel (Elternobjekt)');
            }
            foreach (self::idsIn($e['actionParams'], $s) as $t) {
                $add($t, $id, 'Aktionsparameter');
            }
        }
        foreach ($s['scripts'] as $id => $sc) {
            foreach ($sc['refs'] as $t) {
                $add((int) $t, $id, 'Skript (Textsuche)');
            }
        }
        foreach ($s['links'] as $id => $l) {
            $add((int) $l['target'], $id, 'Link');
        }
        foreach ($s['instances'] as $id => $i) {
            if ($id === $archiveId) {
                continue; // referenziert alle geloggten Variablen, steht im Archiv-Kapitel
            }
            foreach ($i['references'] as $t) {
                $add((int) $t, $id, 'Instanz-Referenz');
            }
            $add((int) $i['connectionId'], $id, 'Datenverbindung');
        }
        foreach ($s['variables'] as $id => $v) {
            $add((int) $v['customAction'], $id, 'Aktionsskript');
        }
        ksort($idx);
        return array_map('array_values', $idx);
    }

    /** IDs existierender Objekte in einem verschachtelten Array finden. */
    private static function idsIn($node, array $s): array
    {
        $found = [];
        $walk = function ($n) use (&$walk, &$found, $s) {
            if (is_array($n)) {
                foreach ($n as $v) {
                    $walk($v);
                }
            } elseif ((is_int($n) || (is_string($n) && ctype_digit($n))) && (int) $n >= 10000 && isset($s['objects'][(int) $n])) {
                $found[(int) $n] = true;
            }
        };
        $walk($node);
        return array_keys($found);
    }

    /**
     * Auffälligkeiten.
     *
     * @return array<int, array{level:string, id:int, text:string}>
     */
    public static function findings(array $s): array
    {
        $f = [];
        $exists = fn (int $id) => isset($s['objects'][$id]);
        foreach ($s['instances'] as $id => $i) {
            if ($i['status'] >= 200) {
                $f[] = ['level' => 'Fehler', 'id' => $id, 'text' => 'Instanz meldet Fehlerstatus ' . $i['status']];
            } elseif ($i['status'] === 104) {
                $f[] = ['level' => 'Hinweis', 'id' => $id, 'text' => 'Instanz ist inaktiv'];
            }
            $note = $i['configNote'] ?? '';
            if ($note !== '' && $note !== ADOK_Collector::NOTE_OWN) {
                $f[] = ['level' => 'Hinweis', 'id' => $id, 'text' => 'Konfiguration weggelassen: ' . $note];
            }
        }
        foreach ($s['scripts'] as $id => $sc) {
            if ($sc['broken']) {
                $f[] = ['level' => 'Fehler', 'id' => $id, 'text' => 'Skript ist als defekt markiert'];
            }
        }
        $fullScope = (int) ($s['meta']['root'] ?? 0) === 0;
        foreach ($s['links'] as $id => $l) {
            if ($fullScope && !$exists((int) $l['target'])) {
                $f[] = ['level' => 'Fehler', 'id' => $id, 'text' => 'Link zeigt auf nicht vorhandenes Objekt #' . $l['target']];
            }
        }
        foreach ($s['events'] as $id => $e) {
            if ($e['type'] === 0 && $fullScope && !$exists((int) $e['triggerVar'])) {
                $f[] = ['level' => 'Fehler', 'id' => $id, 'text' => 'Auslöser-Variable #' . $e['triggerVar'] . ' existiert nicht'];
            }
            if (!$e['active']) {
                $f[] = ['level' => 'Hinweis', 'id' => $id, 'text' => 'Ereignis ist inaktiv'];
            }
        }
        usort($f, fn ($a, $b) => [$a['level'], $a['id']] <=> [$b['level'], $b['id']]);
        return $f;
    }

    /** Verbindungskette einer Instanz nach oben (ohne die Instanz selbst). @return int[] */
    public static function chain(array $s, int $id): array
    {
        $chain = [];
        $seen = [$id => true];
        $cur = (int) ($s['instances'][$id]['connectionId'] ?? 0);
        while ($cur > 0 && !isset($seen[$cur]) && isset($s['instances'][$cur])) {
            $chain[] = $cur;
            $seen[$cur] = true;
            $cur = (int) $s['instances'][$cur]['connectionId'];
        }
        return $chain;
    }

    /** Instanzen, die direkt an $id hängen. @return int[] */
    public static function childrenOf(array $s, int $id): array
    {
        $out = [];
        foreach ($s['instances'] as $iid => $i) {
            if ($i['connectionId'] === $id) {
                $out[] = $iid;
            }
        }
        return $out;
    }

    public static function statusText(int $status): string
    {
        switch (true) {
            case $status === 101: return 'wird angelegt';
            case $status === 102: return 'aktiv';
            case $status === 103: return 'wird gelöscht';
            case $status === 104: return 'inaktiv';
            case $status === 105: return 'nicht angelegt';
            case $status === 106: return 'Standby';
            case $status >= 200:  return 'Fehler (' . $status . ')';
        }
        return 'unbekannt (' . $status . ')';
    }

    /** Ereignis als Satz. $name liefert die Bezeichnung eines Objekts. */
    public static function describeEvent(array $e, callable $name): string
    {
        switch ($e['type']) {
            case 0:
                $var = $name((int) $e['triggerVar']);
                $val = is_bool($e['triggerValue']) ? ($e['triggerValue'] ? 'wahr' : 'falsch') : (string) $e['triggerValue'];
                switch ($e['triggerType']) {
                    case 0: return 'Bei Aktualisierung von ' . $var;
                    case 1: return 'Bei Änderung von ' . $var;
                    case 2: return 'Wenn ' . $var . ' über ' . $val . ' steigt';
                    case 3: return 'Wenn ' . $var . ' unter ' . $val . ' fällt';
                    case 4: return 'Wenn ' . $var . ' den Wert ' . $val . ' annimmt';
                }
                return 'Auslöser auf ' . $var;
            case 1:
                $n = max(1, (int) $e['dateValue']);
                $date = [
                    0 => 'Täglich', 1 => 'Einmalig', 2 => $n > 1 ? "Alle $n Tage" : 'Täglich',
                    3 => $n > 1 ? "Alle $n Wochen" : 'Wöchentlich', 4 => $n > 1 ? "Alle $n Monate" : 'Monatlich',
                    5 => 'Jährlich',
                ][$e['dateType']] ?? 'Zyklisch';
                $t = max(1, (int) $e['timeValue']);
                $time = [
                    0 => 'um ' . substr((string) $e['timeFrom'], 0, 5) . ' Uhr',
                    1 => $t > 1 ? "alle $t Sekunden" : 'jede Sekunde',
                    2 => $t > 1 ? "alle $t Minuten" : 'jede Minute',
                    3 => $t > 1 ? "alle $t Stunden" : 'jede Stunde',
                ][$e['timeType']] ?? '';
                if ($e['timeType'] > 0 && in_array($e['dateType'], [0, 2], true) && $n === 1) {
                    return ucfirst($time); // „Alle 5 Minuten“ statt „Täglich, alle 5 Minuten“
                }
                return trim($date . ', ' . $time, ', ');
            case 2:
                $a = array_filter($e['scheduleActions'], fn ($x) => $x !== '');
                return 'Wochenplan' . ($a ? ' (' . implode(' / ', $a) . ')' : '');
        }
        return 'Ereignis';
    }

    /** Ziel eines Ereignisses: Aktionsparameter TARGET, sonst Elternobjekt. */
    public static function eventTarget(array $s, int $eventId): int
    {
        $e = $s['events'][$eventId];
        $t = $e['actionParams']['TARGET'] ?? null;
        if (is_numeric($t) && (int) $t > 0) {
            return (int) $t;
        }
        return (int) ($s['objects'][$eventId]['parent'] ?? 0);
    }
}
