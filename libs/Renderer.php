<?php

declare(strict_types=1);

/**
 * Erzeugt eigenständige HTML-Dokumente (CSS und Logo eingebettet) mit Druck-CSS für A4.
 * Reines PHP. Jede Ausgabe läuft durch h().
 */
class ADOK_Renderer
{
    private array $s;
    private array $b;
    private array $usedBy;

    /**
     * @param array $snapshot Snapshot aus ADOK_Collector
     * @param array $branding company, address, contact, logo (data-URI), plant, location, operator, notes
     */
    public function __construct(array $snapshot, array $branding = [])
    {
        $this->s = $snapshot;
        $this->b = $branding + ['company' => '', 'address' => '', 'contact' => '', 'logo' => '', 'plant' => '', 'location' => '', 'operator' => '', 'notes' => ''];
        $this->usedBy = ADOK_Analyzer::usedBy($snapshot);
    }

    /** Logo-Rohdaten in data-URI wandeln. Nur PNG/JPEG/GIF (kein SVG wegen eingebettetem Skript). */
    public static function logoDataUri(string $binary): string
    {
        if (strncmp($binary, "\x89PNG", 4) === 0) {
            $mime = 'image/png';
        } elseif (strncmp($binary, "\xFF\xD8\xFF", 3) === 0) {
            $mime = 'image/jpeg';
        } elseif (strncmp($binary, 'GIF8', 4) === 0) {
            $mime = 'image/gif';
        } else {
            return '';
        }
        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    // ---------------------------------------------------------------- Technik

    public function renderTechnik(bool $withVariables = true): string
    {
        $s = $this->s;
        $sec = [];
        $sec[] = ['System', $this->tSystem()];
        $sec[] = ['Auffälligkeiten', $this->tFindings()];
        $sec[] = ['Schnittstellen und Gateways', $this->tGateways()];
        $sec[] = ['Geräte', $this->tInstances([3])];
        $sec[] = ['Weitere Instanzen', $this->tInstances([0, 4, 5, 6])];
        if ($withVariables) {
            $sec[] = ['Variablen', $this->tVariables()];
        }
        $sec[] = ['Ereignisse', $this->tEvents()];
        $sec[] = ['Skripte', $this->tScripts()];
        $sec[] = ['Abhängigkeiten', $this->tDependencies()];
        $sec[] = ['Archiv', $this->tArchive()];
        $sec[] = ['Installierte Module', $this->tLibraries()];
        $sec[] = ['Objektbaum', $this->tTree()];
        $sec[] = ['Filterprotokoll', $this->tFilterLog()];
        return $this->page('Technische Anlagendokumentation', 'Technik-Doku', $sec, 'Vertraulich – für Installateur und Fachpersonal');
    }

    private function tSystem(): string
    {
        $s = $this->s;
        $counts = array_count_values(array_column($s['objects'], 'type'));
        $rows = [
            ['Symcon-Version', $s['system']['kernelVersion']],
            ['Plattform', $s['system']['platform']],
            ['Stand der Doku', $this->dt($s['meta']['created'])],
            ['Umfang', $s['meta']['root'] > 0 ? 'ab „' . $s['meta']['rootName'] . '“ #' . $s['meta']['root'] : 'gesamte Installation'],
        ];
        foreach (ADOK_Analyzer::OBJECT_TYPES as $t => $label) {
            $rows[] = [$label . ' (Anzahl)', (string) ($counts[$t] ?? 0)];
        }
        $rows[] = ['Geloggte Variablen', (string) count($s['archive']['variables'])];
        $h = '<table class="kv">';
        foreach ($rows as $r) {
            $h .= '<tr><th>' . $this->h($r[0]) . '</th><td>' . $this->h($r[1]) . '</td></tr>';
        }
        return $h . '</table>';
    }

    private function tFindings(): string
    {
        $f = ADOK_Analyzer::findings($this->s);
        if (!$f) {
            return '<p>Keine Auffälligkeiten gefunden.</p>';
        }
        $rows = [];
        foreach ($f as $x) {
            $rows[] = ['<span class="lvl ' . ($x['level'] === 'Fehler' ? 'err' : 'note') . '">' . $this->h($x['level']) . '</span>', $this->ref($x['id'], true), $this->h($x['text'])];
        }
        return $this->table(['Stufe', 'Objekt', 'Befund'], $rows);
    }

    private function tGateways(): string
    {
        $s = $this->s;
        $ids = array_keys(array_filter($s['instances'], fn ($i) => in_array($i['moduleType'], [1, 2], true)));
        if (!$ids) {
            return '<p>Keine I/O- oder Splitter-Instanzen vorhanden.</p>';
        }
        usort($ids, fn ($a, $b) => [$s['instances'][$a]['moduleType'], $this->name($a)] <=> [$s['instances'][$b]['moduleType'], $this->name($b)]);
        $rows = [];
        foreach ($ids as $id) {
            $i = $s['instances'][$id];
            $children = array_map(fn ($c) => $this->ref($c), ADOK_Analyzer::childrenOf($s, $id));
            $rows[] = [
                $this->ref($id),
                $this->h(ADOK_Analyzer::MODULE_TYPES[$i['moduleType']] ?? '') . '<br><span class="sub">' . $this->h($i['moduleName']) . '</span>',
                $this->h($i['address']),
                $i['connectionId'] ? $this->ref($i['connectionId']) : '–',
                $this->status($i['status']),
                $children ? implode('<br>', $children) : '–',
            ];
        }
        $h = $this->table(['Instanz', 'Typ / Modul', 'Adresse', 'Übergeordnet', 'Status', 'Angeschlossen'], $rows);
        foreach ($ids as $id) {
            $h .= $this->configBlock($id);
        }
        return $h;
    }

    private function tInstances(array $types): string
    {
        $s = $this->s;
        $ids = array_keys(array_filter($s['instances'], fn ($i) => in_array($i['moduleType'], $types, true)));
        if (!$ids) {
            return '<p>Keine Einträge.</p>';
        }
        usort($ids, fn ($a, $b) => strcasecmp($s['objects'][$a]['location'], $s['objects'][$b]['location']));
        $rows = [];
        foreach ($ids as $id) {
            $i = $s['instances'][$id];
            $chain = array_map(fn ($c) => $this->ref($c), ADOK_Analyzer::chain($s, $id));
            $rows[] = [
                $this->ref($id) . '<br><span class="sub">' . $this->h($this->parentPath($id)) . '</span>',
                $this->h($i['moduleName']) . '<br><span class="sub">' . $this->h(ADOK_Analyzer::MODULE_TYPES[$i['moduleType']] ?? '') . ' ' . $this->h($i['moduleId']) . '</span>',
                $chain ? implode(' → ', $chain) : '–',
                $this->h($i['address']),
                $this->status($i['status']),
            ];
        }
        $h = $this->table(['Instanz / Ort', 'Modul', 'Verbindung', 'Adresse', 'Status'], $rows);
        foreach ($ids as $id) {
            $h .= $this->configBlock($id);
        }
        return $h;
    }

    private function configBlock(int $id): string
    {
        $cfg = $this->s['instances'][$id]['config'];
        $note = $this->s['instances'][$id]['configNote'] ?? '';
        if ($note !== '') {
            return '<div class="cfg"><div class="cfgh">Konfiguration ' . $this->ref($id) . '</div><p class="hint">Weggelassen: ' . $this->h($note) . '</p></div>';
        }
        if (!$cfg) {
            return '';
        }
        $h = '<div class="cfg"><div class="cfgh">Konfiguration ' . $this->ref($id) . '</div><table class="kv small">';
        foreach ($cfg as $k => $v) {
            $h .= '<tr><th>' . $this->h((string) $k) . '</th><td>' . $this->value($v) . '</td></tr>';
        }
        return $h . '</table></div>';
    }

    private function value($v): string
    {
        if (is_bool($v)) {
            return $v ? 'ja' : 'nein';
        }
        if (is_array($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $v = (string) $v;
        if ($v === ADOK_SecretFilter::MASK) {
            return '<span class="mask">' . $this->h($v) . '</span>';
        }
        $h = $this->h($v);
        return str_replace($this->h(ADOK_SecretFilter::MASK), '<span class="mask">' . $this->h(ADOK_SecretFilter::MASK) . '</span>', $h);
    }

    private function tVariables(): string
    {
        $s = $this->s;
        $ids = array_keys($s['variables']);
        usort($ids, fn ($a, $b) => strcasecmp($s['objects'][$a]['location'], $s['objects'][$b]['location']));
        $rows = [];
        foreach ($ids as $id) {
            $v = $s['variables'][$id];
            $action = $v['customAction'] > 0 ? $this->ref($v['customAction']) : ($v['action'] > 0 ? $this->ref($v['action']) : '–');
            $rows[] = [
                $this->ref($id) . '<br><span class="sub">' . $this->h($this->parentPath($id)) . '</span>',
                $this->h(ADOK_Analyzer::VARIABLE_TYPES[$v['type']] ?? '?'),
                $this->h($v['customProfile'] !== '' ? $v['customProfile'] . ' (eigenes)' : $v['profile']),
                $action,
                $v['logged'] ? 'ja' : '–',
                (string) count($this->usedBy[$id] ?? []),
            ];
        }
        return $rows ? $this->table(['Variable / Ort', 'Typ', 'Profil', 'Aktion', 'Archiv', 'Verwendungen'], $rows) : '<p>Keine Variablen.</p>';
    }

    private function tEvents(): string
    {
        $s = $this->s;
        $rows = [];
        foreach ($s['events'] as $id => $e) {
            $desc = ADOK_Analyzer::describeEvent($e, fn ($x) => $this->nameId($x));
            if ($e['hasConditions']) {
                $desc .= ' (mit Bedingungen)';
            }
            $target = ADOK_Analyzer::eventTarget($s, $id);
            $rows[] = [
                $this->ref($id),
                $this->h(ADOK_Analyzer::EVENT_TYPES[$e['type']] ?? '?'),
                $this->h($desc),
                ($target > 0 ? $this->ref($target, true) : '–') . ($e['actionId'] !== '' ? '<br><span class="sub">' . $this->h($e['actionId']) . '</span>' : '') . ($e['hasInlineCode'] ? '<br><span class="sub">eigener PHP-Code</span>' : ''),
                $e['active'] ? 'ja' : '<span class="lvl note">nein</span>',
                $this->dt($e['lastRun']) . '<br>' . $this->dt($e['nextRun']),
            ];
        }
        return $rows ? $this->table(['Ereignis', 'Typ', 'Auslöser', 'Ziel / Aktion', 'Aktiv', 'Letzter / nächster Lauf'], $rows) : '<p>Keine Ereignisse.</p>';
    }

    private function tScripts(): string
    {
        $s = $this->s;
        $rows = [];
        foreach ($s['scripts'] as $id => $sc) {
            $refs = array_map(fn ($r) => $this->ref($r), $sc['refs']);
            $rows[] = [
                $this->ref($id) . '<br><span class="sub">' . $this->h($this->parentPath($id)) . '</span>',
                $this->h($sc['file']),
                (string) $sc['lines'],
                $sc['broken'] ? '<span class="lvl err">defekt</span>' : 'ok',
                $this->dt($sc['executed']),
                $refs ? implode(', ', $refs) : '–',
            ];
        }
        $note = '<p class="hint">Skriptinhalte werden nicht ausgegeben. „Verwendet“ beruht auf einer Textsuche nach Objekt-IDs im Quelltext: Fehltreffer sind möglich, zur Laufzeit berechnete IDs fehlen.</p>';
        return $rows ? $note . $this->table(['Skript / Ort', 'Datei', 'Zeilen', 'Status', 'Letzter Lauf', 'Verwendet'], $rows) : '<p>Keine Skripte.</p>';
    }

    private function tDependencies(): string
    {
        $rows = [];
        foreach ($this->usedBy as $target => $uses) {
            if (!isset($this->s['objects'][$target])) {
                continue;
            }
            $list = [];
            foreach ($uses as $u) {
                $list[] = $this->ref($u['by'], true) . ' <span class="sub">' . $this->h($u['how']) . '</span>';
            }
            $rows[] = [$this->ref($target, true) . '<br><span class="sub">' . $this->h($this->parentPath($target)) . '</span>', implode('<br>', $list)];
        }
        return $rows ? $this->table(['Objekt', 'Wird verwendet von'], $rows) : '<p>Keine Abhängigkeiten gefunden.</p>';
    }

    private function tArchive(): string
    {
        $s = $this->s;
        $rows = [];
        foreach ($s['archive']['variables'] as $vid => $a) {
            $rows[] = [
                $this->ref($vid) . '<br><span class="sub">' . $this->h($this->parentPath($vid)) . '</span>',
                $this->h(ADOK_Analyzer::AGGREGATION[$a['aggregationType']] ?? (string) $a['aggregationType']),
                $a['visible'] ? 'ja' : 'nein',
                $this->d($a['firstTime']) . ' – ' . $this->d($a['lastTime']),
                $a['recordCount'] > 0 ? number_format($a['recordCount'], 0, ',', '.') : '–',
            ];
        }
        $head = $s['archive']['instanceId'] ? '<p>Archive Control: #' . (int) $s['archive']['instanceId'] . '</p>' : '';
        return $rows ? $head . $this->table(['Variable / Ort', 'Aggregation', 'In Visualisierung', 'Zeitraum', 'Datensätze'], $rows) : '<p>Keine geloggten Variablen.</p>';
    }

    private function tLibraries(): string
    {
        $rows = [];
        foreach ($this->s['libraries'] as $l) {
            $mods = [];
            foreach ($l['modules'] as $m) {
                $mods[] = $this->h($m['name']) . ' <span class="sub">' . $this->h(ADOK_Analyzer::MODULE_TYPES[$m['type']] ?? '') . ', ' . (int) $m['instances'] . ' Inst.</span>';
            }
            $rows[] = [
                '<b>' . $this->h($l['name']) . '</b><br><span class="sub">' . $this->h($l['id']) . '</span>',
                $this->h($l['author']),
                $this->h($l['version']) . ($l['build'] ? ' <span class="sub">Build ' . (int) $l['build'] . '</span>' : ''),
                $this->d($l['date']),
                $this->h($l['url']),
                implode('<br>', $mods),
            ];
        }
        return $rows ? $this->table(['Bibliothek', 'Autor', 'Version', 'Datum', 'URL', 'Module'], $rows) : '<p>Keine Bibliotheken ermittelt.</p>';
    }

    private function tTree(): string
    {
        $children = [];
        foreach ($this->s['objects'] as $id => $o) {
            if ($id !== 0 && empty($o['outOfScope'])) {
                $children[$o['parent']][] = $id;
            }
        }
        foreach ($children as &$c) {
            usort($c, fn ($a, $b) => [$this->s['objects'][$a]['position'], $this->s['objects'][$a]['name']] <=> [$this->s['objects'][$b]['position'], $this->s['objects'][$b]['name']]);
        }
        unset($c);
        $root = (int) $this->s['meta']['root'];
        $start = $root > 0 ? (int) ($this->s['objects'][$root]['parent'] ?? 0) : 0;
        if ($root > 0) {
            $children[$start] = [$root];
        }
        $render = function (int $id) use (&$render, $children): string {
            if (empty($children[$id])) {
                return '';
            }
            $h = '<ul>';
            foreach ($children[$id] as $c) {
                $o = $this->s['objects'][$c];
                $h .= '<li><span class="ot t' . $o['type'] . '">' . $this->h(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? '') . '</span> ' . $this->ref($c) . $render($c) . '</li>';
            }
            return $h . '</ul>';
        };
        return '<div class="tree">' . $render($start) . '</div>';
    }

    private function tFilterLog(): string
    {
        $h = '<p>Zugangsdaten werden beim Auslesen entfernt und sind in dieser Dokumentation nicht enthalten. Treffer je Regel:</p>';
        $rows = [];
        foreach ($this->s['filterLog'] as $rule => $n) {
            $rows[] = [$this->h($rule), (string) $n];
        }
        $h .= $rows ? $this->table(['Regel', 'Gefilterte Felder'], $rows) : '<p>Keine Treffer.</p>';
        return $h . '<p class="hint">Der Filter erkennt Geheimnisse an Formularfeldtyp, Feldname und Wertmuster. Ein Geheimnis in einem unauffällig benannten Feld mit kurzem Wert kann durchrutschen. Vor Weitergabe an Dritte bitte die Konfigurationsblöcke durchsehen.</p>';
    }

    // -------------------------------------------------------------- Betreiber

    public function renderBetreiber(): string
    {
        $sec = [];
        foreach ($this->betreiberSections() as [$head, $blocks]) {
            $sec[] = [$head, implode('', array_map(fn ($b) => $this->blockHtml($b), $blocks))];
        }
        return $this->page('Anlagendokumentation', 'Betreiber-Doku', $sec, '');
    }

    /** Gleicher Inhalt wie renderBetreiber() als PDF. $logoOk ist false, wenn das Logo nicht übernommen werden konnte. */
    public function renderBetreiberPdf(?bool &$logoOk = null): string
    {
        $b = $this->b;
        $created = $this->d($this->s['meta']['created']);
        $pdf = new ADOK_Pdf(
            'Anlagendokumentation' . ($b['plant'] !== '' ? ' – ' . $b['plant'] : ''),
            ($b['plant'] !== '' ? $b['plant'] . ' · ' : '') . 'Betreiber-Doku · ' . $created,
            (int) $this->s['meta']['created']
        );
        $logo = preg_match('#^data:image/\w+;base64,#', $b['logo'], $m) ? (string) base64_decode(substr($b['logo'], strlen($m[0]))) : '';
        $logoOk = $pdf->brand($logo, $b['company'], trim($b['address'] . "\n" . $b['contact']));
        $pdf->title('Anlagendokumentation');
        $meta = [['Anlage', $b['plant']], ['Standort', $b['location']], ['Betreiber', $b['operator']], ['Erstellt am', $created]];
        $pdf->keyValues(array_values(array_filter($meta, fn ($r) => trim((string) $r[1]) !== '')));
        foreach ($this->betreiberSections() as $n => [$head, $blocks]) {
            $pdf->heading(($n + 1) . '  ' . $head);
            foreach ($blocks as $x) {
                switch ($x['t']) {
                    case 'p': $pdf->paragraph($x['text']); break;
                    case 'h': $pdf->heading($x['text'], 3); break;
                    case 'kv': $pdf->keyValues($x['rows']); break;
                    case 'table': $pdf->table($x['head'], $x['rows'], $x['w']); break;
                }
            }
        }
        return $pdf->output();
    }

    private function blockHtml(array $x): string
    {
        switch ($x['t']) {
            case 'p': return '<p>' . nl2br($this->h($x['text'])) . '</p>';
            case 'h': return '<h3>' . $this->h($x['text']) . '</h3>';
            case 'kv':
                return '<table class="kv">' . implode('', array_map(fn ($r) => '<tr><th>' . $this->h($r[0]) . '</th><td>' . $this->h($r[1]) . '</td></tr>', $x['rows'])) . '</table>';
            case 'table':
                $cell = fn ($c) => is_array($c) ? '<span class="lvl err">' . $this->h($c['text']) . '</span>' : $this->h($c);
                return $this->table($x['head'], array_map(fn ($r) => array_map($cell, $r), $x['rows']));
        }
        return '';
    }

    /**
     * Inhalt der Betreiber-Doku ohne Formatierung, gemeinsam für HTML und PDF.
     * Blöcke: p = Absatz, h = Zwischenüberschrift, kv = Übersicht, table = Tabelle (w = Spaltenanteile im PDF).
     *
     * @return array<int, array{0:string, 1:array}>
     */
    private function betreiberSections(): array
    {
        $s = $this->s;
        $devices = array_filter($s['instances'], fn ($i) => $i['moduleType'] === 3);
        $devices = array_intersect_key($devices, array_filter($s['objects'], fn ($o) => empty($o['outOfScope'])));
        $activeEvents = array_filter($s['events'], fn ($e) => $e['active']);

        $intro = [
            ['t' => 'p', 'text' => 'Diese Übersicht beschreibt, welche Geräte in Ihre Anlage eingebunden sind, was automatisch abläuft und welche Werte aufgezeichnet werden.'],
            ['t' => 'kv', 'rows' => [
                ['Eingebundene Geräte', (string) count($devices)],
                ['Aktive Automatiken', (string) count($activeEvents)],
                ['Aufgezeichnete Werte', (string) count($s['archive']['variables'])],
                ['Stand', $this->d($s['meta']['created'])],
            ]],
        ];

        // Geräte nach Ort
        $groups = [];
        foreach ($devices as $id => $i) {
            $groups[$this->parentPath($id, ' › ') ?: 'Allgemein'][] = $id;
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $dev = [];
        foreach ($groups as $place => $ids) {
            usort($ids, fn ($a, $b) => strcasecmp($this->name($a), $this->name($b)));
            $rows = [];
            foreach ($ids as $id) {
                $i = $s['instances'][$id];
                $rows[] = [$this->name($id), $i['moduleName'], $this->plainStatus($i['status'])];
            }
            $dev[] = ['t' => 'h', 'text' => (string) $place];
            $dev[] = ['t' => 'table', 'head' => ['Gerät', 'Art', 'Zustand'], 'rows' => $rows, 'w' => [40, 32, 28]];
        }

        $auto = [];
        foreach ($activeEvents as $id => $e) {
            $target = ADOK_Analyzer::eventTarget($s, $id);
            $auto[] = [
                $this->name($id),
                ADOK_Analyzer::describeEvent($e, fn ($x) => '„' . $this->longName($x) . '“'),
                $target > 0 && isset($s['objects'][$target]) ? $this->longName($target) : '–',
            ];
        }

        $rec = [];
        foreach ($s['archive']['variables'] as $vid => $a) {
            $rec[] = [
                $this->longName($vid),
                $a['aggregationType'] === 1 ? 'Zählerstand' : 'Messwert',
                $a['firstTime'] > 0 ? 'seit ' . $this->d($a['firstTime']) : '–',
            ];
        }
        usort($rec, fn ($a, $b) => strcasecmp($a[0], $b[0]));

        $table = fn (array $head, array $rows, array $w, string $empty) => $rows
            ? [['t' => 'table', 'head' => $head, 'rows' => $rows, 'w' => $w]] : [['t' => 'p', 'text' => $empty]];
        $sec = [
            ['Ihre Anlage in Kürze', $intro],
            ['Geräte', $dev ?: [['t' => 'p', 'text' => 'Keine Geräte eingebunden.']]],
            ['Automatiken', $table(['Automatik', 'Wann', 'Betrifft'], $auto, [28, 42, 30], 'Es sind keine Automatiken aktiv.')],
            ['Aufgezeichnete Werte', $table(['Wert', 'Art', 'Aufzeichnung'], $rec, [62, 18, 20], 'Es werden keine Werte aufgezeichnet.')],
        ];
        if (trim($this->b['notes']) !== '') {
            $sec[] = ['Hinweise Ihres Installateurs', [['t' => 'p', 'text' => $this->b['notes']]]];
        }
        $contact = trim($this->b['company'] . "\n" . $this->b['address'] . "\n" . $this->b['contact']);
        if ($contact !== '') {
            $sec[] = ['Ansprechpartner', [['t' => 'p', 'text' => 'Bei Fragen oder Störungen:'], ['t' => 'p', 'text' => $contact]]];
        }
        return $sec;
    }

    /** @return string|array{text:string, err:bool} */
    private function plainStatus(int $status)
    {
        if ($status === 102) {
            return 'in Betrieb';
        }
        if ($status === 104) {
            return 'abgeschaltet';
        }
        if ($status >= 200) {
            return ['text' => 'Störung – bitte Installateur informieren', 'err' => true];
        }
        return 'wird eingerichtet';
    }

    // ------------------------------------------------------------ Vergleich

    /** @param array $diff Ergebnis aus ADOK_Differ::diff() */
    public function renderDiff(array $diff): string
    {
        $sum = '<table class="kv"><tr><th>Übergabestand</th><td>' . $this->h($this->dt($diff['oldCreated'])) . '</td></tr>'
            . '<tr><th>Aktueller Stand</th><td>' . $this->h($this->dt($diff['newCreated'])) . '</td></tr>'
            . '<tr><th>Neu</th><td>' . count($diff['added']) . '</td></tr>'
            . '<tr><th>Entfernt</th><td>' . count($diff['removed']) . '</td></tr>'
            . '<tr><th>Geändert</th><td>' . count($diff['changed']) . '</td></tr>'
            . '<tr><th>Module geändert</th><td>' . count($diff['libraries']) . '</td></tr></table>';
        if (!$diff['added'] && !$diff['removed'] && !$diff['changed'] && !$diff['libraries']) {
            $sum .= '<p><b>Keine Änderungen seit dem Übergabestand.</b></p>';
        }
        $objRows = function (array $list): array {
            $rows = [];
            foreach ($list as $o) {
                $rows[] = [$this->h($o['name']) . ' <span class="id">#' . (int) $o['id'] . '</span>', $this->h(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? ''), $this->h($o['location'])];
            }
            return $rows;
        };
        $chRows = [];
        foreach ($diff['changed'] as $c) {
            $lines = [];
            foreach ($c['changes'] as $ch) {
                $lines[] = '<b>' . $this->h($ch['field']) . ':</b> ' . $this->value($ch['old']) . ' → ' . $this->value($ch['new']);
            }
            $chRows[] = [$this->h($c['name']) . ' <span class="id">#' . (int) $c['id'] . '</span><br><span class="sub">' . $this->h(ADOK_Analyzer::OBJECT_TYPES[$c['type']] ?? '') . '</span>', implode('<br>', $lines)];
        }
        $libRows = [];
        foreach ($diff['libraries'] as $l) {
            $libRows[] = [$this->h($l['name']), $this->h($l['old']), $this->h($l['new'])];
        }
        $sec = [
            ['Zusammenfassung', $sum],
            ['Geänderte Objekte', $chRows ? $this->table(['Objekt', 'Änderung'], $chRows) : '<p>Keine.</p>'],
            ['Neue Objekte', $diff['added'] ? $this->table(['Objekt', 'Typ', 'Ort'], $objRows($diff['added'])) : '<p>Keine.</p>'],
            ['Entfernte Objekte', $diff['removed'] ? $this->table(['Objekt', 'Typ', 'Ort'], $objRows($diff['removed'])) : '<p>Keine.</p>'],
            ['Module', $libRows ? $this->table(['Bibliothek', 'Übergabestand', 'Aktuell'], $libRows) : '<p>Keine Änderungen.</p>'],
        ];
        $sec[] = ['Hinweis', '<p class="hint">Geänderte Zugangsdaten sind nicht erkennbar, weil sie nicht gespeichert werden. Skriptänderungen werden über eine Prüfsumme erkannt, der Inhalt wird nicht verglichen.</p>'];
        return $this->page('Änderungsbericht', 'Änderungen seit Übergabe', $sec, 'Vertraulich – für Installateur und Fachpersonal');
    }

    // --------------------------------------------------------------- Helfer

    private function page(string $title, string $short, array $sections, string $classification): string
    {
        $b = $this->b;
        $created = $this->d($this->s['meta']['created']);
        $toc = '';
        $body = '';
        foreach ($sections as $n => [$head, $html]) {
            $no = $n + 1;
            $toc .= '<li><a href="#s' . $no . '">' . $this->h($head) . '</a></li>';
            $body .= '<section id="s' . $no . '"><h2>' . $no . '&nbsp; ' . $this->h($head) . '</h2>' . $html . '</section>';
        }
        $meta = [];
        foreach (['Anlage' => $b['plant'], 'Standort' => $b['location'], 'Betreiber' => $b['operator'], 'Erstellt am' => $created] as $k => $v) {
            if (trim((string) $v) !== '') {
                $meta[] = '<tr><th>' . $this->h($k) . '</th><td>' . nl2br($this->h((string) $v)) . '</td></tr>';
            }
        }
        $logo = $b['logo'] !== '' && strncmp($b['logo'], 'data:image/', 11) === 0 ? '<img class="logo" alt="" src="' . $this->h($b['logo']) . '">' : '';
        $company = trim($b['company']) !== '' ? '<div class="company"><b>' . $this->h($b['company']) . '</b><br>' . nl2br($this->h(trim($b['address'] . "\n" . $b['contact']))) . '</div>' : '';
        $footer = trim(($b['plant'] !== '' ? $b['plant'] . ' · ' : '') . $short . ' · ' . $created);

        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex">'
            . '<title>' . $this->h($title . ($b['plant'] !== '' ? ' – ' . $b['plant'] : '')) . '</title>'
            . '<style>' . $this->css($footer) . '</style></head><body>'
            . '<div class="toolbar"><button onclick="window.print()">Drucken / als PDF speichern</button></div>'
            . '<header class="cover"><div class="brand">' . $logo . $company . '</div>'
            . '<h1>' . $this->h($title) . '</h1>'
            . ($classification !== '' ? '<p class="class">' . $this->h($classification) . '</p>' : '')
            . '<table class="kv">' . implode('', $meta) . '</table>'
            . '<nav><h2 class="toch">Inhalt</h2><ol>' . $toc . '</ol></nav></header>'
            . '<main>' . $body . '</main>'
            . '</body></html>';
    }

    private function css(string $footer): string
    {
        // CSS-Zeichenkette: nur unkritische Zeichen, damit weder die Zeichenkette noch <style> verlassen werden kann
        $footerCss = (string) preg_replace('/[^\p{L}\p{N} .,·:\-–\/()]/u', '', $footer);
        return <<<CSS
:root{--ink:#1c2430;--mute:#5d6875;--line:#d5dae0;--soft:#f3f5f7;--accent:#0b5c8a;--err:#b3261e;--note:#8a5a00}
*{box-sizing:border-box}
html{font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:#fff}
body{margin:0 auto;padding:24px;max-width:1100px}
h1{font-size:28px;margin:32px 0 8px}
h2{font-size:18px;margin:32px 0 10px;padding-bottom:4px;border-bottom:2px solid var(--accent)}
h3{font-size:15px;margin:20px 0 6px}
p{margin:6px 0}
a{color:var(--accent);text-decoration:none}
.toolbar{text-align:right}
.toolbar button{font:inherit;padding:6px 12px;border:1px solid var(--line);background:var(--soft);border-radius:4px;cursor:pointer}
.brand{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;min-height:60px}
.logo{max-height:80px;max-width:260px}
.company{text-align:right;color:var(--mute);font-size:13px;margin-left:auto}
.company b{color:var(--ink)}
.class{color:var(--err);font-weight:600;font-size:12px;letter-spacing:.04em;text-transform:uppercase}
nav ol{columns:2;padding-left:20px}
.toch{border:0;margin-bottom:4px}
table{border-collapse:collapse;width:100%;margin:8px 0 14px;font-size:12.5px}
th,td{border:1px solid var(--line);padding:4px 7px;text-align:left;vertical-align:top;overflow-wrap:anywhere}
thead th{background:var(--soft);font-weight:600;overflow-wrap:normal}
table.kv{width:auto;min-width:50%}
table.kv th{background:var(--soft);font-weight:600;white-space:nowrap;width:1%}
table.small{font-size:11.5px;min-width:0;width:100%}
.id{color:var(--mute);font-family:ui-monospace,Consolas,monospace;font-size:.92em;white-space:nowrap}
.sub{color:var(--mute);font-size:.9em}
.lvl{font-weight:600}.err{color:var(--err)}.note{color:var(--note)}
.mask{color:var(--mute);font-style:italic}
.hint{color:var(--mute);font-size:12.5px}
.cfg{margin:6px 0 12px;break-inside:avoid}
.cfgh{font-weight:600;font-size:12.5px;margin-bottom:2px}
.cfg table{margin:0}
.tree ul{list-style:none;margin:0;padding-left:18px;border-left:1px solid var(--line)}
.tree>ul{border:0;padding-left:0}
.tree li{margin:2px 0;font-size:12.5px}
.ot{display:inline-block;min-width:70px;color:var(--mute);font-size:11px}
@page{size:A4;margin:16mm 14mm 18mm;@bottom-left{content:"$footerCss";font:8pt system-ui,Arial,sans-serif;color:#5d6875}@bottom-right{content:"Seite " counter(page) " / " counter(pages);font:8pt system-ui,Arial,sans-serif;color:#5d6875}}
@media print{
html{font-size:10pt}
body{padding:0;max-width:none}
.toolbar{display:none}
.cover{break-after:page}
h2{break-after:avoid}h3{break-after:avoid}
thead{display:table-header-group}
tr{break-inside:avoid}
table{font-size:8.5pt}
table.small{font-size:8pt}
a{color:inherit}
}
CSS;
    }

    private function table(array $head, array $rows): string
    {
        $h = '<table><thead><tr>';
        foreach ($head as $c) {
            $h .= '<th>' . $this->h($c) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr><td>' . implode('</td><td>', $r) . '</td></tr>'; // Zellen sind bereits escaped
        }
        return $h . '</tbody></table>';
    }

    private function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function name(int $id): string
    {
        return (string) ($this->s['objects'][$id]['name'] ?? ('Objekt ' . $id));
    }

    /** „Elternname – Name“ für Variablen, sonst Name. Ohne ID. */
    private function longName(int $id): string
    {
        if (!isset($this->s['objects'][$id])) {
            return 'nicht mehr vorhandenes Objekt';
        }
        $o = $this->s['objects'][$id];
        $p = $o['parent'];
        if ($o['type'] === 2 && $p > 0 && isset($this->s['objects'][$p])) {
            return $this->s['objects'][$p]['name'] . ' – ' . $o['name'];
        }
        return $o['name'];
    }

    private function nameId(int $id): string
    {
        return isset($this->s['objects'][$id]) ? '„' . $this->longName($id) . '“ #' . $id : '#' . $id . ' (nicht vorhanden)';
    }

    /** Name mit ID als HTML. $withType setzt den Objekttyp davor. */
    private function ref(int $id, bool $withType = false): string
    {
        if (!isset($this->s['objects'][$id])) {
            return '<span class="id">#' . $id . '</span> <span class="sub">(nicht im Umfang)</span>';
        }
        $o = $this->s['objects'][$id];
        $type = $withType ? '<span class="sub">' . $this->h(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? '') . '</span> ' : '';
        return $type . $this->h($o['name']) . ' <span class="id">#' . $id . '</span>';
    }

    private function parentPath(int $id, string $sep = ' \\ '): string
    {
        $parts = [];
        $cur = (int) ($this->s['objects'][$id]['parent'] ?? 0);
        $guard = 0;
        while ($cur > 0 && isset($this->s['objects'][$cur]) && $guard++ < 50) {
            array_unshift($parts, $this->s['objects'][$cur]['name']);
            $cur = (int) $this->s['objects'][$cur]['parent'];
        }
        return implode($sep, $parts);
    }

    private function status(int $status): string
    {
        $t = $this->h(ADOK_Analyzer::statusText($status));
        return $status >= 200 ? '<span class="lvl err">' . $t . '</span>' : ($status === 102 ? $t : '<span class="lvl note">' . $t . '</span>');
    }

    private function dt(int $ts): string
    {
        return $ts > 0 ? date('d.m.Y H:i', $ts) : '–';
    }

    private function d(int $ts): string
    {
        return $ts > 0 ? date('d.m.Y', $ts) : '–';
    }
}
