<?php

declare(strict_types=1);

/**
 * Erklärende Inhalte der Betreiber-Doku: Bedeutung der Einträge, erkannte zentrale Technik, Batterien, Schaltzeiten.
 * Reines PHP auf dem Snapshot. Beschreibt nur, was sich aus Art und Name sicher ableiten lässt.
 */
class ADOK_Guide
{
    /** Geräte, deren Batterie der Betreiber nicht wechselt (Akku im Roboter, Auto, Hausspeicher) oder die nur zusammenfassen */
    private const NO_BATTERY = '/robo|botvac|vehicle|fahrzeug|inverter|\bems\b|room$|raum$|tile$|kachel|w(ä|ae)chter/iu';

    /** Ab diesem Stand in Prozent gilt eine Batterie als schwach, auch wenn das Gerät nicht warnt */
    private const LOW_LEVEL = 15;
    /** So lange ohne neue Meldung ist der Stand nicht mehr aussagekräftig */
    private const SILENT_DAYS = 90;

    /** Vorführgeräte: Schweigen sie, ist nichts zu tun */
    private const DEMO = '/\bdemo\b/iu';

    /** Bedeutung reiner Anzeigen nach Namen, der erste Treffer gilt */
    private const READ = [
        '/sabotage/iu'                 => 'reports when the housing is opened',
        '/bewegung|motion/iu'          => 'reports motion',
        '/anwesenheit|präsenz|presence|occupancy/iu'      => 'shows whether someone is present',
        '/helligkeit|brightness|illumina/iu'               => 'measures the brightness',
        '/feuchte|feuchtigkeit|humidity|moisture/iu'     => 'measures the humidity',
        '/temperatur/iu'               => 'measures the temperature',
        '/rauch|smoke/iu'                    => 'reports smoke',
        '/leckage|wassermelder|\bleak/iu'     => 'reports leaking water',
        '/co2|luftqualit|air quality/iu'           => 'measures the air quality',
        '/fenster|tür|window|\bdoor/iu'              => 'shows whether it is open or closed',
        '/batterie|battery/iu'                 => 'shows the state of the battery',
        '/leistung|\bpower\b/iu'                 => 'shows the current power',
        '/verbrauch|energie|zähler|consumption|energy|\bmeter\b/iu' => 'shows the consumption',
    ];

    private const LOCK = '/türschlo(ß|ss)|\bschlo(ß|ss)\b|smart ?lock|door ?lock/iu';
    private const LOCK_PROFILE = '/^~?(door)?lock\b|doorlock/iu';
    private const AWNING = '/markise|awning/iu';
    private const BLIND = '/jalousie|rollladen|rolladen|rollo|raffstore|\bblinds?\b|shutter/iu';
    private const BLIND_PROFILE = '/^~?(shutter|blind)/iu';
    /** Drehen der Lamellen ist kein Auf und Zu */
    private const SLAT = '/winkel|lamelle|angle|\bslats?\b|\btilt/iu';
    private const AV_RECEIVER = '/\bavr|avr\b|av-?receiver|denon|marantz|onkyo/iu';

    /** Fachbegriffe an bedienbaren Werten im Klartext */
    private const TERMS = [
        '/^(main )?mute$/iu'                                                  => 'mute',
        '/^((main|master) )?volume$/iu'                                       => 'volume',
        '/^(heizungs-?|heiz-?)?sollwert( \(heizen\))?$|^soll-?temperatur$|^(heating )?setpoint( \(heating\))?$|occupied ?heating ?setpoint/iu' => 'target temperature',
    ];

    /** Zentrale Technik nach Namen von Modul und Instanz, der erste Treffer gilt */
    private const CENTRAL = [
        ['/messung|zähler|smartmeter|3em|\bmeter\b/iu', 'Meter', 'measures electricity or energy'],
        ['/wechselrichter|inverter/iu', 'Inverter', 'makes solar power usable in the house'],
        ['/batteriespeicher|stromspeicher|battery storage/iu', 'Battery storage', 'stores electricity for later'],
        ['/wärmepumpe|heat pump|heishamon|\bwphub/iu', 'Heat pump', 'generates heat for the house'],
        ['/wallbox|charger|\bgo-?e\b/iu', 'Wallbox', 'charges the electric car'],
        ['/klima(anlage|gerät)|air condition|midea/iu', 'Air conditioning', 'cools and heats rooms'],
        ['/lüftungs(anlage|gerät)|ventilation/iu', 'Ventilation', 'provides fresh air'],
        ['/wetterstation|weather station/iu', 'Weather station', 'measures the weather at the house'],
    ];
    private const NOT_CENTRAL = '/airplay|abrechnung|fahrtenbuch|kachel|tile$|gauge|monitor|demo|suche|discovery|virtual/iu';

