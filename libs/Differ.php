<?php

declare(strict_types=1);

/** Vergleich zweier Snapshots. Reines PHP. */
class ADOK_Differ
{
    public static function diff(array $old, array $new): array
    {
        $res = [
            'oldCreated' => (int) ($old['meta']['created'] ?? 0),
            'newCreated' => (int) ($new['meta']['created'] ?? 0),
            'added'      => [],
            'removed'    => [],
            'changed'    => [],
            'libraries'  => [],
        ];
        $brief = fn (array $o) => ['id' => $o['id'], 'name' => $o['name'], 'type' => $o['type'], 'location' => $o['location']];

        foreach ($new['objects'] as $id => $o) {
            if (!isset($old['objects'][$id])) {
                $res['added'][] = $brief($o);
            }
        }
        foreach ($old['objects'] as $id => $o) {
            if (!isset($new['objects'][$id])) {
                $res['removed'][] = $brief($o);
                continue;
            }
            $n = $new['objects'][$id];
            $ch = [];
            if ($o['name'] !== $n['name']) {
                $ch[] = ['field' => ADOK_Text::t('Name'), 'old' => $o['name'], 'new' => $n['name']];
            }
            if ($o['parent'] !== $n['parent']) {
                $ch[] = ['field' => ADOK_Text::t('Place'), 'old' => self::dir($o['location']), 'new' => self::dir($n['location'])];
            }
            if ($o['type'] !== $n['type']) {
                $ch[] = ['field' => ADOK_Text::t('Object type'), 'old' => $o['type'], 'new' => $n['type']];
            } else {
                $ch = array_merge($ch, self::details($old, $new, (int) $id, (int) $o['type']));
            }
            if ($ch) {
                $res['changed'][] = ['id' => $id, 'name' => $n['name'], 'type' => $n['type'], 'changes' => $ch];
            }
        }

        $ids = array_unique(array_merge(array_keys($old['libraries'] ?? []), array_keys($new['libraries'] ?? [])));
        foreach ($ids as $lid) {
            $o = $old['libraries'][$lid] ?? null;
            $n = $new['libraries'][$lid] ?? null;
            $ov = $o ? self::libVersion($o) : ADOK_Text::t('not installed');
            $nv = $n ? self::libVersion($n) : ADOK_Text::t('removed');
            if ($ov !== $nv) {
                $res['libraries'][] = ['name' => ($n ?? $o)['name'], 'old' => $ov, 'new' => $nv];
            }
        }
        return $res;
    }

    private static function libVersion(array $l): string
    {
        return trim($l['version'] . ($l['build'] ? ' Build ' . $l['build'] : '') . ($l['date'] ? ' ' . ADOK_Text::t('of %s', date(ADOK_Text::t('Y-m-d'), (int) $l['date'])) : ''));
    }

    private static function dir(string $location): string
    {
        $p = strrpos($location, '\\');
        return $p === false ? ADOK_Text::t('(top level)') : substr($location, 0, $p);
    }

