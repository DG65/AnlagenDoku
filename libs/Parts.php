<?php

declare(strict_types=1);

/**
 * Stückliste nach Hersteller. Reines PHP auf dem Snapshot.
 *
 * Der Hersteller stammt aus der Konfiguration oder aus der Angabe des Moduls. Steht dort nur ein Übertragungsweg
 * (MQTT, Z-Wave …), ist der Hersteller unbekannt. Einträge von Hand gehen immer vor.
 */
class ADOK_Parts
{
    /** Angaben im Feld „Vendor“, die einen Übertragungsweg oder eine Software-Brücke nennen, keinen Hersteller */
    private const PROTOCOLS = ['mqtt', 'modbus', 'z-wave', 'zwave', 'zigbee', 'zigbee2mqtt', 'csa', 'matter', 'knx', 'eib', 'enocean', 'onvif',
        'lcn', 'dmx', 'm-bus', 'mbus', 'bacnet', '1-wire', 'onewire', 'homematic', 'generic', 'diverse', 'various', 'symcon', 'symcon gmbh'];

    /**
     * @param array $manual von Hand: [['id' => Objekt oder 0, 'vendor', 'model', 'count'], …], count 0 = nicht aufführen
     * @return array{vendors: array<string, array>, unknown: array, plain: array<string,int>}
     *         Zeile: ['label', 'module', 'count', 'devices' => [['id', 'serial', 'firmware', 'entered' => Hersteller oder Modell von Hand], …]]
     */
    public static function build(array $s, array $manual = []): array
    {
        $entries = [];
        $done = [];
        foreach ($manual as $m) {
            $dev = $m['id'] > 0 ? ADOK_Rooms::deviceOf($s, $m['id']) : 0;
            if ($m['id'] > 0 && $dev === 0) {
                continue; // Gerät gibt es nicht mehr oder liegt außerhalb des Startobjekts
            }
            if ($dev > 0) {
                $done[$dev] = true;
            }
            $auto = $dev > 0 ? self::entry($s, $dev) : ['id' => 0, 'vendor' => '', 'via' => '', 'model' => '', 'module' => '', 'serial' => '', 'firmware' => ''];
            $auto['vendor'] = $m['vendor'] !== '' ? $m['vendor'] : $auto['vendor'];
            $auto['model'] = $m['model'] !== '' ? $m['model'] : $auto['model'];
            if ($m['count'] > 0 && $auto['vendor'] . $auto['model'] . $auto['module'] !== '') {
                $entries[] = ['count' => $m['count'], 'manual' => true, 'entered' => $dev === 0 || $m['vendor'] . $m['model'] !== ''] + $auto;
            }
        }
        foreach ($s['instances'] as $id => $i) {
            if ($i['moduleType'] === 3 && !isset($done[$id])) {
                $entries[] = ['count' => 1, 'manual' => false, 'entered' => false] + self::entry($s, $id);
            }
        }

        // Gleiche Seriennummer = dasselbe Gerät, nur über zwei Module eingebunden
        $serials = [];
        foreach ($entries as $n => $e) {
            $sn = mb_strtolower($e['serial']);
            if (strlen($sn) < 5) {
                continue;
            }
            if (isset($serials[$sn])) {
                $first = &$entries[$serials[$sn]];
                foreach (['vendor', 'model', 'firmware'] as $k) {
                    $first[$k] = $first[$k] !== '' ? $first[$k] : $e[$k];
                }
                unset($first, $entries[$n]);
                continue;
            }
            $serials[$sn] = $n;
        }

        $vendors = [];
        $unknown = [];
        $plain = [];
        $spelling = [];
        foreach ($entries as $e) {
            if ($e['vendor'] === '' && $e['model'] === '' && $e['via'] === '' && !$e['manual']) {
                $plain[$e['module']] = ($plain[$e['module']] ?? 0) + 1;
                continue;
            }
            $label = $e['model'] !== '' ? $e['model'] : ($e['module'] !== '' ? $e['module'] : ADOK_Text::t('without designation'));
            $row = mb_strtolower($label . '|' . $e['module']);
            if ($e['vendor'] === '') {
                $list = &$unknown;
                $row .= '|' . $e['via'];
            } else {
                $key = mb_strtolower($e['vendor']);
                $spelling[$key] = $spelling[$key] ?? $e['vendor'];
                $list = &$vendors[$spelling[$key]];
            }
            $list[$row] = $list[$row] ?? ['label' => $label, 'module' => $e['module'], 'via' => $e['via'], 'count' => 0, 'devices' => []];
            $list[$row]['count'] += $e['count'];
            $list[$row]['devices'][] = ['id' => $e['id'], 'serial' => $e['serial'], 'firmware' => $e['firmware'], 'entered' => $e['entered']];
            unset($list);
        }
        $sort = function (array $rows): array {
            uasort($rows, fn ($a, $b) => strnatcasecmp($a['label'], $b['label']));
            return array_values($rows);
        };
        uksort($vendors, 'strnatcasecmp');
        uksort($plain, 'strnatcasecmp');
        return ['vendors' => array_map($sort, $vendors), 'unknown' => $sort($unknown), 'plain' => $plain];
    }

    /** Anzahl der Geräte ohne auslesbaren Hersteller in einer Stückliste aus build(). */
    public static function missing(array $parts): int
    {
        return array_sum(array_column($parts['unknown'], 'count'));
    }

    /** Geräte mit bekanntem Hersteller. @return int[] */
    public static function known(array $s): array
    {
        return array_values(array_filter(array_keys($s['instances']), fn ($id) => $s['instances'][$id]['moduleType'] === 3 && self::entry($s, $id)['vendor'] !== ''));
    }

    /** Hersteller eines Geräts, '' = unbekannt. */
    public static function vendor(array $s, int $id): string
    {
        return self::entry($s, $id)['vendor'];
    }

    private static function entry(array $s, int $id): array
    {
        $i = $s['instances'][$id];
        $p = ($i['product'] ?? []) + ['vendor' => '', 'moduleVendor' => '', 'model' => '', 'serial' => '', 'firmware' => ''];
        $mv = trim($p['moduleVendor']);
        $isProtocol = in_array(mb_strtolower($mv), self::PROTOCOLS, true);
        // Aus der Konfiguration kommt oft ein internes Kürzel wie „panasonic“
        $own = preg_match('/^[a-z]{4,}$/', $p['vendor']) ? ucfirst($p['vendor']) : $p['vendor'];
        // Kacheln zeigen ein Gerät nur an, sie sind keines
        $isTile = (bool) preg_match('/Tile|Kachel/i', $i['moduleName']);
        return [
            'id'       => $id,
            'vendor'   => $isTile ? '' : ($own !== '' ? $own : ($isProtocol ? '' : $mv)),
            'via'      => $isTile || !$isProtocol ? '' : $mv,
            'model'    => $isTile ? '' : $p['model'],
            'module'   => $i['moduleName'],
            'serial'   => $isTile ? '' : $p['serial'],
            'firmware' => $p['firmware'],
        ];
    }
}
