<?php

declare(strict_types=1);

/** Auswertungen auf dem Snapshot. Reines PHP. */
class ADOK_Analyzer
{
    public const OBJECT_TYPES = ['Category', 'Instance', 'Variable', 'Script', 'Event', 'Medium', 'Link'];
    public const MODULE_TYPES = ['Core', 'I/O', 'Splitter', 'Device', 'Configurator', 'Discovery', 'Visualization'];
    public const VARIABLE_TYPES = ['Boolean', 'Integer', 'Float', 'String'];
    public const EVENT_TYPES = ['Trigger', 'Cyclic', 'Weekly schedule'];
    public const AGGREGATION = ['Standard', 'Counter'];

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
            $add((int) $e['triggerVar'], $id, ADOK_Text::t('Trigger'));
            foreach ($e['conditionVars'] as $v) {
                $add((int) $v, $id, ADOK_Text::t('Condition variable'));
            }
            $parent = (int) ($s['objects'][$id]['parent'] ?? 0);
            if ($parent > 0 && isset($s['objects'][$parent]) && $s['objects'][$parent]['type'] !== 0) {
                $add($parent, $id, ADOK_Text::t('Target (parent object)'));
            }
            foreach (self::idsIn($e['actionParams'], $s) as $t) {
                $add($t, $id, ADOK_Text::t('Action parameter'));
            }
        }
        foreach ($s['scripts'] as $id => $sc) {
            foreach ($sc['refs'] as $t) {
                $add((int) $t, $id, ADOK_Text::t('Script (text search)'));
            }
        }
        foreach ($s['links'] as $id => $l) {
            $add((int) $l['target'], $id, ADOK_Text::t('Link'));
        }
        foreach ($s['instances'] as $id => $i) {
            if ($id === $archiveId) {
                continue; // referenziert alle geloggten Variablen, steht im Archiv-Kapitel
            }
            foreach ($i['references'] as $t) {
                $add((int) $t, $id, ADOK_Text::t('Instance reference'));
            }
            $add((int) $i['connectionId'], $id, ADOK_Text::t('Data connection'));
        }
        foreach ($s['variables'] as $id => $v) {
            $add((int) $v['customAction'], $id, ADOK_Text::t('Action script'));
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
                $f[] = ['level' => 'Error', 'id' => $id, 'text' => ($i['statusNote'] ?? '') !== ''
                    ? ADOK_Text::t('Instance reports an error: %s (status %d)', $i['statusNote'], $i['status'])
                    : ADOK_Text::t('Instance reports error status %d', $i['status'])];
            } elseif ($i['status'] === 104) {
                $f[] = ['level' => 'Note', 'id' => $id, 'text' => ADOK_Text::t('Instance is inactive')];
            }
            $note = $i['configNote'] ?? '';
            if ($note !== '' && $note !== ADOK_Collector::NOTE_OWN) {
                $f[] = ['level' => 'Note', 'id' => $id, 'text' => ADOK_Text::t('Configuration omitted: %s', ADOK_Text::t($note))];
            }
        }
        foreach ($s['scripts'] as $id => $sc) {
            if ($sc['broken']) {
                $f[] = ['level' => 'Error', 'id' => $id, 'text' => ADOK_Text::t('Script is marked as broken')];
            }
        }
        foreach (self::supersededPlans($s) as $id => $by) {
            $f[] = ['level' => 'Note', 'id' => $id, 'text' => ADOK_Text::t('Active weekly schedule with the same name on the same object as #%d, probably a leftover', $by)];
        }
        $fullScope = (int) ($s['meta']['root'] ?? 0) === 0;
        foreach ($s['links'] as $id => $l) {
            if ($fullScope && !$exists((int) $l['target'])) {
                $f[] = ['level' => 'Error', 'id' => $id, 'text' => ADOK_Text::t('Link points to missing object #%d', $l['target'])];
            }
        }
        foreach ($s['events'] as $id => $e) {
            if ($e['type'] === 0 && $fullScope && !$exists((int) $e['triggerVar'])) {
                $f[] = ['level' => 'Error', 'id' => $id, 'text' => ADOK_Text::t('Trigger variable #%d does not exist', $e['triggerVar'])];
            }
            if (!$e['active']) {
                $f[] = ['level' => 'Note', 'id' => $id, 'text' => ADOK_Text::t('Event is inactive')];
            }
        }
        usort($f, fn ($a, $b) => [$a['level'], $a['id']] <=> [$b['level'], $b['id']]);
        return $f;
    }

    /**
     * Übrig gebliebene Wochenpläne: aktiv, gleicher Name und gleiches Objekt wie der Plan, den das Modul selbst verwaltet
     * (nur der hat einen Ident). Ohne solchen Plan kann beides gewollt sein, dann bleibt alles stehen.
     *
     * @return array<int, int> Ereignis => Plan, der gilt
     */
    public static function supersededPlans(array $s): array
    {
        $groups = [];
        foreach ($s['events'] as $id => $e) {
            $o = $s['objects'][$id];
            if ($e['active'] && $e['type'] === 2 && ADOK_Rooms::clean($o['name']) !== '' && isset($s['instances'][$o['parent']])) {
                $groups[$o['parent'] . '|' . mb_strtolower($o['name'])][($o['ident'] ?? '') !== '' ? 'own' : 'other'][] = $id;
            }
        }
        $out = [];
        foreach ($groups as $g) {
            if (count($g['own'] ?? []) === 1) {
                $out += array_fill_keys($g['other'] ?? [], $g['own'][0]);
            }
        }
        return $out;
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
            case $status === 101: return ADOK_Text::t('being created');
            case $status === 102: return ADOK_Text::t('active');
            case $status === 103: return ADOK_Text::t('being deleted');
            case $status === 104: return ADOK_Text::t('inactive');
            case $status === 105: return ADOK_Text::t('not created');
            case $status === 106: return ADOK_Text::t('Standby');
            case $status >= 200:  return ADOK_Text::t('Error (%d)', $status);
        }
        return ADOK_Text::t('unknown (%d)', $status);
    }

    /** Ereignis als Satz. $name liefert die Bezeichnung eines Objekts. */
    public static function describeEvent(array $e, callable $name): string
    {
        switch ($e['type']) {
            case 0:
                $var = $name((int) $e['triggerVar']);
                $val = is_bool($e['triggerValue']) ? ($e['triggerValue'] ? ADOK_Text::t('true') : ADOK_Text::t('false')) : (string) $e['triggerValue'];
                switch ($e['triggerType']) {
                    case 0: return ADOK_Text::t('When %s is updated', $var);
                    case 1: return ADOK_Text::t('When %s changes', $var);
                    case 2: return ADOK_Text::t('When %s rises above %s', $var, $val);
                    case 3: return ADOK_Text::t('When %s falls below %s', $var, $val);
                    case 4: return ADOK_Text::t('When %s reaches the value %s', $var, $val);
                }
                return ADOK_Text::t('Trigger on %s', $var);
            case 1:
                $n = max(1, (int) $e['dateValue']);
                $date = [
                    0 => ADOK_Text::t('Daily'), 1 => ADOK_Text::t('Once'), 2 => $n > 1 ? ADOK_Text::t('Every %d days', $n) : ADOK_Text::t('Daily'),
                    3 => $n > 1 ? ADOK_Text::t('Every %d weeks', $n) : ADOK_Text::t('Weekly'), 4 => $n > 1 ? ADOK_Text::t('Every %d months', $n) : ADOK_Text::t('Monthly'),
                    5 => ADOK_Text::t('Yearly'),
                ][$e['dateType']] ?? ADOK_Text::t('Cyclic');
                $t = max(1, (int) $e['timeValue']);
                $time = [
                    0 => ADOK_Text::t('at %s', substr((string) $e['timeFrom'], 0, 5)),
                    1 => $t > 1 ? ADOK_Text::t('every %d seconds', $t) : ADOK_Text::t('every second'),
                    2 => $t > 1 ? ADOK_Text::t('every %d minutes', $t) : ADOK_Text::t('every minute'),
                    3 => $t > 1 ? ADOK_Text::t('every %d hours', $t) : ADOK_Text::t('every hour'),
                ][$e['timeType']] ?? '';
                if ($e['timeType'] > 0 && in_array($e['dateType'], [0, 2], true) && $n === 1) {
                    return ucfirst($time); // „Alle 5 Minuten“ statt „Täglich, alle 5 Minuten“
                }
                return trim($date . ', ' . $time, ', ');
            case 2:
                $a = array_filter($e['scheduleActions'], fn ($x) => $x !== '');
                return ADOK_Text::t('Weekly schedule') . ($a ? ' (' . implode(' / ', $a) . ')' : '');
        }
        return ADOK_Text::t('Event');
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
