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

    /** Themen, hinter denen erst der zweite Teil das Gerät nennt */
    private const TOPIC_PREFIXES = ['zigbee2mqtt', 'tele', 'stat', 'cmnd', 'tasmota', 'shellies', 'homie', 'esphome', 'devices'];

    /**
     * @param array $manual von Hand: [['id' => Objekt oder 0, 'vendor', 'model', 'count'], …], count 0 = nicht aufführen
     * @return array{vendors: array<string, array>, unknown: array, plain: array<string,int>}
     *         Zeile: ['label', 'module', 'count' => Geräte, 'merged' => zusammengefasste MQTT-Einträge, 'devices' => [['id', 'serial', 'firmware', 'entered' => Hersteller oder Modell von Hand, 'also' => weitere MQTT-Einträge desselben Geräts], …]]
     */
    public static function build(array $s, array $manual = []): array
    {
        $entries = [];
        $done = [];
        $left = []; // MQTT-Themen und Z-Wave-Knoten, die der Nutzer mit Anzahl 0 weglässt
        $functions = self::functions($s);
        foreach ($manual as $m) {
            $dev = $m['id'] > 0 ? ADOK_Rooms::deviceOf($s, $m['id']) : 0;
            if ($m['id'] > 0 && $dev === 0) {
                continue; // Gerät gibt es nicht mehr oder liegt außerhalb des Startobjekts
            }
            if ($dev > 0) {
                $done[$dev] = true;
            }
            $auto = $dev > 0 ? self::entry($s, $dev, $functions) : ['id' => 0, 'vendor' => '', 'via' => '', 'model' => '', 'module' => '', 'serial' => '', 'firmware' => ''];
            $auto['vendor'] = $m['vendor'] !== '' ? $m['vendor'] : $auto['vendor'];
            $auto['model'] = $m['model'] !== '' ? $m['model'] : $auto['model'];
            if ($m['count'] > 0 && $auto['vendor'] . $auto['model'] . $auto['module'] !== '') {
                $entries[] = ['count' => $m['count'], 'manual' => true, 'entered' => $dev === 0 || $m['vendor'] . $m['model'] !== ''] + $auto;
            } elseif ($m['count'] <= 0 && (self::isMqtt($auto) || ($auto['node'] ?? '') !== '')) {
                $left[] = $auto;
            }
        }
        foreach ($s['instances'] as $id => $i) {
            if ($i['moduleType'] === 3 && !isset($done[$id])) {
                $entries[] = ['count' => 1, 'manual' => false, 'entered' => false] + self::entry($s, $id, $functions);
            }
        }

        // Z-Wave: je Kanal eine Instanz, aber ein Gerät. Einträge von Hand stehen vorn und gelten für alle Kanäle.
        $nodes = [];
        $leftNodes = array_filter(array_column($left, 'node'), 'strlen');
        foreach ($entries as $n => $e) {
            $node = $e['node'] ?? '';
            if ($node === '') {
                continue;
            }
            if (in_array($node, $leftNodes, true)) {
                unset($entries[$n]);
            } elseif (isset($nodes[$node])) {
                $first = &$entries[$nodes[$node]];
                foreach (['vendor', 'model', 'serial', 'firmware'] as $k) {
                    $first[$k] = $first[$k] !== '' ? $first[$k] : $e[$k];
                }
                $first['more'][] = $e['id'];
                unset($first, $entries[$n]);
            } else {
                $nodes[$node] = $n;
            }
        }

        // Gleiche Seriennummer = dasselbe Gerät, nur über zwei Module eingebunden
        $serials = [];
        foreach ($entries as $n => $e) {
            $sn = mb_strtolower($e['serial']);
            if (strlen($sn) < 5 || ($e['node'] ?? '') !== '') {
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

        // Je Wert ein MQTT-Eintrag, aber ein Gerät: nach dem Thema zusammenfassen oder dem Gerät mit demselben Thema zuschlagen
        $same = fn (array $a, array $b) => $a['topic'] === $b['topic'] && ($a['connection'] === $b['connection'] || $a['connection'] * $b['connection'] === 0);
        $owners = array_filter($entries, fn ($e) => ($e['topic'] ?? '') !== '' && $e['vendor'] !== '');
        $groups = [];
        foreach ($entries as $n => $e) {
            if (!self::isMqtt($e)) {
                continue;
            }
            foreach ($left as $l) {
                if ($l['topic'] !== '' && $same($e, $l)) {
                    unset($entries[$n]);
                    continue 2;
                }
            }
            foreach ($owners as $o => $owner) {
                if ($same($e, $owner)) {
                    $entries[$o]['also'] = ($entries[$o]['also'] ?? 0) + 1;
                    unset($entries[$n]);
                    continue 2;
                }
            }
            $groups[$e['connection'] . '|' . $e['topic']][] = $n;
        }

        $vendors = [];
        $unknown = [];
        $plain = [];
        $spelling = [];
        foreach ($groups as $key => $list) {
            $e = $entries[$list[0]];
            $unknown['mqtt|' . $key] = ['label' => $e['topic'], 'module' => $e['module'], 'via' => $e['via'], 'count' => max(array_map(fn ($n) => $entries[$n]['count'], $list)), 'merged' => count($list),
                'devices' => array_map(fn ($n) => ['id' => $entries[$n]['id'], 'serial' => $entries[$n]['serial'], 'firmware' => $entries[$n]['firmware'], 'entered' => $entries[$n]['entered'], 'also' => 0], $list)];
            $entries = array_diff_key($entries, array_flip($list));
        }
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
            $list[$row] = $list[$row] ?? ['label' => $label, 'module' => $e['module'], 'via' => $e['via'], 'count' => 0, 'merged' => 0, 'devices' => []];
            $list[$row]['count'] += $e['count'];
            $list[$row]['devices'][] = ['id' => $e['id'], 'serial' => $e['serial'], 'firmware' => $e['firmware'], 'entered' => $e['entered'], 'also' => $e['also'] ?? 0];
            foreach ($e['more'] ?? [] as $id) {
                $list[$row]['devices'][] = ['id' => $id, 'serial' => '', 'firmware' => '', 'entered' => $e['entered'], 'also' => 0];
            }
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

    /** Anzahl der Einträge ohne auslesbaren Hersteller in einer Stückliste aus build(). */
    public static function missing(array $parts): int
    {
        return array_sum(array_column($parts['unknown'], 'count'));
    }

    /** Geräte, deren Modul oder Konfiguration den Hersteller nennt. Funkaktoren gehören nicht dazu, sie sind keine zentrale Technik. @return int[] */
    public static function known(array $s): array
    {
        $functions = self::functions($s);
        return array_values(array_filter(array_keys($s['instances']), fn ($id) => $s['instances'][$id]['moduleType'] === 3 && empty($s['instances'][$id]['product']['radio']) && self::entry($s, $id, $functions)['vendor'] !== ''));
    }

    /** Hersteller eines Geräts wie in known(), '' = unbekannt. */
    public static function vendor(array $s, int $id): string
    {
        return empty($s['instances'][$id]['product']['radio']) ? self::entry($s, $id, self::functions($s))['vendor'] : '';
    }

    /**
     * Instanzen, deren Modul zwar einen Hersteller nennt, die aber kein Gerät sind:
     * 1. Der „Hersteller“ ist der Autor des Moduls, und nichts deutet auf ein Gerät hin.
     * 2. Ohne Verbindung, Adresse, Modell und Seriennummer, während ein anderes Modul derselben Bibliothek
     *    ein Gerät dieses Herstellers einbindet (Raumgruppe neben dem Thermostat). Bindet auch das eigene Modul
     *    Geräte ein, ist es nur ein noch nicht fertig eingerichtetes Gerät.
     *
     * @return array<int, true>
     */
    private static function functions(array $s): array
    {
        $library = [];
        $author = [];
        foreach ($s['libraries'] ?? [] as $lid => $l) {
            foreach ($l['modules'] ?? [] as $m) {
                $library[$m['id']] = (string) $lid;
                $author[$m['id']] = mb_strtolower(trim($l['author'] ?? ''));
            }
        }
        $devices = []; // Bibliothek|Hersteller => Module mit einem greifbaren Gerät
        $candidates = [];
        foreach ($s['instances'] as $id => $i) {
            $module = $i['moduleId'] ?? '';
            $p = $i['product'] ?? [];
            $vendor = mb_strtolower(trim($p['moduleVendor'] ?? ''));
            if ($i['moduleType'] !== 3 || $vendor === '' || !isset($library[$module]) || ($p['vendor'] ?? '') !== '') {
                continue;
            }
            $key = $library[$module] . '|' . $vendor;
            $tangible = ($i['address'] ?? '') . ($p['model'] ?? '') . ($p['serial'] ?? '') !== '';
            if ($tangible || $i['connectionId'] > 0) {
                $devices[$key][$module] = true;
            }
            // Ohne lesbare Konfiguration lässt sich nichts ausschließen
            if (!$tangible && ($i['configNote'] ?? '') === '') {
                $candidates[$id] = [$key, $module, $vendor === $author[$module], $i['connectionId'] > 0];
            }
        }
        return array_map(fn () => true, array_filter($candidates, fn ($c) => $c[2] || (!$c[3] && !empty($devices[$c[0]]) && !isset($devices[$c[0]][$c[1]]))));
    }

    private static function isMqtt(array $e): bool
    {
        return ($e['topic'] ?? '') !== '' && $e['vendor'] === '' && $e['model'] === '' && mb_strtolower($e['via']) === 'mqtt';
    }

    /** Teil des MQTT-Themas, der das Gerät nennt, '' = keiner. */
    private static function topic(string $address): string
    {
        if (!preg_match('/(?:^|, )(?:mqtt|base)?topic: ([^,]+)/i', $address, $m)) {
            return '';
        }
        $parts = array_values(array_filter(explode('/', trim($m[1])), 'strlen'));
        if (in_array(mb_strtolower($parts[0] ?? ''), self::TOPIC_PREFIXES, true)) {
            array_shift($parts);
        }
        return preg_match('/[+#*]/', $parts[0] ?? '') ? '' : ($parts[0] ?? '');
    }

    private static function entry(array $s, int $id, array $functions): array
    {
        $i = $s['instances'][$id];
        $p = ($i['product'] ?? []) + ['vendor' => '', 'moduleVendor' => '', 'model' => '', 'serial' => '', 'firmware' => ''];
        $mv = trim($p['moduleVendor']);
        $isProtocol = in_array(mb_strtolower($mv), self::PROTOCOLS, true);
        // Aus der Konfiguration kommt oft ein internes Kürzel wie „panasonic“
        $own = preg_match('/^[a-z]{4,}$/', $p['vendor']) ? ucfirst($p['vendor']) : $p['vendor'];
        // Kacheln und Zusatzfunktionen zeigen oder steuern ein Gerät nur, sie sind keines
        $isTile = isset($functions[$id]) || preg_match('/Tile|Kachel/i', $i['moduleName']);
        return [
            'id'       => $id,
            'vendor'   => $isTile ? '' : ($own !== '' ? $own : ($isProtocol ? '' : $mv)),
            'via'      => $isTile || !$isProtocol ? '' : $mv,
            'model'    => $isTile ? '' : $p['model'],
            'module'   => $i['moduleName'],
            'serial'   => $isTile ? '' : $p['serial'],
            'firmware' => $p['firmware'],
            'topic'    => $isTile ? '' : self::topic($i['address'] ?? ''),
            'connection' => $i['connectionId'] ?? 0,
            'node'     => $isTile ? '' : ($p['node'] ?? ''),
        ];
    }
}