    private const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** Was ein Eintrag aus ADOK_Rooms bedeutet. */
    public static function meaning(array $s, array $item): string
    {
        $id = $item['target'];
        if (!empty($item['socket'])) {
            return ADOK_Text::t('only switches the power supply, not the device itself');
        }
        $type = $s['objects'][$id]['type'];
        if ($type === 3) {
            return ADOK_Text::t('starts a sequence');
        }
        if ($type === 5) {
            return ADOK_Text::t('shows the camera image');
        }
        if ($type === 1) {
            $names = array_values(array_unique(array_map([self::class, 'term'], array_filter($item['controls'] ?? []))));
            $switch = !empty($item['switch']);
            $verb = ADOK_Text::t(self::verb($s, $item) ?: 'switch on and off');
            if (preg_match(self::AV_RECEIVER, $s['instances'][$id]['moduleName']) && ($switch || $names)) {
                $verb = ADOK_Text::t('AV receiver: %s', $verb);
            }
            if ($switch && !$names) {
                return $verb;
            }
            if ($names) {
                $more = count($names) - 6;
                $list = implode(', ', $more > 1 ? array_slice($names, 0, 6) : $names) . ($more > 1 ? ' ' . ADOK_Text::t('and %d more', $more) : '');
                return $switch ? ADOK_Text::t('%s, adjustable: %s', $verb, $list) : ADOK_Text::t('adjustable: %s', $list);
            }
            return self::byName($item['label']) ?: ADOK_Text::t('shows several values');
        }
        $var = $s['variables'][$id]['type'] ?? 0;
        if ($item['control']) {
            $verb = self::verb($s, $item);
            if ($verb !== '') {
                return ADOK_Text::t($verb);
            }
            return $var === 0 ? ADOK_Text::t('switch on and off') : ($var === 3 ? ADOK_Text::t('change text or selection') : ADOK_Text::t('set value or level'));
        }
        return self::byName($item['label']) ?: ($var === 0 ? ADOK_Text::t('shows a state') : ($var === 3 ? ADOK_Text::t('shows a text') : ADOK_Text::t('shows a value')));
    }

    /** Türschloss, Markise und Jalousie werden nicht „geschaltet“ oder „eingestellt“. '' = nichts davon. */
    private static function verb(array $s, array $item): string
    {
        $o = $s['objects'][$item['target']];
        $names = $item['label'] . ' ' . $o['name'] . ' ' . ($item['device'] > 0 ? $s['objects'][$item['device']]['name'] : '');
        $v = $s['variables'][$item['target']] ?? null;
        $profile = $v === null ? '' : ($v['customProfile'] ?: $v['profile']);
        if ($v !== null && ($v['type'] === 3 || preg_match(self::SLAT, $item['label'] . ' ' . $o['name']))) {
            return '';
        }
        if (preg_match(self::LOCK_PROFILE, $profile) || preg_match(self::LOCK, $names)) {
            return 'lock and unlock';
        }
        if (preg_match(self::AWNING, $names)) {
            return 'extend and retract';
        }
        return preg_match(self::BLIND, $names) || preg_match(self::BLIND_PROFILE, $profile) ? 'open and close' : '';
    }

    private static function term(string $name): string
    {
        foreach (self::TERMS as $re => $text) {
            if (preg_match($re, $name)) {
                return ADOK_Text::t($text);
            }
        }
        return $name;
    }

    private static function byName(string $label): string
    {
        foreach (self::READ as $re => $text) {
            if (preg_match($re, $label)) {
                return ADOK_Text::t($text);
            }
        }
        return '';
    }

    /**
     * Erkannte zentrale Technik für den Fall, dass die Liste in der Instanz leer ist. Nur Geräte mit bekanntem Hersteller.
     *
     * @return array<int, array{id:int, text:string, kind:string}>
     */
    public static function central(array $s): array
    {
        $out = [];
        $ids = ADOK_Parts::known($s);
        // Dasselbe Gerät kann über zwei Module eingebunden sein: gleicher Name einmal, funktionierende Instanz zuerst
        usort($ids, fn ($a, $b) => [$s['instances'][$a]['status'] !== 102, $a] <=> [$s['instances'][$b]['status'] !== 102, $b]);
        $seen = [];
        foreach ($ids as $id) {
            $module = $s['instances'][$id]['moduleName'];
            $name = $s['objects'][$id]['name'];
            if (!empty($s['objects'][$id]['outOfScope']) || preg_match(self::NOT_CENTRAL, $module) || preg_match(self::NOT_CENTRAL, $name)) {
                continue;
            }
            foreach (self::CENTRAL as $order => [$re, $kind, $what]) {
                if (preg_match($re, $module . ' ' . $name)) {
                    $same = $kind . '|' . mb_strtolower(ADOK_Rooms::clean($name));
                    if (isset($seen[$same])) {
                        break;
                    }
                    $seen[$same] = true;
                    // Zähler zuletzt
                    $out[] = ['id' => $id, 'text' => ADOK_Text::t($kind) . ', ' . ADOK_Text::t($what), 'kind' => $kind, 'order' => $order === 0 ? 99 : $order];
                    break;
                }
            }
        }
        usort($out, fn ($a, $b) => [$a['order'], mb_strtolower($s['objects'][$a['id']]['name'])] <=> [$b['order'], mb_strtolower($s['objects'][$b['id']]['name'])]);
        return $out;
    }