    private static function details(array $old, array $new, int $id, int $type): array
    {
        $ch = [];
        $cmp = function (string $label, $a, $b) use (&$ch) {
            if ($a !== $b) {
                $ch[] = ['field' => $label, 'old' => self::show($a), 'new' => self::show($b)];
            }
        };
        switch ($type) {
            case 1:
                $o = $old['instances'][$id] ?? null;
                $n = $new['instances'][$id] ?? null;
                if (!$o || !$n) {
                    break;
                }
                $cmp(ADOK_Text::t('Status'), ADOK_Analyzer::statusText($o['status']), ADOK_Analyzer::statusText($n['status']));
                $cmp(ADOK_Text::t('Data connection'), $o['connectionId'] ?: '–', $n['connectionId'] ?: '–');
                $cmp(ADOK_Text::t('Module'), $o['moduleName'], $n['moduleName']);
                if (($o['configNote'] ?? '') !== '' || ($n['configNote'] ?? '') !== '') {
                    $why = fn (array $i) => ($i['configNote'] ?? '') !== '' ? ADOK_Text::t('omitted (%s)', ADOK_Text::t($i['configNote'])) : ADOK_Text::t('read');
                    $cmp(ADOK_Text::t('Configuration'), $why($o), $why($n));
                    break; // auf einer Seite unbekannt, Felder nicht vergleichbar
                }
                foreach (array_unique(array_merge(array_keys($o['config']), array_keys($n['config']))) as $k) {
                    $cmp(ADOK_Text::t('Configuration “%s”', $k), $o['config'][$k] ?? ADOK_Text::t('(not present)'), $n['config'][$k] ?? ADOK_Text::t('(not present)'));
                }
                break;
            case 2:
                $o = $old['variables'][$id] ?? null;
                $n = $new['variables'][$id] ?? null;
                if (!$o || !$n) {
                    break;
                }
                $cmp(ADOK_Text::t('Profile'), $o['customProfile'] ?: $o['profile'], $n['customProfile'] ?: $n['profile']);
                $cmp(ADOK_Text::t('Action script'), $o['customAction'] ?: '–', $n['customAction'] ?: '–');
                $cmp(ADOK_Text::t('Archiving'), $o['logged'] ? ADOK_Text::t('yes') : ADOK_Text::t('no'), $n['logged'] ? ADOK_Text::t('yes') : ADOK_Text::t('no'));
                $oa = $old['archive']['variables'][$id]['aggregationType'] ?? null;
                $na = $new['archive']['variables'][$id]['aggregationType'] ?? null;
                if ($oa !== null && $na !== null) {
                    $cmp(ADOK_Text::t('Aggregation'), ADOK_Text::t((string) (ADOK_Analyzer::AGGREGATION[$oa] ?? $oa)), ADOK_Text::t((string) (ADOK_Analyzer::AGGREGATION[$na] ?? $na)));
                }
                break;
            case 3:
                $o = $old['scripts'][$id] ?? null;
                $n = $new['scripts'][$id] ?? null;
                if (!$o || !$n) {
                    break;
                }
                if ($o['hash'] !== $n['hash']) {
                    $ch[] = ['field' => ADOK_Text::t('Contents'), 'old' => ADOK_Text::t('%d lines', $o['lines']), 'new' => ADOK_Text::t('%d lines (changed)', $n['lines'])];
                }
                $cmp(ADOK_Text::t('Status'), $o['broken'] ? ADOK_Text::t('broken') : ADOK_Text::t('ok'), $n['broken'] ? ADOK_Text::t('broken') : ADOK_Text::t('ok'));
                break;
            case 4:
                $o = $old['events'][$id] ?? null;
                $n = $new['events'][$id] ?? null;
                if (!$o || !$n) {
                    break;
                }
                $cmp(ADOK_Text::t('Active'), $o['active'] ? ADOK_Text::t('yes') : ADOK_Text::t('no'), $n['active'] ? ADOK_Text::t('yes') : ADOK_Text::t('no'));
                $name = fn ($x) => '#' . $x;
                $cmp(ADOK_Text::t('Trigger'), ADOK_Analyzer::describeEvent($o, $name), ADOK_Analyzer::describeEvent($n, $name));
                $cmp(ADOK_Text::t('Action'), $o['actionId'], $n['actionId']);
                $cmp(ADOK_Text::t('Action parameter'), $o['actionParams'], $n['actionParams']);
                break;
            case 6:
                $cmp(ADOK_Text::t('Target'), $old['links'][$id]['target'] ?? 0, $new['links'][$id]['target'] ?? 0);
                break;
        }
        return $ch;
    }

    private static function show($v): string
    {
        if (is_bool($v)) {
            return $v ? ADOK_Text::t('yes') : ADOK_Text::t('no');
        }
        if (is_array($v)) {
            return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return (string) $v;
    }
}
