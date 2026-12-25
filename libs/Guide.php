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

    /** Bedeutung reiner Anzeigen nach Namen, der erste Treffer gilt */
    private const READ = [
        '/sabotage/iu'                 => 'meldet, wenn das Gehäuse geöffnet wird',
        '/bewegung|motion/iu'          => 'meldet Bewegung',
        '/anwesenheit|präsenz/iu'      => 'zeigt, ob jemand da ist',
        '/helligkeit/iu'               => 'misst die Helligkeit',
        '/feuchte|feuchtigkeit/iu'     => 'misst die Feuchtigkeit',
        '/temperatur/iu'               => 'misst die Temperatur',
        '/rauch/iu'                    => 'meldet Rauch',
        '/leckage|wassermelder/iu'     => 'meldet austretendes Wasser',
        '/co2|luftqualit/iu'           => 'misst die Luftqualität',
        '/fenster|tür/iu'              => 'zeigt, ob offen oder geschlossen ist',
        '/batterie/iu'                 => 'zeigt den Zustand der Batterie',
        '/leistung/iu'                 => 'zeigt die aktuelle Leistung',
        '/verbrauch|energie|zähler/iu' => 'zeigt den Verbrauch',
    ];

    /** Zentrale Technik nach Namen von Modul und Instanz, der erste Treffer gilt */
    private const CENTRAL = [
        ['/messung|zähler|smartmeter|3em/iu', 'Zähler', 'misst Strom oder Energie'],
        ['/wechselrichter|inverter/iu', 'Wechselrichter', 'macht den Solarstrom im Haus nutzbar'],
        ['/batteriespeicher|stromspeicher/iu', 'Stromspeicher', 'speichert Strom für später'],
        ['/wärmepumpe|heishamon|\bwphub/iu', 'Wärmepumpe', 'erzeugt Wärme für das Haus'],
        ['/wallbox|charger|\bgo-?e\b/iu', 'Wallbox', 'lädt das Elektroauto'],
        ['/klima(anlage|gerät)|midea/iu', 'Klimaanlage', 'klimatisiert Räume'],
        ['/lüftungs(anlage|gerät)/iu', 'Lüftung', 'sorgt für frische Luft'],
        ['/wetterstation/iu', 'Wetterstation', 'misst das Wetter am Haus'],
    ];
    private const NOT_CENTRAL = '/airplay|abrechnung|fahrtenbuch|kachel|tile$|gauge|monitor|demo|suche|discovery|virtual/iu';

    /** Was ein Eintrag aus ADOK_Rooms bedeutet. */
    public static function meaning(array $s, array $item): string
    {
        $id = $item['target'];
        $type = $s['objects'][$id]['type'];
        if ($type === 3) {
            return 'startet einen Ablauf';
        }
        if ($type === 5) {
            return 'zeigt das Kamerabild';
        }
        if ($type === 1) {
            $names = array_values(array_unique(array_filter($item['controls'] ?? [])));
            $switch = !empty($item['switch']);
            if ($switch && !$names) {
                return 'ein- und ausschalten';
            }
            if ($names) {
                $more = count($names) - 6;
                return ($switch ? 'ein- und ausschalten, ' : '') . 'einstellbar: ' . implode(', ', $more > 1 ? array_slice($names, 0, 6) : $names) . ($more > 1 ? " und $more weitere" : '');
            }
            return self::byName($item['label']) ?: 'zeigt mehrere Werte an';
        }
        $var = $s['variables'][$id]['type'] ?? 0;
        if ($item['control']) {
            return $var === 0 ? 'ein- und ausschalten' : ($var === 3 ? 'Text oder Auswahl ändern' : 'Wert oder Stufe einstellen');
        }
        return self::byName($item['label']) ?: ($var === 0 ? 'zeigt einen Zustand' : ($var === 3 ? 'zeigt einen Text' : 'zeigt einen Wert'));
    }

    private static function byName(string $label): string
    {
        foreach (self::READ as $re => $text) {
            if (preg_match($re, $label)) {
                return $text;
            }
        }
        return '';
    }

    /**
     * Erkannte zentrale Technik für den Fall, dass die Liste in der Instanz leer ist. Nur Geräte mit bekanntem Hersteller.
     *
     * @return array<int, array{id:int, text:string}>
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
                    $out[] = ['id' => $id, 'text' => $kind . ', ' . $what, 'order' => $order === 0 ? 99 : $order];
                    break;
                }
            }
        }
        usort($out, fn ($a, $b) => [$a['order'], mb_strtolower($s['objects'][$a['id']]['name'])] <=> [$b['order'], mb_strtolower($s['objects'][$b['id']]['name'])]);
        return $out;
    }

    /**
     * Geräte mit Batterie zum Wechseln: schwache zuerst, lange stumme zuletzt.
     *
     * @return array<int, array{id:int, level:?int, low:bool, silent:int}> silent = Zeitpunkt der letzten Meldung, wenn sie zu lange her ist, sonst 0
     */
    public static function batteries(array $s): array
    {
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
        usort($out, fn ($a, $b) => [$a['silent'] > 0, !$a['low'], $a['level'] ?? 101, mb_strtolower($s['objects'][$a['id']]['name'])] <=> [$b['silent'] > 0, !$b['low'], $b['level'] ?? 101, mb_strtolower($s['objects'][$b['id']]['name'])]);
        return $out;
    }

    /** Schaltzeiten eines Wochenplans, z. B. „Mo–Fr: 06:00 Ein, 22:00 Aus“. Leer, wenn keine hinterlegt sind. */
    public static function schedule(array $e): string
    {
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
                $parts[] = self::days((int) $g['days']) . ': ' . (count($points) > 6 ? 'wechselt mehrmals am Tag' : implode(', ', $points));
            }
        }
        return implode('; ', $parts);
    }

    /** Bitmaske der Wochentage, Bit 0 = Montag. */
    private static function days(int $mask): string
    {
        if (($mask & 127) === 127) {
            return 'Täglich';
        }
        $names = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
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