    /** Art der zentralen Technik nach Namen von Modul und Instanz, '' = unbekannt. */
    public static function centralKind(string $name): string
    {
        foreach (self::CENTRAL as [$re, $kind]) {
            if (preg_match($re, $name)) {
                return $kind;
            }
        }
        return '';
    }

    /**
     * Geräte mit Batterie zum Wechseln: schwache zuerst, lange stumme zuletzt.
     * Ein stummes Gerät entfällt, wenn ein gleichnamiges eines anderen Moduls noch meldet: Dann ist es die alte Einbindung.
     * Beim selben Modul bleibt es stehen, dort kann es ein zweites, ausgefallenes Gerät sein.
     *
     * @param int|null $replaced Anzahl der weggelassenen alten Einbindungen
     * @return array<int, array{id:int, level:?int, low:bool, silent:int}> silent = Zeitpunkt der letzten Meldung, wenn sie zu lange her ist, sonst 0
     */
    public static function batteries(array $s, ?int &$replaced = null): array
    {
        $replaced = 0;
        $out = [];
        foreach ($s['instances'] as $id => $i) {
            if (empty($i['battery']) || !empty($s['objects'][$id]['outOfScope']) || preg_match(self::NO_BATTERY, $i['moduleName'])) {
                continue;
            }
            $level = $i['battery']['level'] ?? null;
            $time = (int) ($i['battery']['time'] ?? 0);
            $silent = $time > 0 && $s['meta']['created'] - $time > self::SILENT_DAYS * 86400 ? $time : 0;
            $out[] = ['id' => $id, 'level' => $level, 'low' => !empty($i['battery']['low']) || ($level !== null && $level <= self::LOW_LEVEL), 'silent' => $silent];
        }
        $name = fn (array $b) => mb_strtolower(ADOK_Rooms::clean($s['objects'][$b['id']]['name']));
        $alive = [];
        foreach ($out as $b) {
            if (!$b['silent']) {
                $alive[$name($b)][$s['instances'][$b['id']]['moduleName']] = true;
            }
        }
        $out = array_filter($out, function ($b) use ($s, $name, $alive, &$replaced) {
            if (!$b['silent']) {
                return true;
            }
            if ($name($b) !== '' && array_diff_key($alive[$name($b)] ?? [], [$s['instances'][$b['id']]['moduleName'] => true])) {
                $replaced++;
                return false;
            }
            return !preg_match(self::DEMO, $name($b));
        });
        usort($out, fn ($a, $b) => [$a['silent'] > 0, !$a['low'], $a['level'] ?? 101, mb_strtolower($s['objects'][$a['id']]['name'])] <=> [$b['silent'] > 0, !$b['low'], $b['level'] ?? 101, mb_strtolower($s['objects'][$b['id']]['name'])]);
        return $out;
    }

    /** Schaltzeiten eines Wochenplans, z. B. „Mo–Fr: 06:00 Ein, 22:00 Aus“. Leer, wenn keine hinterlegt sind. $busy: ein Tag hat zu viele Schaltpunkte zum Aufzählen. */
    public static function schedule(array $e, ?bool &$busy = null): string
    {
        $busy = false;
        $parts = [];
        foreach ($e['schedule'] ?? [] as $g) {
            $points = [];
            $last = null;
            foreach ($g['points'] as [$time, $action]) {
                if ($action !== $last) {
                    $points[] = trim($time . ' ' . $action);
                }
                $last = $action;
            }
            if ($points) {
                $busy = $busy || count($points) > 6;
                $parts[] = self::days((int) $g['days']) . ': ' . (count($points) > 6 ? ADOK_Text::t('changes several times a day') : implode(', ', $points));
            }
        }
        return implode('; ', $parts);
    }

    /** Bitmaske der Wochentage, Bit 0 = Montag. */
    private static function days(int $mask): string
    {
        if (($mask & 127) === 127) {
            return ADOK_Text::t('Daily');
        }
        $names = array_map(['ADOK_Text', 't'], self::WEEKDAYS);
        $out = [];
        for ($d = 0; $d < 7; $d++) {
            if (!($mask >> $d & 1)) {
                continue;
            }
            $end = $d;
            while ($end < 6 && ($mask >> ($end + 1) & 1)) {
                $end++;
            }
            $out[] = $end - $d >= 2 ? $names[$d] . '–' . $names[$end] : implode(', ', array_slice($names, $d, $end - $d + 1));
            $d = $end;
        }
        return implode(', ', $out);
    }
}
