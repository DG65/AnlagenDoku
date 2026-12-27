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
    private array $layout;

    /** Höchstens so viele Einträge je Zelle und Automatiken, damit die Betreiber-Doku kurz bleibt */
    private const MAX_ITEMS = 12;
    private const MAX_AUTOMATIONS = 25;
    private const MAX_FAULTS = 15;
    private const MAX_BATTERIES = 80;
    /** Bis zu so vielen Einträgen steht jeder Raum einzeln mit Erklärungen, darüber je Raum nur eine Zeile */
    private const MAX_DETAILED = 200;

    /**
     * @param array $snapshot Snapshot aus ADOK_Collector
     * @param array $branding company, address, contact, logo (data-URI), plant, location, operator, notes
     * @param array $layout   rooms (aus ADOK_Rooms, null = aus dem Objektbaum ableiten), key ([['id' => Objekt, 'text' => Beschreibung], …]), parts (von Hand, siehe ADOK_Parts), terms (aus ADOK_Terms::rows()), care (aus ADOK_Maintenance::rows()), costs (aus ADOK_Licenses::read()), frozen (time, files mit name und hash)
     */
    public function __construct(array $snapshot, array $branding = [], array $layout = [])
    {
        $this->s = $snapshot;
        $this->b = $branding + ['company' => '', 'address' => '', 'contact' => '', 'logo' => '', 'plant' => '', 'location' => '', 'operator' => '', 'notes' => ''];
        $this->layout = $layout + ['rooms' => null, 'key' => [], 'parts' => [], 'terms' => [], 'care' => [], 'costs' => [], 'frozen' => []];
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
        $sec[] = [ADOK_Text::t('System'), $this->tSystem()];
        $sec[] = [ADOK_Text::t('Findings'), $this->tFindings()];
        $sec[] = [ADOK_Text::t('Interfaces and gateways'), $this->tGateways()];
        $sec[] = [ADOK_Text::t('Devices'), $this->tInstances([3])];
        $sec[] = [ADOK_Text::t('Parts list by manufacturer'), $this->tParts()];
        $sec[] = [ADOK_Text::t('Further instances'), $this->tInstances([0, 4, 5, 6])];
        if ($withVariables) {
            $sec[] = [ADOK_Text::t('Variables'), $this->tVariables()];
        }
        $sec[] = [ADOK_Text::t('Events'), $this->tEvents()];
        $sec[] = [ADOK_Text::t('Scripts'), $this->tScripts()];
        $sec[] = [ADOK_Text::t('Dependencies'), $this->tDependencies()];
        $sec[] = [ADOK_Text::t('Archive'), $this->tArchive()];
        $sec[] = [ADOK_Text::t('Installed modules'), $this->tLibraries()];
        $sec[] = [ADOK_Text::t('Licenses and costs of the modules'), $this->tLicenses()];
        $sec[] = [ADOK_Text::t('Object tree'), $this->tTree()];
        $sec[] = [ADOK_Text::t('Filter log'), $this->tFilterLog()];
        return $this->page(ADOK_Text::t('Technical system documentation'), ADOK_Text::t('Technical manual'), $sec, ADOK_Text::t('Confidential – for installers and qualified personnel'));
    }

    private function tSystem(): string
    {
        $s = $this->s;
        $counts = array_count_values(array_column($s['objects'], 'type'));
        $rows = [
            [ADOK_Text::t('Symcon version'), $s['system']['kernelVersion']],
            [ADOK_Text::t('Platform'), $s['system']['platform']],
            [ADOK_Text::t('Documentation as of'), $this->dt($s['meta']['created'])],
            [ADOK_Text::t('Scope'), $s['meta']['root'] > 0 ? ADOK_Text::t('from “%s” #%d', $s['meta']['rootName'], $s['meta']['root']) : ADOK_Text::t('entire installation')],
        ];
        foreach (ADOK_Analyzer::OBJECT_TYPES as $t => $label) {
            $rows[] = [ADOK_Text::t('%s (count)', ADOK_Text::t($label)), (string) ($counts[$t] ?? 0)];
        }
        $rows[] = [ADOK_Text::t('Logged variables'), (string) count($s['archive']['variables'])];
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
            return '<p>' . ADOK_Text::t('No findings.') . '</p>';
        }
        $rows = [];
        foreach ($f as $x) {
            $rows[] = ['<span class="lvl ' . ($x['level'] === 'Error' ? 'err' : 'note') . '">' . $this->h(ADOK_Text::t($x['level'])) . '</span>', $this->ref($x['id'], true), $this->h($x['text'])];
        }
        return $this->table([ADOK_Text::t('Level'), ADOK_Text::t('Object'), ADOK_Text::t('Finding')], $rows);
    }

    private function tGateways(): string
    {
        $s = $this->s;
        $ids = array_keys(array_filter($s['instances'], fn ($i) => in_array($i['moduleType'], [1, 2], true)));
        if (!$ids) {
            return '<p>' . ADOK_Text::t('No I/O or splitter instances present.') . '</p>';
        }
        usort($ids, fn ($a, $b) => [$s['instances'][$a]['moduleType'], $this->name($a)] <=> [$s['instances'][$b]['moduleType'], $this->name($b)]);
        $rows = [];
        foreach ($ids as $id) {
            $i = $s['instances'][$id];
            $children = array_map(fn ($c) => $this->ref($c), ADOK_Analyzer::childrenOf($s, $id));
            $rows[] = [
                $this->ref($id),
                $this->h(ADOK_Text::t(ADOK_Analyzer::MODULE_TYPES[$i['moduleType']] ?? '')) . '<br><span class="sub">' . $this->h($i['moduleName']) . '</span>',
                $this->h($i['address']),
                $i['connectionId'] ? $this->ref($i['connectionId']) : '–',
                $this->status($i['status'], $i['statusNote'] ?? ''),
                $children ? implode('<br>', $children) : '–',
            ];
        }
        $h = $this->table([ADOK_Text::t('Instance'), ADOK_Text::t('Type / module'), ADOK_Text::t('Address'), ADOK_Text::t('Parent'), ADOK_Text::t('Status'), ADOK_Text::t('Connected')], $rows);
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
            return '<p>' . ADOK_Text::t('No entries.') . '</p>';
        }
        usort($ids, fn ($a, $b) => strcasecmp($s['objects'][$a]['location'], $s['objects'][$b]['location']));
        $rows = [];
        foreach ($ids as $id) {
            $i = $s['instances'][$id];
            $chain = array_map(fn ($c) => $this->ref($c), ADOK_Analyzer::chain($s, $id));
            $rows[] = [
                $this->ref($id) . '<br><span class="sub">' . $this->h($this->parentPath($id)) . '</span>',
                $this->h($i['moduleName']) . '<br><span class="sub">' . $this->h(ADOK_Text::t(ADOK_Analyzer::MODULE_TYPES[$i['moduleType']] ?? '')) . ' ' . $this->h($i['moduleId']) . '</span>',
                $chain ? implode(' → ', $chain) : '–',
                $this->h($i['address']),
                $this->status($i['status'], $i['statusNote'] ?? ''),
            ];
        }
        $h = $this->table([ADOK_Text::t('Instance / location'), ADOK_Text::t(ADOK_Text::t('Modules')), ADOK_Text::t('Connection'), ADOK_Text::t('Address'), ADOK_Text::t('Status')], $rows);
        foreach ($ids as $id) {
            $h .= $this->configBlock($id);
        }
        return $h;
    }

    private function tParts(): string
    {
        $p = ADOK_Parts::build($this->s, $this->layout['parts']);
        $origin = function (array $devices, bool $missing): string {
            $n = count(array_filter(array_column($devices, 'entered')));
            if ($missing) {
                return $n === 0 ? ADOK_Text::t('manufacturer missing') : ADOK_Text::t('model entered, manufacturer missing');
            }
            return $n === 0 ? ADOK_Text::t('recognized') : ($n === count($devices) ? ADOK_Text::t('entered') : ADOK_Text::t('partly entered'));
        };
        $rows = function (array $list, bool $via) use ($origin): array {
            $out = [];
            foreach ($list as $r) {
                $dev = [];
                foreach ($r['devices'] as $d) {
                    $extra = array_filter([$d['serial'] !== '' ? ADOK_Text::t('SN %s', $d['serial']) : '', $d['firmware'] !== '' ? ADOK_Text::t('Firmware %s', $d['firmware']) : '', $d['also'] > 0 ? ADOK_Text::t('plus MQTT entries: %d', $d['also']) : '']);
                    $dev[] = ($d['id'] > 0 ? $this->ref($d['id']) : ADOK_Text::t('entered manually')) . ($extra ? ' <span class="sub">' . $this->h(implode(', ', $extra)) . '</span>' : '');
                }
                $more = count($dev) - 25;
                if ($more > 0) {
                    $dev = array_merge(array_slice($dev, 0, 25), [ADOK_Text::t('and %d more, see chapter “Devices”', $more)]);
                }
                $out[] = array_merge($via ? [$this->h($r['via'] !== '' ? $r['via'] : '–')] : [], [
                    $this->h($r['label']) . ($r['module'] !== '' && $r['module'] !== $r['label'] ? '<br><span class="sub">' . $this->h($r['merged'] > 1 ? ADOK_Text::t('Module %s, %d entries', $r['module'], $r['merged']) : ADOK_Text::t('Module %s', $r['module'])) . '</span>' : ''),
                    (string) $r['count'],
                    implode('<br>', $dev),
                    $this->h($origin($r['devices'], $via)),
                ]);
            }
            return $out;
        };
        $h = '<p class="hint">' . ADOK_Text::t('Instances are counted. A device with several instances appears more than once if no serial number is known. Z-Wave devices count once, their identifier (product type and product number) is given instead of the model. Manufacturer, model and quantity can be corrected in the instance under “Parts list”.') . '</p>';
        $missing = ADOK_Parts::missing($p);
        if ($missing > 0) {
            $most = $p['unknown'];
            usort($most, fn ($a, $b) => $b['count'] <=> $a['count']);
            $top = array_map(fn ($r) => $r['label'] . ' (' . $r['count'] . ')', array_slice($most, 0, 3));
            $h .= '<p class="hint"><strong>' . ADOK_Text::t('Entries without a readable manufacturer: %d.', $missing) . '</strong> ' . ADOK_Text::t('Most of them: %s.', $this->h(implode(', ', $top)))
                . ' ' . ADOK_Text::t('They are listed below under “Manufacturer not readable”. Please add the manufacturer in the instance under “Parts list”, first for devices that need maintenance or would have to be replaced in case of a defect.') . '</p>';
        }
        foreach ($p['vendors'] as $vendor => $list) {
            $h .= '<h3>' . $this->h((string) $vendor) . ' (' . array_sum(array_column($list, 'count')) . ')</h3>' . $this->table([ADOK_Text::t('Device / model'), ADOK_Text::t('Quantity'), ADOK_Text::t('Integrated as'), ADOK_Text::t('Details')], $rows($list, false));
        }
        if (!$p['vendors']) {
            $h .= '<p>' . ADOK_Text::t('No manufacturer information found.') . '</p>';
        }
        if ($p['unknown']) {
            $h .= '<h3>' . ADOK_Text::t('Manufacturer not readable') . '</h3><p>' . ADOK_Text::t('Only the transmission path or the model is known here. MQTT entries with the same topic are combined into one device. With Modbus, several entries often belong to one device.') . '</p>'
                . $this->table([ADOK_Text::t('Transmission'), ADOK_Text::t('Device / model'), ADOK_Text::t('Quantity'), ADOK_Text::t('Integrated as'), ADOK_Text::t('Details')], $rows($p['unknown'], true));
        }
        if ($p['plain']) {
            $names = [];
            foreach ($p['plain'] as $name => $n) {
                $names[] = $this->h((string) $name) . ($n > 1 ? ' (' . $n . ')' : '');
            }
            $h .= '<h3>' . ADOK_Text::t('Without manufacturer information') . '</h3><p>' . ADOK_Text::t('Mostly software functions and tiles: %s.', implode(', ', $names)) . '</p>';
        }
        return $h;
    }

    private function configBlock(int $id): string
    {
        $cfg = $this->s['instances'][$id]['config'];
        $note = $this->s['instances'][$id]['configNote'] ?? '';
        if ($note !== '') {
            return '<div class="cfg"><div class="cfgh">' . ADOK_Text::t('Configuration') . ' ' . $this->ref($id) . '</div><p class="hint">' . $this->h(ADOK_Text::t('Omitted: %s', ADOK_Text::t($note))) . '</p></div>';
        }
        if (!$cfg) {
            return '';
        }
        $h = '<div class="cfg"><div class="cfgh">' . ADOK_Text::t('Configuration') . ' ' . $this->ref($id) . '</div><table class="kv small">';
        foreach ($cfg as $k => $v) {
            $h .= '<tr><th>' . $this->h((string) $k) . '</th><td>' . $this->value($v) . '</td></tr>';
        }
        return $h . '</table></div>';
    }

    private function value($v): string
    {
        if (is_bool($v)) {
            return $v ? ADOK_Text::t('yes') : ADOK_Text::t('no');
        }
        if (is_array($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $v = (string) $v;
        if ($v === ADOK_SecretFilter::EMPTY) {
            return $this->h(ADOK_Text::t($v));
        }
        // Leere Geheimnisse in Listen stehen im JSON-Text
        $v = str_replace('"' . ADOK_SecretFilter::EMPTY . '"', '"' . ADOK_Text::t(ADOK_SecretFilter::EMPTY) . '"', $v);
        if ($v === ADOK_SecretFilter::MASK) {
            return '<span class="mask">' . $this->h($v) . '</span>';
        }
        $h = $this->h($v);
        foreach ([ADOK_SecretFilter::MASK, ADOK_SecretFilter::ADDRESS_MASK] as $mask) {
            $h = str_replace($this->h($mask), '<span class="mask">' . $this->h($mask) . '</span>', $h);
        }
        return $h;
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
                $this->h(ADOK_Text::t(ADOK_Analyzer::VARIABLE_TYPES[$v['type']] ?? '?')),
                $this->h($v['customProfile'] !== '' ? ADOK_Text::t('%s (custom)', $v['customProfile']) : $v['profile']),
                $action,
                $v['logged'] ? ADOK_Text::t('yes') : '–',
                (string) count($this->usedBy[$id] ?? []),
            ];
        }
        return $rows ? $this->table([ADOK_Text::t('Variable / location'), ADOK_Text::t('Type'), ADOK_Text::t('Profile'), ADOK_Text::t('Action'), ADOK_Text::t('Archive'), ADOK_Text::t('Uses')], $rows) : '<p>' . ADOK_Text::t('No variables.') . '</p>';
    }

    private function tEvents(): string
    {
        $s = $this->s;
        $rows = [];
        foreach ($s['events'] as $id => $e) {
            $desc = ADOK_Analyzer::describeEvent($e, fn ($x) => $this->nameId($x));
            if ($e['hasConditions']) {
                $desc = ADOK_Text::t('%s (with conditions)', $desc);
            }
            $target = ADOK_Analyzer::eventTarget($s, $id);
            $rows[] = [
                $this->ref($id),
                $this->h(ADOK_Text::t(ADOK_Analyzer::EVENT_TYPES[$e['type']] ?? '?')),
                $this->h($desc),
                ($target > 0 ? $this->ref($target, true) : '–') . ($e['actionId'] !== '' ? '<br><span class="sub">' . $this->h($e['actionId']) . '</span>' : '') . ($e['hasInlineCode'] ? '<br><span class="sub">' . ADOK_Text::t('custom PHP code') . '</span>' : ''),
                $e['active'] ? ADOK_Text::t('yes') : '<span class="lvl note">' . ADOK_Text::t('no') . '</span>',
                $this->dt($e['lastRun']) . '<br>' . $this->dt($e['nextRun']),
            ];
        }
        return $rows ? $this->table([ADOK_Text::t('Event'), ADOK_Text::t('Type'), ADOK_Text::t('Trigger'), ADOK_Text::t('Target / action'), ADOK_Text::t('Active'), ADOK_Text::t('Last / next run')], $rows) : '<p>' . ADOK_Text::t('No events.') . '</p>';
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
                $sc['broken'] ? '<span class="lvl err">' . ADOK_Text::t('broken') . '</span>' : ADOK_Text::t('ok'),
                $this->dt($sc['executed']),
                $refs ? implode(', ', $refs) : '–',
            ];
        }
        $note = '<p class="hint">' . ADOK_Text::t('Script contents are not included. “Uses” is based on a text search for object IDs in the source code: false hits are possible, IDs calculated at runtime are missing.') . '</p>';
        return $rows ? $note . $this->table([ADOK_Text::t('Script / location'), ADOK_Text::t('File'), ADOK_Text::t('Lines'), ADOK_Text::t('Status'), ADOK_Text::t('Last run'), ADOK_Text::t('Uses objects')], $rows) : '<p>' . ADOK_Text::t('No scripts.') . '</p>';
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
        return $rows ? $this->table([ADOK_Text::t('Object'), ADOK_Text::t('Is used by')], $rows) : '<p>' . ADOK_Text::t('No dependencies found.') . '</p>';
    }

    private function tArchive(): string
    {
        $s = $this->s;
        $rows = [];
        foreach ($s['archive']['variables'] as $vid => $a) {
            $rows[] = [
                $this->ref($vid) . '<br><span class="sub">' . $this->h($this->parentPath($vid)) . '</span>',
                $this->h(ADOK_Text::t(ADOK_Analyzer::AGGREGATION[$a['aggregationType']] ?? (string) $a['aggregationType'])),
                $a['visible'] ? ADOK_Text::t('yes') : ADOK_Text::t('no'),
                $this->d($a['firstTime']) . ' – ' . $this->d($a['lastTime']),
                $a['recordCount'] > 0 ? number_format($a['recordCount'], 0, '', ADOK_Text::t(',')) : '–',
            ];
        }
        $head = $s['archive']['instanceId'] ? '<p>' . ADOK_Text::t('Archive Control: #%d', (int) $s['archive']['instanceId']) . '</p>' : '';
        return $rows ? $head . $this->table([ADOK_Text::t('Variable / location'), ADOK_Text::t('Aggregation'), ADOK_Text::t('In visualization'), ADOK_Text::t('Period'), ADOK_Text::t('Records')], $rows) : '<p>' . ADOK_Text::t('No logged variables.') . '</p>';
    }

    private function tLibraries(): string
    {
        $rows = [];
        foreach ($this->s['libraries'] as $l) {
            $mods = [];
            foreach ($l['modules'] as $m) {
                $mods[] = $this->h($m['name']) . ' <span class="sub">' . $this->h(ADOK_Text::t(ADOK_Analyzer::MODULE_TYPES[$m['type']] ?? '')) . ', ' . ADOK_Text::t('%d inst.', (int) $m['instances']) . '</span>';
            }
            $rows[] = [
                '<b>' . $this->h($l['name']) . '</b><br><span class="sub">' . $this->h($l['id']) . '</span>',
                $this->h($l['author']),
                $this->h($l['version']) . ($l['build'] ? ' <span class="sub">' . ADOK_Text::t('Build %d', (int) $l['build']) . '</span>' : ''),
                $this->d($l['date']),
                $this->h($l['url']),
                implode('<br>', $mods),
            ];
        }
        return $rows ? $this->table([ADOK_Text::t('Library'), ADOK_Text::t('Author'), ADOK_Text::t('Version'), ADOK_Text::t('Date'), ADOK_Text::t('URL'), ADOK_Text::t('Modules')], $rows) : '<p>' . ADOK_Text::t('No libraries determined.') . '</p>';
    }

    private function tLicenses(): string
    {
        $list = ADOK_Licenses::rows($this->s['libraries'], $this->layout['costs']);
        if (!$list) {
            return '<p>' . ADOK_Text::t('No libraries determined.') . '</p>';
        }
        $use = fn (string $u) => $this->h(ADOK_Text::t(ADOK_Licenses::USES[$u]));
        $rows = [];
        foreach ($list as $r) {
            $price = $this->h($r['price']);
            if ($price === '' && $r['listPrice'] !== '') {
                $price = $this->h($r['listPrice']) . '<br><span class="sub">' . ADOK_Text::t('list price') . '</span>';
            }
            $rows[] = [
                '<b>' . $this->h($r['name']) . '</b> <span class="sub">' . $this->h($r['version']) . '</span>',
                $this->h($r['author']) . ($r['mail'] !== '' ? '<br><span class="sub">' . $this->h($r['mail']) . '</span>' : ''),
                $this->h($r['license'] ?: '–'),
                $use($r['private']),
                $use($r['use']),
                $price . ($r['note'] !== '' ? ($price !== '' ? '<br>' : '') . '<span class="sub">' . $this->h($r['note']) . '</span>' : ''),
            ];
        }
        $n = array_count_values(array_column($list, 'use'));
        $date = date(ADOK_Text::t('Y-m-d'), (int) strtotime(ADOK_LicenseCatalog::DATE));
        return '<p>' . ADOK_Text::t('Commercial use: %d free of charge, %d only with the consent of the author, %d subject to a charge, %d without a known license.',
            ($n['core'] ?? 0) + ($n['free'] ?? 0) + ($n['terms'] ?? 0), $n['ask'] ?? 0, $n['paid'] ?? 0, ($n['none'] ?? 0) + ($n[''] ?? 0)) . '</p>'
            . $this->table([ADOK_Text::t('Library'), ADOK_Text::t('Manufacturer'), ADOK_Text::t('License'), ADOK_Text::t('Private use'), ADOK_Text::t('Commercial use'), ADOK_Text::t('Price')], $rows)
            . '<p class="sub">' . ADOK_Text::t('Licenses and list prices as of %s, read from the information of the authors and without guarantee. The license text of the author applies. “Not specified” does not mean free: please ask the author before commercial use. “Unknown” means that the module is not in the list supplied with this documentation. An empty price field is still open.', $date) . '</p>';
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
                $h .= '<li><span class="ot t' . $o['type'] . '">' . $this->h(ADOK_Text::t(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? '')) . '</span> ' . $this->ref($c) . $render($c) . '</li>';
            }
            return $h . '</ul>';
        };
        return '<div class="tree">' . $render($start) . '</div>';
    }

    private function tFilterLog(): string
    {
        $h = '<p>' . ADOK_Text::t('Credentials are removed while reading and are not contained in this documentation. Hits per rule:') . '</p>';
        $rows = [];
        foreach ($this->s['filterLog'] as $rule => $n) {
            $rows[] = [$this->h(ADOK_Text::t($rule)), (string) $n];
        }
        $h .= $rows ? $this->table([ADOK_Text::t('Rule'), ADOK_Text::t('Filtered fields')], $rows) : '<p>' . ADOK_Text::t('No hits.') . '</p>';
        return $h . '<p class="hint">' . ADOK_Text::t('The filter recognizes secrets by form field type, field name and value pattern. A secret with a short value in an inconspicuously named field can slip through. Please check the configuration blocks before passing this on to third parties.') . '</p>';
    }

    // -------------------------------------------------------------- Betreiber

    public function renderBetreiber(): string
    {
        return $this->html(ADOK_Text::t('System documentation'), ADOK_Text::t('Operator manual'), $this->betreiberSections());
    }

    private function html(string $title, string $short, array $sections): string
    {
        return $this->page($title, $short, array_map(fn ($x) => [$x[0], implode('', array_map(fn ($b) => $this->blockHtml($b), $x[1])), $x[2] ?? false], $sections), '');
    }

    /** Gleicher Inhalt wie renderBetreiber() als PDF. $logoOk ist false, wenn das Logo nicht übernommen werden konnte. */
    public function renderBetreiberPdf(?bool &$logoOk = null): string
    {
        return $this->pdf(ADOK_Text::t('System documentation'), ADOK_Text::t('Operator manual'), $this->betreiberSections(), $logoOk);
    }

    private function pdf(string $title, string $short, array $sections, ?bool &$logoOk): string
    {
        $b = $this->b;
        $created = $this->d($this->s['meta']['created']);
        $pdf = new ADOK_Pdf(
            $title . ($b['plant'] !== '' ? ' – ' . $b['plant'] : ''),
            ($b['plant'] !== '' ? $b['plant'] . ' · ' : '') . $short . ' · ' . $created,
            (int) $this->s['meta']['created'],
            ADOK_Text::t('Page')
        );
        $logo = preg_match('#^data:image/\w+;base64,#', $b['logo'], $m) ? (string) base64_decode(substr($b['logo'], strlen($m[0]))) : '';
        $logoOk = $pdf->brand($logo, $b['company'], trim($b['address'] . "\n" . $b['contact']));
        $pdf->title($title);
        $meta = [[ADOK_Text::t('System name'), $b['plant']], [ADOK_Text::t('Location'), $b['location']], [ADOK_Text::t('Operator'), $b['operator']], [ADOK_Text::t('Created on'), $created]];
        $pdf->keyValues(array_values(array_filter($meta, fn ($r) => trim((string) $r[1]) !== '')));
        foreach ($sections as $n => $section) {
            [$head, $blocks] = $section;
            if (!empty($section[2])) {
                $pdf->pageBreak();
            }
            // Überschrift und Text bleiben bei der Tabelle, zu der sie gehören
            $groups = [[['t' => 'section', 'text' => ($n + 1) . '  ' . $head]]];
            foreach ($blocks as $x) {
                $last = count($groups) - 1;
                $groups[$last][] = $x;
                if (in_array($x['t'], ['kv', 'table'], true)) {
                    $groups[] = [];
                }
            }
            foreach (array_filter($groups) as $group) {
                $pdf->keep(function () use ($pdf, $group): void {
                    foreach ($group as $x) {
                        switch ($x['t']) {
                            case 'section': $pdf->heading($x['text']); break;
                            case 'p': $pdf->paragraph($x['text']); break;
                            case 'h': $pdf->heading($x['text'], 3); break;
                            case 'kv': $pdf->keyValues($x['rows']); break;
                            case 'table': $pdf->table($x['head'], $x['rows'], $x['w']); break;
                        }
                    }
                });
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
                $cell = fn ($c) => is_array($c) ? '<span class="lvl err">' . $this->h($c['text']) . '</span>' : nl2br($this->h($c));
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
        $derived = $this->layout['rooms'] === null;
        $rooms = $this->layout['rooms'] ?? ADOK_Rooms::fromCategory($s, (int) $s['meta']['root']);
        $plan = ADOK_Rooms::equip($s, $rooms);
        foreach ($plan['rooms'] as &$r) {
            foreach ($r['items'] as &$i) {
                $i['label'] = $i['socket'] ? $i['label'] : ADOK_Rooms::describe($s, $i, $r['name']);
            }
            unset($i);
        }
        unset($r);
        $devices = array_filter($s['instances'], fn ($i, $id) => $i['moduleType'] === 3 && empty($s['objects'][$id]['outOfScope']), ARRAY_FILTER_USE_BOTH);
        $key = array_values(array_filter($this->layout['key'], fn ($k) => isset($s['objects'][$k['id']])));
        $found = !$key;
        $key = $key ?: ADOK_Guide::central($s);

        $since = array_filter(array_column($s['archive']['variables'], 'firstTime'));
        $recorded = count($s['archive']['variables']);
        $sec = [[ADOK_Text::t('Your system at a glance'), [
            ['t' => 'p', 'text' => ADOK_Text::t('This overview shows what you can operate and read in which room, what runs automatically and whom to contact in case of faults.')],
            ['t' => 'kv', 'rows' => [
                [$derived ? ADOK_Text::t('Areas') : ADOK_Text::t('Rooms'), (string) count($plan['rooms'])],
                [ADOK_Text::t('Integrated devices'), (string) count($devices)],
                [ADOK_Text::t('Active automations'), (string) count(array_filter($s['events'], fn ($e) => $e['active']))],
                [ADOK_Text::t('Recorded values'), $since ? ADOK_Text::t('%d, the oldest since %s', $recorded, $this->d((int) min($since))) : (string) $recorded],
                [ADOK_Text::t('As of'), $this->d($s['meta']['created'])],
            ]],
            ['t' => 'p', 'text' => ADOK_Text::t('The complete list of all devices and values is in the technical manual kept by your installer.')],
        ]]];

        $contact = trim($this->b['company'] . "\n" . $this->b['address'] . "\n" . $this->b['contact']);
        if ($contact !== '') {
            $sec[] = [ADOK_Text::t('Contact in case of faults'), [['t' => 'p', 'text' => $contact]]];
        }
        if (trim($this->b['notes']) !== '') {
            $sec[] = [ADOK_Text::t('Notes from your installer'), [['t' => 'p', 'text' => $this->b['notes']]]];
        }
        $faults = $this->faults($plan, $key);
        if ($faults) {
            $sec[] = [ADOK_Text::t('Currently faulty'), $faults];
        }
        $sec[] = [ADOK_Text::t('If something does not work'), $this->helpBlocks($contact !== '')];

        if ($key) {
            $rows = [];
            foreach ($found ? $this->centralDevices($key) : $key as $k) {
                $dev = ADOK_Rooms::deviceOf($s, $k['id']);
                $rows[] = [$k['label'] ?? ADOK_Rooms::clean($this->longName($k['id'])), trim($k['text']) !== '' ? trim($k['text']) : '–', $dev > 0 ? $this->plainStatus($s['instances'][$dev]['status']) : '–'];
            }
            $sec[] = [ADOK_Text::t('Central equipment'), array_merge(
                $found ? [['t' => 'p', 'text' => ADOK_Text::t('These devices were recognized by their names.')]] : [],
                [['t' => 'table', 'head' => [ADOK_Text::t('Device'), ADOK_Text::t('Description'), ADOK_Text::t('Condition')], 'rows' => $rows, 'w' => [30, 45, 25]]]
            )];
        }

        $sec[] = [$derived ? ADOK_Text::t('Areas') : ADOK_Text::t('Rooms'), $this->roomBlocks($plan, $derived)];
        $sec[] = [ADOK_Text::t('Automations'), $this->automationBlocks($plan)];
        $batteries = $this->batteryBlocks($plan, $rooms);
        if ($batteries) {
            $sec[] = [ADOK_Text::t('Devices with a battery'), $batteries];
        }
        $care = $this->careBlocks();
        if ($care) {
            $sec[] = [ADOK_Text::t('Maintenance plan'), $care];
        }
        if ($this->layout['terms']) {
            $sec[] = [ADOK_Text::t('Licenses and terms'), $this->termBlocks()];
        }
        return $sec;
    }

    // -------------------------------------------------------------- Leistungsnachweis

    /**
     * @param array  $survey  aus ADOK_Survey::measure()
     * @param array  $compare aus ADOK_Survey::compare()
     * @param string $order   Bezeichnung des Auftrags
     */
    public function renderService(array $survey, array $compare, string $order): string
    {
        return $this->html(ADOK_Text::t('Service record'), ADOK_Text::t('Service record'), $this->serviceSections($survey, $compare, $order));
    }

    public function renderServicePdf(array $survey, array $compare, string $order, ?bool &$logoOk = null): string
    {
        return $this->pdf(ADOK_Text::t('Service record'), ADOK_Text::t('Service record'), $this->serviceSections($survey, $compare, $order), $logoOk);
    }

    private function serviceSections(array $survey, array $compare, string $order): array
    {
        $states = ['done' => 'implemented', 'partly' => 'partly implemented', 'open' => 'open', 'dropped' => 'cancelled', 'existing' => 'already existed', 'less' => 'fewer found than ordered', 'missing' => 'not found, please check', 'confirm' => 'to be confirmed'];
        $say = function (array $r) use ($states) {
            $text = ADOK_Text::t($states[$r['state']]) . ($r['more'] > 0 ? ', ' . ADOK_Text::t('%d additional', $r['more']) : '');
            return in_array($r['state'], ['open', 'partly', 'less', 'missing'], true) ? ['text' => $text, 'err' => true] : $text;
        };
        $found = fn (array $r) => $r['found'] === null ? '–' : (string) $r['found'];
        $has = fn (string $state) => count(array_filter($compare['ordered'], fn ($r) => $r['state'] === $state));
        $more = count($compare['additional']) + count(array_filter($compare['ordered'], fn ($r) => $r['more'] > 0));

        $rows = trim($order) !== '' ? [[ADOK_Text::t('Order'), trim($order)]] : [];
        if ($compare['ordered']) {
            $rows[] = [ADOK_Text::t('Ordered services'), (string) count($compare['ordered'])];
            foreach (array_keys($states) as $state) {
                if ($has($state) > 0) {
                    $rows[] = [ADOK_Text::t($states[$state]), (string) $has($state)];
                }
            }
            $rows[] = [ADOK_Text::t('Services with additional scope'), (string) $more];
        }
        $rows[] = [ADOK_Text::t('As of'), $this->d($this->s['meta']['created'])];
        $sec = [[ADOK_Text::t('Overview'), [
            ['t' => 'p', 'text' => $compare['ordered']
                ? ADOK_Text::t('This record compares the ordered scope with what was found in the system on the day it was created.')
                : ADOK_Text::t('This record shows what was found in the system on the day it was created. No ordered scope has been entered, so there is no comparison.')],
            ['t' => 'kv', 'rows' => $rows],
        ]]];

        if ($compare['ordered']) {
            $sec[] = [ADOK_Text::t('Ordered scope'), [
                ['t' => 'table', 'w' => [36, 11, 11, 20, 22], 'head' => [ADOK_Text::t('Service'), ADOK_Text::t('Ordered'), ADOK_Text::t('Found'), ADOK_Text::t('State'), ADOK_Text::t('Remark')],
                    'rows' => array_map(fn ($r) => [$r['text'], $r['count'] > 0 ? (string) $r['count'] : ADOK_Text::t('yes'), $found($r), $say($r), $r['note'] !== '' ? $r['note'] : '–'], $compare['ordered'])],
                ['t' => 'p', 'text' => ADOK_Text::t('“Found” is the number of pieces recognized. A dash means that the service cannot be recognized automatically. Whether an automation does what was agreed is confirmed by the installer.')],
            ]];
            $extra = array_merge(
                array_map(fn ($r) => [$r['text'], (string) $r['more'], ADOK_Text::t('beyond the ordered quantity'), '–'], array_values(array_filter($compare['ordered'], fn ($r) => $r['more'] > 0))),
                array_map(fn ($r) => [$r['text'], $r['found'] !== null ? $found($r) : ($r['count'] > 0 ? (string) $r['count'] : '–'), ADOK_Text::t($states[$r['state']]), $r['note'] !== '' ? $r['note'] : '–'], $compare['additional'])
            );
            $sec[] = [ADOK_Text::t('Beyond the order'), $extra ? [
                ['t' => 'table', 'w' => [38, 12, 26, 24], 'head' => [ADOK_Text::t('Service'), ADOK_Text::t('Quantity'), ADOK_Text::t('State'), ADOK_Text::t('Remark')], 'rows' => $extra],
                ['t' => 'p', 'text' => ADOK_Text::t('Listed is everything found that is not part of the order. This may also include equipment that existed before.')],
            ] : [['t' => 'p', 'text' => ADOK_Text::t('Nothing was found beyond the order.')]]];
        }

        $sec[] = [ADOK_Text::t('Survey'), $this->surveyBlocks($survey)];
        if ($this->layout['terms']) {
            $sec[] = [ADOK_Text::t('Licenses and terms'), $this->termBlocks()];
        }
        $sums = [];
        if ($this->layout['frozen']) {
            $sums = [
                ['t' => 'table', 'w' => [38, 62], 'head' => [ADOK_Text::t('Document handed over'), ADOK_Text::t('Checksum (SHA-256)')], 'rows' => array_map(fn ($f) => [$f['name'], self::checksum($f['hash'])], $this->layout['frozen']['files'])],
                ['t' => 'p', 'text' => ADOK_Text::t('State of %s. If a file is changed later, its checksum no longer matches. Spaces do not count.', date(ADOK_Text::t('Y-m-d H:i'), $this->layout['frozen']['time']))],
            ];
        }
        $sec[] = [ADOK_Text::t('Handover'), [
            ['t' => 'table', 'w' => [64, 18, 18], 'head' => [ADOK_Text::t('Confirmed at handover'), ADOK_Text::t('Yes'), ADOK_Text::t('No')], 'rows' => array_map(fn ($t) => [ADOK_Text::t($t), '', ''], [
                'The functions were demonstrated.', 'The operator was instructed in the operation.', 'The operator manual was handed over.', 'Licenses and their expiry dates were discussed.', 'Credentials were handed over separately.',
            ])],
            ['t' => 'table', 'w' => [100], 'head' => [ADOK_Text::t('Remarks and agreed remaining work')], 'rows' => [["\n\n\n\n\n"]]],
            ...$sums,
            ['t' => 'table', 'w' => [24, 38, 38], 'head' => ['', ADOK_Text::t('Installer'), ADOK_Text::t('Operator')], 'rows' => [
                [ADOK_Text::t('Place, date'), "\n\n", ''], [ADOK_Text::t('Name'), "\n\n", ''], [ADOK_Text::t('Signature'), "\n\n\n", ''],
            ]],
        ], true]; // eigene Seite zum Unterschreiben
        return $sec;
    }

    /** Prüfsumme in zwei Zeilen zu je vier Blöcken, auf Papier und im Meldungsfenster gleich */
    public static function checksum(string $hash): string
    {
        return implode("\n", array_map(fn ($half) => implode(' ', str_split($half, 8)), str_split($hash, 32)));
    }

    /** Was wann zu tun ist, das Nächste zuerst. */
    private function careBlocks(): array
    {
        $words = ['now' => 'now', 'open' => 'set a date', 'expired' => 'overdue', 'soon' => 'due soon'];
        $rows = [];
        $open = false;
        foreach (ADOK_Maintenance::plan($this->s, $this->layout['care'], $this->layout['terms']) as $r) {
            $open = $open || $r['state'] === 'open';
            $date = $r['due'] > 0 ? $this->d($r['due']) . ($r['state'] !== '' ? "\n" . ADOK_Text::t($words[$r['state']]) : '') : ADOK_Text::t($words[$r['state']]);
            $rows[] = [$r['name'], $r['state'] !== '' && $r['state'] !== 'open' ? ['text' => $date, 'err' => true] : $date, $r['repeat'], ADOK_Text::t(ADOK_Terms::HOLDERS[$r['who']]), $r['note'] !== '' ? $r['note'] : '–'];
        }
        if (!$rows) {
            return [];
        }
        $out = [
            ['t' => 'p', 'text' => ADOK_Text::t('What has to be done and when, the next task first, as of %s. Batteries and licenses with a readable expiry date come from the system, everything else is preset or was entered by hand.', $this->d($this->s['meta']['created']))],
            ['t' => 'table', 'head' => [ADOK_Text::t('Task'), ADOK_Text::t('Due'), ADOK_Text::t('Repetition'), ADOK_Text::t('Responsible'), ADOK_Text::t('Note')], 'rows' => $rows, 'w' => [27, 15, 15, 14, 29]],
        ];
        if ($open) {
            $out[] = ['t' => 'p', 'text' => ADOK_Text::t('“Set a date” means: it has not yet been entered when this was last done.')];
        }
        return $out;
    }

    /** Wann welche Lizenz oder Subskription endet, wer sie verlängert und was danach fehlt. */
    private function termBlocks(): array
    {
        $now = (int) $this->s['meta']['created'];
        $urgent = [];
        $rows = [];
        foreach ($this->layout['terms'] as $r) {
            $state = ADOK_Terms::state($r['expires'], $now);
            $date = $this->d($r['expires']);
            $name = $r['name'] . ($r['edition'] !== '' ? ' (' . $r['edition'] . ')' : '');
            if ($state !== '') {
                $urgent[] = $state === 'expired' ? ADOK_Text::t('%s has expired on %s.', $name, $date) : ADOK_Text::t('%s expires on %s.', $name, $date);
                $date = ['text' => $date . "\n" . ADOK_Text::t($state === 'expired' ? 'expired' : 'expires soon'), 'err' => true];
            }
            $rows[] = [$name, $r['provider'] !== '' ? $r['provider'] : '–', ADOK_Text::t(ADOK_Terms::HOLDERS[$r['holder']]), $date,
                ADOK_Text::t(ADOK_Terms::RENEWALS[$r['renewal']]), $r['after'] !== '' ? $r['after'] : '–'];
        }
        return array_merge(
            [['t' => 'p', 'text' => ADOK_Text::t('Some licenses and services are limited in time. This table shows until when they are valid, who takes care of the renewal and what is missing afterwards.')]],
            $urgent ? [['t' => 'p', 'text' => ADOK_Text::t('Please note:') . ' ' . implode(' ', $urgent)]] : [],
            [['t' => 'table', 'w' => [19, 12, 14, 12, 13, 30], 'rows' => $rows,
                'head' => [ADOK_Text::t('License or service'), ADOK_Text::t('Provider'), ADOK_Text::t('Licensee'), ADOK_Text::t('Valid until'), ADOK_Text::t('Renewal by'), ADOK_Text::t('After expiry')]]]
        );
    }

    /** Womit die Anlage läuft: Betriebssystem, Symcon, Lizenz, Gateways. */
    private function infraBlocks(array $gateways): array
    {
        $sys = $this->s['system'];
        $l = $sys['license'] ?? [];
        $limit = fn (string $key) => $l[$key] > 0 ? (string) $l[$key] : ADOK_Text::t('unlimited');
        $license = [];
        if (isset($l['variables'])) {
            $license[] = ADOK_Text::t('Variables: %s', $limit('variables'));
        }
        if (isset($l['views'])) {
            $license[] = ADOK_Text::t('Visualizations: %s', $limit('views'));
        }
        if (($l['demo'] ?? 0) > 0) {
            $license[] = ADOK_Text::t('trial version until %s', $this->d($l['demo']));
        }
        if (($l['subscription'] ?? 0) > 0) {
            $license[] = ADOK_Text::t('subscription until %s', $this->d($l['subscription']));
        }
        $rows = [
            [ADOK_Text::t('Operating system'), $sys['platform'] !== '' ? $sys['platform'] : '–'],
            [ADOK_Text::t('Symcon version'), $sys['kernelVersion'] !== '' ? $sys['kernelVersion'] : '–'],
        ];
        if ($license) {
            $rows[] = [ADOK_Text::t('Symcon license'), implode(', ', $license)];
        }
        $blocks = [['t' => 'h', 'text' => ADOK_Text::t('Infrastructure')], ['t' => 'kv', 'rows' => $rows]];
        if ($gateways) {
            $blocks[] = ['t' => 'table', 'w' => [44, 38, 18], 'head' => [ADOK_Text::t('Gateway'), ADOK_Text::t('Kind'), ADOK_Text::t('Devices')],
                'rows' => array_map(fn ($g) => [$g['name'] !== '' ? $g['name'] : ADOK_Text::t('without name'), $g['kind'], (string) $g['devices']], $gateways)];
        }
        $blocks[] = ['t' => 'p', 'text' => ADOK_Text::t('Who supplied the computer and the licenses cannot be recognized. Gateways are recognized by the name of their module.')];
        return $blocks;
    }

    /** Aufmaß: Summen, je Raum und zentrale Technik mit Bezeichnungen zum Nachprüfen. */
    private function surveyBlocks(array $survey): array
    {
        $name = fn (string $kind) => ADOK_Text::t(ADOK_Survey::CATALOG[$kind][0]);
        $blocks = [['t' => 'p', 'text' => ADOK_Text::t('Counted are functions, not cables, installation or working time. Each device counts once, in the first room that contains it and with its main function: a motion detector that also measures the brightness is a motion detector. Devices that are not assigned to a room are not included, except for the central equipment. Kinds are partly recognized by names, please check them. This record does not replace a survey under construction contract law.')]];
        $blocks = array_merge($blocks, $this->infraBlocks($survey['gateways']));
        $total = array_filter($survey['counts']);
        if (!$total) {
            $blocks[] = ['t' => 'p', 'text' => ADOK_Text::t('Nothing countable was found.')];
            return $blocks;
        }
        $blocks[] = ['t' => 'h', 'text' => ADOK_Text::t('Totals')];
        $blocks[] = ['t' => 'table', 'w' => [80, 20], 'head' => [ADOK_Text::t('Service'), ADOK_Text::t('Quantity')], 'rows' => array_map(fn ($k) => [$name($k), (string) $total[$k]], array_keys($total))];
        $floors = [];
        foreach ($survey['rooms'] as $r) {
            $parts = [];
            foreach ($r['kinds'] as $kind => $labels) {
                $short = ADOK_Text::t(ADOK_Survey::SHORT[$kind]);
                // „Licht (Licht)“ sagt nichts, „Licht (Licht Spiegel)“ schon
                $names = array_filter($labels, fn ($l) => mb_stripos($short, $l) !== 0);
                $parts[] = count($labels) . '× ' . $short . ($names ? ' (' . implode(', ', $labels) . ')' : '');
            }
            $floors[$r['floor']][] = [$r['name'], implode(' · ', $parts)];
        }
        foreach ($floors as $floor => $rows) {
            $blocks[] = ['t' => 'h', 'text' => (string) $floor !== '' ? (string) $floor : ADOK_Text::t('Rooms')];
            $blocks[] = ['t' => 'table', 'w' => [20, 80], 'head' => [ADOK_Text::t('Room'), ADOK_Text::t('Found')], 'rows' => $rows];
        }
        if ($survey['central']) {
            $blocks[] = ['t' => 'h', 'text' => ADOK_Text::t('Central equipment')];
            $blocks[] = ['t' => 'table', 'w' => [44, 12, 44], 'head' => [ADOK_Text::t('Service'), ADOK_Text::t('Quantity'), ADOK_Text::t('Name')],
                'rows' => array_map(fn ($k) => [$name($k), (string) count($survey['central'][$k]), implode(', ', $survey['central'][$k])], array_keys($survey['central']))];
        }
        if ($survey['visuals']) {
            $blocks[] = ['t' => 'h', 'text' => ADOK_Text::t('Visualization')];
            $blocks[] = ['t' => 'table', 'w' => [44, 12, 44], 'head' => [ADOK_Text::t('Service'), ADOK_Text::t('Quantity'), ADOK_Text::t('Name')],
                'rows' => array_map(fn ($k) => [$name($k), (string) count($survey['visuals'][$k]), implode(', ', $survey['visuals'][$k])], array_keys($survey['visuals']))];
        }
        return $blocks;
    }

    private function helpBlocks(bool $hasContact): array
    {
        return [
            ['t' => 'table', 'head' => [ADOK_Text::t('What you notice'), ADOK_Text::t('What you can do')], 'w' => [35, 65], 'rows' => [
                [ADOK_Text::t('A single device does not respond'), ADOK_Text::t('Check whether it has power. Replace the battery if the device has one.')],
                [ADOK_Text::t('Several devices stop responding at the same time'), ADOK_Text::t('Check that power, router and network are working.')],
                [ADOK_Text::t('A displayed value no longer changes'), ADOK_Text::t('The device is probably not sending. Check its power supply or battery.')],
                [ADOK_Text::t('An automation runs differently than expected'), ADOK_Text::t('See the section “Automations” for when it is scheduled.')],
                [ADOK_Text::t('The fault persists'), $hasContact ? ADOK_Text::t('Inform the installer (see contact). Device, room and time are helpful.') : ADOK_Text::t('Inform the installer. Device, room and time are helpful.')],
            ]],
            ['t' => 'p', 'text' => ADOK_Text::t('Work on the electrical installation must be left to a qualified electrician.')],
        ];
    }

    /**
     * Erkannte zentrale Technik wie im Leistungsnachweis: Wärmepumpe über zwei Module einmal, Speicher am Wechselrichter mit eigener Zeile.
     *
     * @param array $key aus ADOK_Guide::central()
     * @return array wie $key, dazu label
     */
    private function centralDevices(array $key): array
    {
        $names = [];
        foreach ($key as $k) {
            $names[$k['kind']][$k['id']] = ADOK_Rooms::clean($this->name($k['id'])) ?: ADOK_Text::t('without name');
        }
        $pumps = ADOK_Survey::mergeHeatPumps($this->s, $names['Heat pump'] ?? []);
        $storages = isset($names['Battery storage']) ? [] : ADOK_Survey::storages($this->s, $names['Inverter'] ?? []);
        $out = [];
        $add = function () use (&$out, &$storages): void {
            foreach ($storages as $id => $at) {
                $out[] = ['id' => $id, 'label' => ADOK_Text::t('Battery storage') . ' (' . $at . ')', 'text' => ADOK_Text::t('Battery storage') . ', ' . ADOK_Text::t('stores electricity for later')];
            }
            $storages = [];
        };
        foreach ($key as $k) {
            if ($k['kind'] !== 'Inverter') {
                $add(); // gleich nach den Wechselrichtern
            }
            if ($k['kind'] === 'Heat pump' && !isset($pumps[$k['id']])) {
                continue;
            }
            $out[] = ['label' => $pumps[$k['id']] ?? $names[$k['kind']][$k['id']]] + $k;
        }
        $add();
        return $out;
    }

    /** Schwache und lange stumme Geräte einzeln, alle übrigen in einem Satz. */
    private function batteryBlocks(array $plan, array $rooms): array
    {
        $all = ADOK_Guide::batteries($this->s, $replaced);
        $list = array_values(array_filter($all, fn ($b) => $b['low'] || $b['silent']));
        $fine = array_values(array_filter($all, fn ($b) => !$b['low'] && !$b['silent']));
        if (!$all) {
            return [];
        }
        $where = [];
        foreach ($plan['rooms'] as $r) {
            foreach ($r['items'] as $i) {
                $where[$i['device']][$r['name']] = $r['name'];
            }
        }
        $rows = [];
        foreach (array_slice($list, 0, self::MAX_BATTERIES) as $b) {
            $named = isset($where[$b['id']]) ? null : ADOK_Rooms::byName($rooms, $this->name($b['id']));
            $state = $b['level'] !== null ? $b['level'] . ' %' : '';
            $rows[] = [
                ADOK_Rooms::clean($this->name($b['id'])) ?: ADOK_Text::t('without name'),
                implode(', ', $where[$b['id']] ?? []) ?: ($named !== null ? $rooms[$named]['name'] : '–'),
                $b['silent'] ? ADOK_Text::t('no message since %s', $this->d($b['silent'])) : ['text' => $state !== '' ? ADOK_Text::t('low (%s)', $state) : ADOK_Text::t('low'), 'err' => true],
            ];
        }
        $date = $this->d($this->s['meta']['created']);
        $out = [['t' => 'p', 'text' => $rows
            ? ADOK_Text::t('Listed are devices with a low battery and devices that have not reported for a long time, as of %s. The system itself shows the current level.', $date)
            : ADOK_Text::t('Battery levels as of %s. The system itself shows the current level.', $date)]];
        if ($rows) {
            $out[] = ['t' => 'table', 'head' => [ADOK_Text::t('Device'), ADOK_Text::t('Room'), ADOK_Text::t('Battery')], 'rows' => $rows, 'w' => [40, 28, 32]];
        }
        if (count($list) > count($rows)) {
            $out[] = ['t' => 'p', 'text' => ADOK_Text::t('%d more devices with a battery are listed in the technical manual.', count($list) - count($rows))];
        }
        if ($fine) {
            $text = $rows ? ADOK_Text::t('Other devices with a battery: %d, none of them low.', count($fine)) : ADOK_Text::t('Devices with a battery: %d, none of them low.', count($fine));
            if ($fine[0]['level'] !== null) { // nach Stand sortiert, ohne Prozentwert zuletzt
                $text .= ' ' . ADOK_Text::t('Lowest level: %d %% (%s).', $fine[0]['level'], ADOK_Rooms::clean($this->name($fine[0]['id'])) ?: ADOK_Text::t('without name'));
            }
            $out[] = ['t' => 'p', 'text' => $text];
        }
        if ($replaced) {
            $out[] = ['t' => 'p', 'text' => ADOK_Text::t('Not listed: silent devices whose namesake still reports via another module: %d. They are in the technical manual.', $replaced)];
        }
        return $out;
    }

    /** Je Raum eine Tabelle mit Erklärungen. In großen Anlagen je Etage eine Tabelle mit einer Zeile je Raum. */
    private function roomBlocks(array $plan, bool $derived): array
    {
        if (!$plan['rooms']) {
            return [['t' => 'p', 'text' => ADOK_Text::t('No rooms with devices are defined.')]];
        }
        $blocks = [];
        if ($plan['common']) {
            $blocks[] = ['t' => 'p', 'text' => ADOK_Text::t('Present in most rooms: %s.', $this->listing($plan['common']))];
        }
        if (array_filter($plan['rooms'], fn ($r) => array_filter($r['items'], fn ($i) => $i['socket']))) {
            $blocks[] = ['t' => 'p', 'text' => ADOK_Text::t('“Socket” only switches the power for the connected device. The device itself is still operated directly. Switching off interrupts whatever it is doing.')];
        }
        if (array_sum(array_map(fn ($r) => count($r['items']), $plan['rooms'])) <= self::MAX_DETAILED) {
            return array_merge($blocks, $this->roomDetails($plan['rooms']));
        }
        $floors = [];
        foreach ($plan['rooms'] as $r) {
            $floors[$r['floor']][] = [
                $r['name'],
                $this->listing(array_filter($r['items'], fn ($i) => $i['control'])),
                $this->listing(array_filter($r['items'], fn ($i) => !$i['control'])),
            ];
        }
        foreach ($floors as $floor => $rows) {
            if (count($floors) > 1 || $floor !== '') {
                $blocks[] = ['t' => 'h', 'text' => (string) $floor !== '' ? (string) $floor : ADOK_Text::t('Not assigned')];
            }
            $blocks[] = ['t' => 'table', 'head' => [$derived ? ADOK_Text::t('Area') : ADOK_Text::t('Room'), ADOK_Text::t('Operate'), ADOK_Text::t('Read and monitor')], 'rows' => $rows, 'w' => [20, 40, 40]];
        }
        return $blocks;
    }

    private function roomDetails(array $rooms): array
    {
        $floors = [];
        foreach ($rooms as $r) {
            $floors[$r['floor']][] = $r;
        }
        $blocks = [];
        foreach ($floors as $floor => $list) {
            if (count($floors) > 1 || $floor !== '') {
                $blocks[] = ['t' => 'h', 'text' => (string) $floor !== '' ? (string) $floor : ADOK_Text::t('Not assigned')];
            }
            foreach ($list as $r) {
                $items = $r['items'];
                $rank = fn ($i) => !$i['control'] ? 2 : ($i['socket'] ? 1 : 0);
                usort($items, fn ($a, $b) => $rank($a) <=> $rank($b)); // Bedienbares, Steckdosen, Anzeigen; sonst Reihenfolge der Konsole
                $blocks[] = ['t' => 'table', 'head' => [$r['name'], ADOK_Text::t('Kind'), ADOK_Text::t('Meaning')], 'w' => [34, 16, 50],
                    'rows' => array_map(fn ($i) => [$i['label'], $i['socket'] ? ADOK_Text::t('Socket') : ($i['control'] ? ADOK_Text::t('Operate') : ADOK_Text::t('Read')), ADOK_Guide::meaning($this->s, $i)], $items)];
            }
        }
        return $blocks;
    }

    private function listing(array $items): string
    {
        $names = array_values(array_unique(array_map(fn ($i) => $i['socket'] ? ADOK_Text::t('%s (socket)', $i['label']) : $i['label'], $items)));
        $more = count($names) - self::MAX_ITEMS;
        // Ein einzelner überzähliger Eintrag ist kürzer als der Hinweis darauf
        return $names ? implode(', ', $more > 1 ? array_slice($names, 0, self::MAX_ITEMS) : $names) . ($more > 1 ? ' ' . ADOK_Text::t('and %d more', $more) : '') : '–';
    }

    /** Gestörte Geräte, die der Betreiber aus den Räumen oder der zentralen Technik kennt. */
    private function faults(array $plan, array $key): array
    {
        $where = [];
        foreach ($plan['rooms'] as $r) {
            foreach ($r['items'] as $i) {
                $where[$i['device']][] = $r['name'];
            }
        }
        foreach ($plan['common'] as $i) {
            $where[$i['device']][] = ADOK_Text::t('several rooms');
        }
        foreach ($key as $k) {
            $where[ADOK_Rooms::deviceOf($this->s, $k['id'])][] = ADOK_Text::t('Central equipment');
        }
        $rows = [];
        foreach ($where as $dev => $places) {
            if (($this->s['instances'][$dev]['status'] ?? 0) >= 200) {
                $rows[] = [ADOK_Rooms::clean($this->name($dev)), implode(', ', array_unique($places)), $this->plainStatus($this->s['instances'][$dev]['status'])];
            }
        }
        $more = count($rows) - self::MAX_FAULTS;
        $out = $rows ? [['t' => 'table', 'head' => [ADOK_Text::t('Device'), ADOK_Text::t('Place'), ADOK_Text::t('Condition')], 'rows' => array_slice($rows, 0, self::MAX_FAULTS), 'w' => [36, 28, 36]]] : [];
        if ($more > 0) {
            $out[] = ['t' => 'p', 'text' => ADOK_Text::t('%d more faulty devices are listed in the technical manual.', $more)];
        }
        return $out;
    }

    /**
     * Nur Automatiken, die der Betreiber bemerkt: feste Uhrzeiten, Wochenpläne und alles, was einen Wert im Raum auslöst oder schaltet.
     * Laufende Abfragen (alle paar Minuten) und innere Abläufe werden nur gezählt.
     */
    private function automationBlocks(array $plan): array
    {
        $label = [];
        foreach ($plan['rooms'] as $r) {
            foreach ($r['items'] as $i) {
                $label[$i['target']] = $label[$i['target']] ?? $i['label'] . ' (' . $r['name'] . ')';
            }
        }
        $say = fn (int $id) => $label[$id] ?? ADOK_Rooms::clean($this->longName($id));
        $plans = fn (array $a) => count($a) > 4 ? array_merge(array_slice($a, 0, 3), ['…']) : $a;
        $time = [];
        $room = [];
        $shown = 0;
        $active = 0;
        $superseded = ADOK_Analyzer::supersededPlans($this->s);
        foreach ($this->s['events'] as $id => $e) {
            if (!$e['active']) {
                continue;
            }
            $active++;
            if (isset($superseded[$id])) {
                continue; // steht in den Auffälligkeiten der Technik-Doku
            }
            $target = ADOK_Analyzer::eventTarget($this->s, $id);
            // Objekt-IDs im Namen, z. B. „bei Änderung Markise (46492)“, sagen dem Betreiber nichts
            $name = trim((string) preg_replace_callback('/\s*[(#]?\b(\d{5})\b\)?/', fn ($m) => isset($this->s['objects'][(int) $m[1]]) ? '' : $m[0], ADOK_Rooms::clean($this->name($id))));
            $affects = $target > 0 && isset($this->s['objects'][$target]) ? $say($target) : '';
            $above = $this->s['objects'][$this->s['objects'][$target]['parent'] ?? 0] ?? null;
            if ($affects !== '' && $this->s['objects'][$target]['type'] === 3 && $above && in_array($above['type'], [1, 2], true)) {
                $affects = ADOK_Rooms::clean($above['name']) . ' – ' . $affects; // „Aktionsskript“ allein sagt nichts
            }
            if ($name === '' && $target > 0) {
                $subject = $label[$target] ?? $this->holder($target);
                $name = $subject === '' ? '' : ($e['type'] === 2 ? ADOK_Text::t('%s, weekly schedule', $subject) : ($e['type'] === 1 ? ADOK_Text::t('%s, fixed time', $subject) : ADOK_Text::t('%s, automatic', $subject)));
            }
            $when = ADOK_Analyzer::describeEvent(['scheduleActions' => $plans($e['scheduleActions'])] + $e, fn ($x) => ADOK_Text::t('“%s”', $say($x)));
            $busy = false;
            $times = $e['type'] === 2 ? ADOK_Guide::schedule($e, $busy) : '';
            if ($times !== '') {
                $when = $busy ? $when . ' – ' . $times : ADOK_Text::t('Weekly schedule – %s', $times);
            }
            $row = [$name !== '' ? $name : ADOK_Text::t('without name'), $when, $affects !== '' ? $affects : '–'];
            if ($e['type'] === 2 || ($e['type'] === 1 && $e['timeType'] === 0)) {
                $time[implode('|', $row)] = $row; // Gleiches nur einmal
                $shown++;
            } elseif ($e['type'] === 0 && (isset($label[$e['triggerVar']]) || isset($label[$target]))) {
                $room[implode('|', $row)] = $row;
                $shown++;
            }
        }
        if (!$active) {
            return [['t' => 'p', 'text' => ADOK_Text::t('No automations are active.')]];
        }
        $noName = ADOK_Text::t('without name');
        $byName = fn ($a, $b) => [$a[0] === $noName, mb_strtolower($a[0])] <=> [$b[0] === $noName, mb_strtolower($b[0])];
        usort($time, $byName);
        usort($room, $byName);
        $all = array_merge($time, $room);
        $rows = array_slice($all, 0, self::MAX_AUTOMATIONS);
        $out = $rows ? [['t' => 'table', 'head' => [ADOK_Text::t('Automation'), ADOK_Text::t('When'), ADOK_Text::t('Affects')], 'rows' => $rows, 'w' => [28, 42, 30]]] : [];
        $rest = $active - $shown + count($all) - count($rows);
        if ($rest > 0) {
            $out[] = ['t' => 'p', 'text' => $rest === 1
                ? ADOK_Text::t('One more automation runs in the background, for example regular queries. Details are in the technical manual.')
                : ADOK_Text::t('%d more automations run in the background, for example regular queries. Details are in the technical manual.', $rest)];
        }
        return $out;
    }

    /** Wozu ein Objekt gehört: Gerät oder oberstes Skript bzw. oberste Variable, ohne die Kategorien darüber. */
    private function holder(int $id): string
    {
        for ($guard = 0; $guard < 50 && ($this->s['objects'][$id]['type'] ?? 0) > 1; $guard++) {
            $up = (int) $this->s['objects'][$id]['parent'];
            if (!in_array($this->s['objects'][$up]['type'] ?? 0, [1, 2, 3], true)) {
                break;
            }
            $id = $up;
        }
        return isset($this->s['objects'][$id]) ? ADOK_Rooms::clean($this->name($id)) : '';
    }

    /** @return string|array{text:string, err:bool} */
    private function plainStatus(int $status)
    {
        if ($status === 102) {
            return ADOK_Text::t('in operation');
        }
        if ($status === 104) {
            return ADOK_Text::t('switched off');
        }
        if ($status >= 200) {
            return ['text' => ADOK_Text::t('Fault – please inform the installer'), 'err' => true];
        }
        return ADOK_Text::t('being set up');
    }

    // ------------------------------------------------------------ Vergleich

    /** @param array $diff Ergebnis aus ADOK_Differ::diff() */
    public function renderDiff(array $diff): string
    {
        $sum = '<table class="kv"><tr><th>' . ADOK_Text::t('Handover state') . '</th><td>' . $this->h($this->dt($diff['oldCreated'])) . '</td></tr>'
            . '<tr><th>' . ADOK_Text::t('Current state') . '</th><td>' . $this->h($this->dt($diff['newCreated'])) . '</td></tr>'
            . '<tr><th>' . ADOK_Text::t('New') . '</th><td>' . count($diff['added']) . '</td></tr>'
            . '<tr><th>' . ADOK_Text::t('Removed') . '</th><td>' . count($diff['removed']) . '</td></tr>'
            . '<tr><th>' . ADOK_Text::t('Changed') . '</th><td>' . count($diff['changed']) . '</td></tr>'
            . '<tr><th>' . ADOK_Text::t('Modules changed') . '</th><td>' . count($diff['libraries']) . '</td></tr></table>';
        if (!$diff['added'] && !$diff['removed'] && !$diff['changed'] && !$diff['libraries']) {
            $sum .= '<p><b>' . ADOK_Text::t('No changes since the handover state.') . '</b></p>';
        }
        $objRows = function (array $list): array {
            $rows = [];
            foreach ($list as $o) {
                $rows[] = [$this->h($o['name']) . ' <span class="id">#' . (int) $o['id'] . '</span>', $this->h(ADOK_Text::t(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? '')), $this->h($o['location'])];
            }
            return $rows;
        };
        $chRows = [];
        foreach ($diff['changed'] as $c) {
            $lines = [];
            foreach ($c['changes'] as $ch) {
                $lines[] = '<b>' . $this->h($ch['field']) . ':</b> ' . $this->value($ch['old']) . ' → ' . $this->value($ch['new']);
            }
            $chRows[] = [$this->h($c['name']) . ' <span class="id">#' . (int) $c['id'] . '</span><br><span class="sub">' . $this->h(ADOK_Text::t(ADOK_Analyzer::OBJECT_TYPES[$c['type']] ?? '')) . '</span>', implode('<br>', $lines)];
        }
        $libRows = [];
        foreach ($diff['libraries'] as $l) {
            $libRows[] = [$this->h($l['name']), $this->h($l['old']), $this->h($l['new'])];
        }
        $sec = [
            [ADOK_Text::t('Summary'), $sum],
            [ADOK_Text::t('Changed objects'), $chRows ? $this->table([ADOK_Text::t('Object'), ADOK_Text::t('Change')], $chRows) : '<p>' . ADOK_Text::t('None.') . '</p>'],
            [ADOK_Text::t('New objects'), $diff['added'] ? $this->table([ADOK_Text::t('Object'), ADOK_Text::t('Type'), ADOK_Text::t('Place')], $objRows($diff['added'])) : '<p>' . ADOK_Text::t('None.') . '</p>'],
            [ADOK_Text::t('Removed objects'), $diff['removed'] ? $this->table([ADOK_Text::t('Object'), ADOK_Text::t('Type'), ADOK_Text::t('Place')], $objRows($diff['removed'])) : '<p>' . ADOK_Text::t('None.') . '</p>'],
            [ADOK_Text::t('Modules'), $libRows ? $this->table([ADOK_Text::t('Library'), ADOK_Text::t('Handover state'), ADOK_Text::t('Current')], $libRows) : '<p>' . ADOK_Text::t('No changes.') . '</p>'],
        ];
        $sec[] = [ADOK_Text::t('Note'), '<p class="hint">' . ADOK_Text::t('Changed credentials cannot be detected because they are not stored. Script changes are detected by a checksum, the content is not compared.') . '</p>'];
        return $this->page(ADOK_Text::t('Change report'), ADOK_Text::t('Changes since handover'), $sec, ADOK_Text::t('Confidential – for installers and qualified personnel'));
    }

    // --------------------------------------------------------------- Helfer

    private function page(string $title, string $short, array $sections, string $classification): string
    {
        $b = $this->b;
        $created = $this->d($this->s['meta']['created']);
        $toc = '';
        $body = '';
        foreach ($sections as $n => $section) {
            [$head, $html] = $section;
            $no = $n + 1;
            $toc .= '<li><a href="#s' . $no . '">' . $this->h($head) . '</a></li>';
            $body .= '<section id="s' . $no . '"' . (!empty($section[2]) ? ' class="own"' : '') . '><h2>' . $no . '&nbsp; ' . $this->h($head) . '</h2>' . $html . '</section>';
        }
        $meta = [];
        foreach ([ADOK_Text::t('System name') => $b['plant'], ADOK_Text::t('Location') => $b['location'], ADOK_Text::t('Operator') => $b['operator'], ADOK_Text::t('Created on') => $created] as $k => $v) {
            if (trim((string) $v) !== '') {
                $meta[] = '<tr><th>' . $this->h($k) . '</th><td>' . nl2br($this->h((string) $v)) . '</td></tr>';
            }
        }
        $logo = $b['logo'] !== '' && strncmp($b['logo'], 'data:image/', 11) === 0 ? '<img class="logo" alt="" src="' . $this->h($b['logo']) . '">' : '';
        $company = trim($b['company']) !== '' ? '<div class="company"><b>' . $this->h($b['company']) . '</b><br>' . nl2br($this->h(trim($b['address'] . "\n" . $b['contact']))) . '</div>' : '';
        $footer = trim(($b['plant'] !== '' ? $b['plant'] . ' · ' : '') . $short . ' · ' . $created);

        return '<!DOCTYPE html><html lang="' . ADOK_Text::t('en') . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex">'
            . '<title>' . $this->h($title . ($b['plant'] !== '' ? ' – ' . $b['plant'] : '')) . '</title>'
            . '<style>' . $this->css($footer) . '</style></head><body>'
            . '<div class="toolbar"><button onclick="window.print()">' . ADOK_Text::t('Print / save as PDF') . '</button></div>'
            . '<header class="cover"><div class="brand">' . $logo . $company . '</div>'
            . '<h1>' . $this->h($title) . '</h1>'
            . ($classification !== '' ? '<p class="class">' . $this->h($classification) . '</p>' : '')
            . '<table class="kv">' . implode('', $meta) . '</table>'
            . '<nav><h2 class="toch">' . ADOK_Text::t('Contents') . '</h2><ol>' . $toc . '</ol></nav></header>'
            . '<main>' . $body . '</main>'
            . '</body></html>';
    }

    private function css(string $footer): string
    {
        // CSS-Zeichenkette: nur unkritische Zeichen, damit weder die Zeichenkette noch <style> verlassen werden kann
        $footerCss = (string) preg_replace('/[^\p{L}\p{N} .,·:\-–\/()]/u', '', $footer);
        $page = (string) preg_replace('/[^\p{L} ]/u', '', ADOK_Text::t('Page'));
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
@page{size:A4;margin:16mm 14mm 18mm;@bottom-left{content:"$footerCss";font:8pt system-ui,Arial,sans-serif;color:#5d6875}@bottom-right{content:"$page " counter(page) " / " counter(pages);font:8pt system-ui,Arial,sans-serif;color:#5d6875}}
@media print{
html{font-size:10pt}
body{padding:0;max-width:none}
.toolbar{display:none}
.cover,.own{break-after:page}
.own{break-before:page}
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
        return htmlspecialchars(ADOK_SecretFilter::translateMasks($s), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function name(int $id): string
    {
        return (string) ($this->s['objects'][$id]['name'] ?? ADOK_Text::t('Object %d', $id));
    }

    /** „Elternname – Name“ für Variablen, sonst Name. Ohne ID. */
    private function longName(int $id): string
    {
        if (!isset($this->s['objects'][$id])) {
            return ADOK_Text::t('object no longer present');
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
        return isset($this->s['objects'][$id]) ? ADOK_Text::t('“%s”', $this->longName($id)) . ' #' . $id : ADOK_Text::t('%s (not present)', '#' . $id);
    }

    /** Name mit ID als HTML. $withType setzt den Objekttyp davor. */
    private function ref(int $id, bool $withType = false): string
    {
        if (!isset($this->s['objects'][$id])) {
            return '<span class="id">#' . $id . '</span> <span class="sub">' . ADOK_Text::t('(out of scope)') . '</span>';
        }
        $o = $this->s['objects'][$id];
        $type = $withType ? '<span class="sub">' . $this->h(ADOK_Text::t(ADOK_Analyzer::OBJECT_TYPES[$o['type']] ?? '')) . '</span> ' : '';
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

    private function status(int $status, string $note = ''): string
    {
        $t = $this->h(ADOK_Analyzer::statusText($status));
        return $status >= 200 ? '<span class="lvl err">' . $t . '</span>' . ($note !== '' ? '<br><span class="sub">' . $this->h($note) . '</span>' : '') : ($status === 102 ? $t : '<span class="lvl note">' . $t . '</span>');
    }

    private function dt(int $ts): string
    {
        return $ts > 0 ? date(ADOK_Text::t('Y-m-d H:i'), $ts) : '–';
    }

    private function d(int $ts): string
    {
        return $ts > 0 ? date(ADOK_Text::t('Y-m-d'), $ts) : '–';
    }
}
