<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/Text.php';
require_once __DIR__ . '/../libs/FormPanels.php';
require_once __DIR__ . '/../libs/Wizard.php';
require_once __DIR__ . '/../libs/SecretFilter.php';
require_once __DIR__ . '/../libs/ZWave.php';
require_once __DIR__ . '/../libs/Collector.php';
require_once __DIR__ . '/../libs/Analyzer.php';
require_once __DIR__ . '/../libs/Rooms.php';
require_once __DIR__ . '/../libs/Parts.php';
require_once __DIR__ . '/../libs/Guide.php';
require_once __DIR__ . '/../libs/Survey.php';
require_once __DIR__ . '/../libs/Terms.php';
require_once __DIR__ . '/../libs/LicenseCatalog.php';
require_once __DIR__ . '/../libs/Licenses.php';
require_once __DIR__ . '/../libs/Maintenance.php';
require_once __DIR__ . '/../libs/Pdf.php';
require_once __DIR__ . '/../libs/Renderer.php';
require_once __DIR__ . '/../libs/Differ.php';

class AnlagenDoku extends IPSModule
{
    use ADOK_FormPanels;
    use ADOK_Wizard;

    private const LIBRARY_GUID = '{0EDBCDCD-E192-4E33-A2C9-6E0DCD47FF1D}';
    private const REPO_URL = 'https://github.com/DG65/AnlagenDoku';
    /** Forum-Thread für den Feedback-Hinweis im Formular; leer = kein Hinweis */
    private const FORUM_URL = 'https://community.symcon.de/t/beta-modul-dg65-toolkit-anlagendoku-uebergabedokumentation-auf-knopfdruck/145344';
    private const MEDIA_DOCUMENT = 5;
    private const MODULE_GUID = '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}';
    private const STATE_OPTIONS = [
        ['caption' => 'Automatic', 'value' => ''],
        ['caption' => 'implemented', 'value' => 'done'],
        ['caption' => 'partly implemented', 'value' => 'partly'],
        ['caption' => 'open', 'value' => 'open'],
        ['caption' => 'cancelled', 'value' => 'dropped'],
        ['caption' => 'already existed', 'value' => 'existing'],
    ];
    private const ROOMS_GUID = '{CA700334-0982-F356-0617-6952868137E9}'; // DG65-Toolkit Raumstruktur

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('CompanyName', '');
        $this->RegisterPropertyString('CompanyAddress', '');
        $this->RegisterPropertyString('CompanyContact', '');
        $this->RegisterPropertyString('Logo', '');
        $this->RegisterPropertyString('PlantName', '');
        $this->RegisterPropertyString('PlantLocation', '');
        $this->RegisterPropertyString('Operator', '');
        $this->RegisterPropertyString('Notes', '');
        $this->RegisterPropertyInteger('RootID', 0);
        $this->RegisterPropertyBoolean('IncludeVariables', true);
        $this->RegisterPropertyBoolean('IncludeConfig', true);
        $this->RegisterPropertyBoolean('ShowUsernames', false);
        $this->RegisterPropertyBoolean('ShowPublicAddresses', false);
        $this->RegisterPropertyString('ExtraSecretKeywords', '');
        $this->RegisterPropertyInteger('RoomsRootID', 1);
        $this->RegisterPropertyString('KeyDevices', '[]');
        $this->RegisterPropertyString('Parts', '[]');
        $this->RegisterPropertyString('OrderRef', '');
        $this->RegisterPropertyString('Orders', '[]');
        $this->RegisterPropertyString('OrderExtras', '[]');
        $this->RegisterPropertyString('Terms', '[]');
        $this->RegisterPropertyString('Maintenance', '[]');
        $this->RegisterPropertyString('ModuleCosts', '[]');
        $this->RegisterPropertyString('Views', '[]');

        $this->registerPanels();
        $this->RegisterAttributeString('BaselineSchema', ''); // Aufbau, in dem der Übergabestand gespeichert wurde
        $this->RegisterAttributeString('Frozen', '{}'); // Zeitpunkt und Prüfsummen der eingefrorenen Dokumente
        $this->RegisterAttributeString('LastSurvey', '{}'); // Zeitpunkt und Stückzahlen des letzten Aufmaßes
        $this->RegisterAttributeInteger('ViewLicense', 0); // Ende der IPSView-Subskription laut letztem Lauf
        $this->RegisterAttributeString('WizardDraft', '{}'); // Eingaben des Einrichtungsassistenten bis „OK“
        $this->RegisterAttributeString('LastRun', '{}'); // Ergebnis des letzten Laufs für die Statuszeilen im Formular
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->SetStatus(102);
    }

    public function GetConfigurationForm(): string
    {
        $this->useTexts();
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $form['elements'] = array_values(array_filter(array_merge(
            [$this->purposePanel(), $this->newsPanel(), $this->docPanel(), $this->wizardButton()],
            $this->arrangePanels($form['elements']),
            [$this->forumPanel(), $this->licensePanel()]
        )));
        $views = $this->viewRows();
        $modules = $this->moduleRows();
        $set = [
            'RoomsStatus'    => $this->roomsStatus((int) $this->ReadPropertyInteger('RoomsRootID')),
            'RunStatus'      => ['caption' => $this->runStatus()],
            'BaselineStatus' => ['caption' => $this->baselineStatus()],
            'Orders'         => ['values' => $this->orderRows(), 'rowCount' => count(ADOK_Survey::CATALOG)],
            'Terms'          => ['values' => $this->termRows()],
            'Maintenance'    => ['values' => $this->careRows()],
            'ModuleCosts'    => ['values' => $modules, 'rowCount' => min(20, max(3, count($modules)))],
            'PartsStatus'    => ['caption' => $this->partsStatus()],
            'Views'          => ['values' => $views, 'rowCount' => min(25, max(3, count($views)))],
            'SurveyStatus'   => ['caption' => $this->surveyStatus()],
        ];
        $fill = function (array &$items) use (&$fill, $set): void {
            foreach ($items as &$item) {
                $item = array_merge($item, $set[$item['name'] ?? ''] ?? []);
                foreach (array_keys($item['columns'] ?? []) as $c) {
                    $options = ['State' => self::STATE_OPTIONS, 'Holder' => self::options(ADOK_Terms::HOLDERS), 'Who' => self::options(ADOK_Terms::HOLDERS), 'Renewal' => self::options(ADOK_Terms::RENEWALS)][$item['columns'][$c]['name']] ?? null;
                    if ($options !== null) {
                        $item['columns'][$c]['edit']['options'] = $options;
                    }
                }
                if (isset($item['items'])) {
                    $fill($item['items']);
                }
            }
        };
        $fill($form['elements']);
        $fill($form['actions']);
        return (string) json_encode($form);
    }

    public function RequestAction($Ident, $Value)
    {
        if (!in_array($Ident, ['RoomsStatus', 'WizardRoomsStatus'], true)) {
            throw new Exception('Invalid ident: ' . $Ident);
        }
        // Zeile folgt der Auswahl im offenen Formular, nicht dem gespeicherten Stand
        $this->useTexts();
        foreach ($Ident === 'RoomsStatus' ? $this->roomsStatus((int) $Value) : $this->wizardRooms((int) $Value) as $field => $value) {
            $this->UpdateFormField($Ident, $field, $value);
        }
    }

    /** Erzeugt Technik- und Betreiber-Doku. */
    public function Generate(): bool
    {
        return $this->run(fn () => $this->generateDocs());
    }

    /** Erzeugt den Leistungsnachweis: bestellter Umfang gegen Aufmaß. */
    public function GenerateServiceRecord(): bool
    {
        return $this->run(fn () => $this->serviceRecord());
    }

    /** Speichert den aktuellen Stand als Übergabestand. */
    public function SaveBaseline(): bool
    {
        return $this->run(fn () => $this->saveState());
    }

    /** Prüft, ob die eingefrorenen Dokumente noch zu ihren Prüfsummen passen. */
    public function CheckDocuments(): bool
    {
        $this->useTexts();
        $frozen = $this->frozen();
        if (!$frozen['files']) {
            return $this->report(false, ADOK_Text::t('No frozen documents available. They are created with “Save handover state”.'));
        }
        $words = ['ok' => '✅ %s: unchanged', 'changed' => '❌ %s: changed', 'missing' => '❌ %s: missing'];
        $lines = array_map(fn ($f) => ADOK_Text::t($words[$f['state']], $f['name']) . "\n" . ADOK_Text::t('Checksum at handover:%s', "\n" . ADOK_Renderer::checksum($f['hash']))
            . ($f['state'] === 'changed' ? "\n" . ADOK_Text::t('Checksum now:%s', "\n" . ADOK_Renderer::checksum($f['now'])) : ''), $frozen['files']);
        $head = $frozen['intact'] ? ADOK_Text::t('All frozen documents of %s are unchanged.', date(ADOK_Text::t('Y-m-d H:i'), $frozen['time']))
            : ADOK_Text::t('Not all frozen documents of %s are unchanged.', date(ADOK_Text::t('Y-m-d H:i'), $frozen['time']));
        return $this->report($frozen['intact'], $head . "\n\n" . implode("\n\n", $lines) . "\n\n" . ADOK_Text::t('What counts are the checksums on the signed service record. Please compare them with the ones shown here.'));
    }

    /** Vergleicht den Übergabestand mit dem aktuellen Stand. */
    public function GenerateDiff(): bool
    {
        return $this->run(fn () => $this->compareStates());
    }

    /** Fortschritt im offenen Formular zeigen, auch nach einem Abbruch wieder ausblenden. */
    private function run(callable $work): bool
    {
        $this->useTexts();
        $this->UpdateFormField('RunProgress', 'visible', true);
        try {
            return $work();
        } finally {
            $this->UpdateFormField('RunProgress', 'visible', false);
            $this->UpdateFormField('RunStatus', 'caption', $this->runStatus());
            $this->UpdateFormField('BaselineStatus', 'caption', $this->baselineStatus());
            $this->UpdateFormField('SurveyStatus', 'caption', $this->surveyStatus());
            $this->UpdateFormField('PartsStatus', 'caption', $this->partsStatus());
        }
    }

    private function generateDocs(): bool
    {
        $snapshot = $this->collect();
        $rooms = $this->rooms($snapshot);
        $renderer = $this->manuals($snapshot, $rooms);

        try {
            $files = [
                'TechnikPdf'   => [ADOK_Text::t('Technical manual (PDF)'), $renderer->renderTechnikPdf($this->ReadPropertyBoolean('IncludeVariables'), $logoOk)],
                'BetreiberPdf' => [ADOK_Text::t('Operator manual (PDF)'), $renderer->renderBetreiberPdf()],
            ];
        } catch (Throwable $e) {
            return $this->report(false, ADOK_Text::t('The documentation could not be created: %s', $e->getMessage()));
        }
        foreach ($files as $ident => [$name, $pdf]) {
            $this->store($ident, $name, 'pdf', $pdf);
        }
        $this->discard(['TechnikDoku', 'BetreiberDoku']);
        $hint = $this->logoHint($logoOk);

        if ($rooms === null) {
            $hint .= ' ' . ADOK_Text::t('No rooms found, the operator manual follows the object tree. The category with the rooms can be selected under “Operator manual”.');
        }

        $this->WriteAttributeString('LastRun', $this->encode(['time' => time(), 'rooms' => $rooms === null ? 0 : count($rooms), 'noVendor' => ADOK_Parts::missing(ADOK_Parts::build($snapshot, $this->parts()))]));
        $hint .= $this->busyHint($snapshot);
        $masked = array_sum($snapshot['filterLog']);
        return $this->report(true, ADOK_Text::t('Documentation created: %d objects, %d fields filtered. The documents are stored as media objects below this instance.', count($snapshot['objects']), $masked) . $hint);
    }

    private function manuals(array $snapshot, ?array $rooms): ADOK_Renderer
    {
        return new ADOK_Renderer($snapshot, $this->branding(), ['rooms' => $rooms, 'key' => $this->keyDevices(), 'parts' => $this->parts(), 'costs' => $this->moduleCosts(), 'terms' => $this->terms($snapshot), 'care' => $this->care()]);
    }

    /** Fehlen Konfigurationen, weil Instanzen blockiert waren, darf die Meldung nicht nach einer vollständigen Doku klingen. */
    private function busyHint(array $snapshot): string
    {
        $skipped = count(array_keys(array_column($snapshot['instances'], 'configNote'), ADOK_Collector::NOTE_BLOCKED, true));
        return $skipped > 0 ? ' ' . ADOK_Text::t('⚠️ Incomplete: the configuration of %d instances is missing because the system was busy. Please create the documentation again later.', $skipped) : '';
    }

    /** Alles für den Leistungsnachweis: Renderer, Aufmaß, Abgleich, Auftrag, Räume, eingefrorene Dokumente */
    private function record(array $snapshot): array
    {
        $rooms = $this->rooms($snapshot);
        $survey = ADOK_Survey::measure($snapshot, $rooms ?? ADOK_Rooms::fromCategory($snapshot, (int) $snapshot['meta']['root']), $this->keyDevices(), $this->skippedViews());
        [$orders, $extras] = $this->orders();
        $compare = ADOK_Survey::compare($survey['counts'], $orders, $extras);
        $reference = trim((string) $this->ReadPropertyString('OrderRef'));
        $frozen = $this->frozen();

        $renderer = new ADOK_Renderer($snapshot, $this->branding(), ['rooms' => $rooms, 'costs' => $this->moduleCosts(), 'terms' => $this->terms($snapshot), 'frozen' => $frozen['intact'] ? $frozen : []]);
        return [$renderer, $survey, $compare, $reference, $rooms, $frozen];
    }

    private function serviceRecord(): bool
    {
        [$renderer, $survey, $compare, $reference, $rooms, $frozen] = $this->record($this->collect());
        try {
            $pdf = $renderer->renderServicePdf($survey, $compare, $reference, $logoOk);
        } catch (Throwable $e) {
            return $this->report(false, ADOK_Text::t('The service record could not be created: %s', $e->getMessage()));
        }
        $this->store('LeistungsnachweisPdf', ADOK_Text::t('Service record (PDF)'), 'pdf', $pdf);
        $this->discard(['Leistungsnachweis']);
        $this->WriteAttributeString('LastSurvey', $this->encode(['time' => time(), 'counts' => $survey['counts']]));
        $hint = $this->logoHint($logoOk);
        if ($rooms === null) {
            $hint .= ' ' . ADOK_Text::t('No rooms found, the survey follows the object tree. The category with the rooms can be selected under “Operator manual”.');
        }
        if (!$frozen['files']) {
            $hint .= ' ' . ADOK_Text::t('It contains no checksums, because no documents are frozen yet. Before the handover please use “Save handover state” first.');
        } elseif (!$frozen['intact']) {
            $hint .= ' ' . ADOK_Text::t('⚠️ It contains no checksums, because frozen documents were changed or are missing. “Check documents” shows which.');
        }
        if (!$compare['ordered']) {
            return $this->report(true, ADOK_Text::t('Service record created without comparison, because nothing is ticked under “Ordered scope”. The quantities found appear there when the form is opened again.') . $hint);
        }
        $count = array_count_values(array_column($compare['ordered'], 'state'));
        return $this->report(true, ADOK_Text::t(
            'Service record created: %d ordered services, %d implemented, %d partly or open, %d to be confirmed. The quantities found appear in the form when it is opened again.',
            count($compare['ordered']), $count['done'] ?? 0, ($count['partly'] ?? 0) + ($count['open'] ?? 0) + ($count['less'] ?? 0) + ($count['missing'] ?? 0), $count['confirm'] ?? 0
        ) . $hint);
    }

    /** @return array{0: array, 1: array} Katalogzeilen und freie Zeilen für ADOK_Survey::compare() */
    private function orders(): array
    {
        $rows = function (string $property): array {
            $list = json_decode((string) $this->ReadPropertyString($property), true);
            return array_map(fn ($r) => [
                'key' => (string) ($r['Key'] ?? ''), 'text' => trim((string) ($r['Text'] ?? '')), 'ordered' => !empty($r['Ordered']), 'count' => max(0, (int) ($r['Count'] ?? 0)),
                'state' => in_array($r['State'] ?? '', ADOK_Survey::STATES, true) ? (string) ($r['State'] ?? '') : '', 'note' => trim((string) ($r['Note'] ?? '')),
            ], array_values(array_filter(is_array($list) ? $list : [], 'is_array')));
        };
        return [$rows('Orders'), array_values(array_filter($rows('OrderExtras'), fn ($r) => $r['text'] !== ''))];
    }

    /** Lizenzen und Laufzeiten für die Dokumente. Das Datum von IPSView merkt sich das Modul für das Formular. */
    private function terms(array $snapshot): array
    {
        $license = $snapshot['system']['license'];
        $this->WriteAttributeInteger('ViewLicense', $license['ipsview'] ?? 0);
        return ADOK_Terms::rows($license, ADOK_Terms::read((string) $this->ReadPropertyString('Terms')));
    }

    /** Dieselben Einträge für das Formular, ohne IPSView zu fragen. Erkannte Zeilen lassen sich nicht löschen. */
    private function termRows(): array
    {
        $license = ADOK_Collector::license();
        if (IPS_ModuleExists(ADOK_Collector::IPSVIEW_GUID) && IPS_GetInstanceListByModuleID(ADOK_Collector::IPSVIEW_GUID)) {
            $license['ipsview'] = (int) $this->ReadAttributeInteger('ViewLicense');
        }
        return array_map(fn ($r) => ['Key' => $r['key'], 'Name' => $r['name'], 'Edition' => $r['edition'], 'Provider' => $r['provider'], 'Holder' => $r['holder'],
            'Expires' => ADOK_Terms::date($r['expires']), 'Renewal' => $r['renewal'], 'After' => $r['after'], 'deletable' => $r['key'] === ''],
            ADOK_Terms::rows($license, ADOK_Terms::read((string) $this->ReadPropertyString('Terms'))));
    }

    /** Wiederkehrende Arbeiten für den Wartungsplan. */
    private function care(): array
    {
        return ADOK_Maintenance::rows(ADOK_Maintenance::read((string) $this->ReadPropertyString('Maintenance')));
    }

    /** Dieselben Arbeiten für das Formular. Vorgegebene Zeilen lassen sich nicht löschen, Abstand 0 blendet sie aus. */
    private function careRows(): array
    {
        return array_map(fn ($r) => ['Key' => $r['key'], 'Name' => $r['name'], 'Interval' => $r['months'], 'Last' => ADOK_Terms::date($r['last']), 'Who' => $r['who'], 'Note' => $r['note'], 'deletable' => $r['key'] === ''], $this->care());
    }

    /** Installierte Module mit Lizenz für das Formular, Preis und Bemerkung trägt der Nutzer ein. */
    private function moduleRows(): array
    {
        return array_map(fn ($r) => ['Key' => $r['id'], 'Name' => $r['name'], 'Author' => $r['author'], 'License' => $r['license'] ?: '–', 'Use' => ADOK_Text::t(ADOK_Licenses::USES[$r['use']]),
            'Price' => $r['price'], 'Note' => $r['note']], ADOK_Licenses::rows(ADOK_Collector::libraryList(), $this->moduleCosts()));
    }

    private function moduleCosts(): array
    {
        return ADOK_Licenses::read((string) $this->ReadPropertyString('ModuleCosts'));
    }

    private function partsStatus(): string
    {
        $missing = $this->lastRun()['noVendor'] ?? null;
        if ($missing === null) {
            return ADOK_Text::t('ℹ️ After “Create documentation” you can see here how many manufacturers are missing.');
        }
        return $missing > 0
            ? ADOK_Text::t('⚠️ Entries without a readable manufacturer in the last run: %d. They are listed in the technical manual under “Parts list”.', (int) $missing)
            : ADOK_Text::t('✅ In the last run no manufacturer was missing.');
    }

    /** @return int[] Visualisierungen und Ansichten, die im Leistungsnachweis nicht zählen */
    private function skippedViews(): array
    {
        $rows = json_decode((string) $this->ReadPropertyString('Views'), true);
        $off = array_filter(is_array($rows) ? $rows : [], fn ($r) => is_array($r) && isset($r['ObjectID'], $r['Counted']) && !$r['Counted']);
        return array_values(array_map(fn ($r) => (int) $r['ObjectID'], $off));
    }

    /** Alle Visualisierungen und Ansichten der Anlage. Neue zählen, bis der Nutzer sie abwählt. */
    private function viewRows(): array
    {
        $found = [];
        foreach (IPS_GetInstanceList() as $id) {
            $found[$id] = ADOK_Survey::visualOfModule(IPS_GetInstance($id)['ModuleInfo']['ModuleID']);
        }
        foreach (IPS_GetMediaList() as $id) {
            $found[$id] = ADOK_Survey::visualOfMedia(basename((string) IPS_GetMedia($id)['MediaFile']), IPS_GetName($id));
        }
        $skip = $this->skippedViews();
        $kinds = ['tilevisu' => ADOK_Text::t('Symcon visualization'), 'ipsview' => ADOK_Text::t('IPSView view')];
        $rows = [];
        foreach (array_filter($found) as $id => $kind) {
            $rows[] = ['ObjectID' => $id, 'Name' => ADOK_Survey::viewName(IPS_GetName($id)), 'Kind' => $kinds[$kind], 'Counted' => !in_array($id, $skip, true)];
        }
        usort($rows, fn ($a, $b) => strnatcasecmp($b['Kind'], $a['Kind']) ?: strnatcasecmp($a['Name'], $b['Name']));
        return $rows;
    }

    private static function options(array $list): array
    {
        return array_map(fn ($value, $caption) => ['caption' => $caption, 'value' => $value], array_map('strval', array_keys($list)), array_values($list));
    }

    /** Katalog für das Formular mit den Stückzahlen des letzten Aufmaßes. */
    private function orderRows(): array
    {
        $saved = array_column($this->orders()[0], null, 'key');
        $counts = $this->lastSurvey()['counts'] ?? [];
        $out = [];
        foreach (ADOK_Survey::CATALOG as $key => [$text, $source]) {
            $r = $saved[$key] ?? ['ordered' => false, 'count' => 0, 'state' => '', 'note' => ''];
            $out[] = ['Key' => $key, 'Service' => ADOK_Text::t($text), 'Ordered' => $r['ordered'], 'Count' => $r['count'],
                'Found' => $source === 'manual' ? ADOK_Text::t('by hand') : (isset($counts[$key]) ? (string) $counts[$key] : '–'), 'State' => $r['state'], 'Note' => $r['note']];
        }
        return $out;
    }

    private function lastSurvey(): array
    {
        $survey = json_decode((string) $this->ReadAttributeString('LastSurvey'), true);
        return is_array($survey) ? $survey : [];
    }

    private function surveyStatus(): string
    {
        $time = (int) ($this->lastSurvey()['time'] ?? 0);
        return $time > 0
            ? ADOK_Text::t('✅ Quantities found on %s.', date(ADOK_Text::t('Y-m-d H:i'), $time))
            : ADOK_Text::t('ℹ️ Nothing counted yet. Click “Apply” and then “Create service record” at the bottom.');
    }

    private function saveState(): bool
    {
        $snapshot = $this->collect();
        $renderer = $this->manuals($snapshot, $this->rooms($snapshot));
        try {
            $files = [
                'TechnikPdfFest'   => [ADOK_Text::t('Technical manual (handover state)'), 'pdf', $renderer->renderTechnikPdf($this->ReadPropertyBoolean('IncludeVariables'))],
                'BetreiberPdfFest' => [ADOK_Text::t('Operator manual (handover state)'), 'pdf', $renderer->renderBetreiberPdf()],
            ];
        } catch (Throwable $e) {
            return $this->report(false, ADOK_Text::t('The handover state was not saved, because its documents could not be created: %s', $e->getMessage()));
        }
        $files['Baseline'] = [ADOK_Text::t('Handover state'), 'json', $this->encode($snapshot)];

        // Erst wenn alles fertig ist, den alten Stand ersetzen
        $sums = [];
        foreach ($files as $ident => [$name, $ext, $content]) {
            $name .= ', ' . strtoupper($ext);
            $this->store($ident, $name, $ext, $content);
            $sums[] = ['ident' => $ident, 'name' => $name, 'hash' => hash('sha256', $content)];
        }
        $this->discard(['TechnikDokuFest', 'BetreiberDokuFest']); // gehörten zum ersetzten Übergabestand
        $this->WriteAttributeString('Frozen', $this->encode(['time' => $snapshot['meta']['created'], 'files' => $sums]));
        $this->WriteAttributeString('BaselineSchema', (string) ADOK_Collector::SCHEMA);
        return $this->report(true, ADOK_Text::t('Handover state of %s saved, %d documents frozen. Please create the service record now, it then contains their checksums.', date(ADOK_Text::t('Y-m-d H:i'), $snapshot['meta']['created']), count($files)) . $this->busyHint($snapshot));
    }

    /**
     * Eingefrorene Dokumente mit ihrem Zustand: ok | changed | missing.
     *
     * @return array{time:int, intact:bool, files:array<int, array{ident:string, name:string, hash:string, now:string, state:string}>}
     */
    private function frozen(): array
    {
        $saved = json_decode((string) $this->ReadAttributeString('Frozen'), true);
        $files = [];
        foreach ($saved['files'] ?? [] as $f) {
            $mid = @IPS_GetObjectIDByIdent($f['ident'], $this->InstanceID);
            $now = $mid !== false && IPS_MediaExists($mid) ? hash('sha256', (string) base64_decode((string) IPS_GetMediaContent($mid))) : '';
            $files[] = $f + ['now' => $now, 'state' => $now === '' ? 'missing' : ($now === $f['hash'] ? 'ok' : 'changed')];
        }
        return ['time' => (int) ($saved['time'] ?? 0), 'intact' => $files && !array_diff(array_column($files, 'state'), ['ok']), 'files' => $files];
    }

    private function compareStates(): bool
    {
        $mid = @IPS_GetObjectIDByIdent('Baseline', $this->InstanceID);
        if ($mid === false || !IPS_MediaExists($mid)) {
            return $this->report(false, ADOK_Text::t('No handover state available. Please use “Save handover state” first.'));
        }
        $old = json_decode((string) base64_decode(IPS_GetMediaContent($mid)), true);
        if (!is_array($old) || ($old['meta']['schema'] ?? 0) !== ADOK_Collector::SCHEMA) {
            return $this->report(false, ADOK_Text::t('The handover state is not readable or comes from another module version. Please save it again.'));
        }
        // Der gespeicherte Stand kann öffentliche Adressen enthalten, die inzwischen ausgeblendet sein sollen
        foreach (['objects', 'instances', 'events'] as $part) {
            $old[$part] = $this->filter()->hideAddresses($old[$part] ?? []);
        }
        // Aktuellen Stand wie den gespeicherten durch JSON schicken, damit Typen vergleichbar sind
        $new = json_decode($this->encode($this->collect()), true);
        $diff = ADOK_Differ::diff($old, $new);

        $renderer = new ADOK_Renderer($new, $this->branding(), ['costs' => $this->moduleCosts()]);
        try {
            $pdf = $renderer->renderDiffPdf($diff, $logoOk);
        } catch (Throwable $e) {
            return $this->report(false, ADOK_Text::t('The change report could not be created: %s', $e->getMessage()));
        }
        $this->store('AenderungsberichtPdf', ADOK_Text::t('Change report (PDF)'), 'pdf', $pdf);
        $this->discard(['Aenderungsbericht']);
        return $this->report(true, ADOK_Text::t('Change report created: %d new, %d removed, %d changed.', count($diff['added']), count($diff['removed']), count($diff['changed'])) . $this->logoHint($logoOk));
    }

    /** Meldung des letzten Laufs, für die Schaltflächen im Formular. */
    public function GetLastMessage(): string
    {
        return $this->GetBuffer('LastMessage');
    }

    /**
     * Ergebnis merken statt ausgeben: Symcon wertet Ausgaben einer Instanzfunktion als Warnung,
     * der Aufrufer bekäme dann false statt des Rückgabewerts.
     */
    private function report(bool $ok, string $message): bool
    {
        $this->SetBuffer('LastMessage', ($ok ? '✅ ' : '⚠️ ') . $message);
        if (!$ok) {
            $this->LogMessage($message, KL_WARNING);
        }
        return $ok;
    }

    private function useTexts(): void
    {
        ADOK_Text::use(fn (string $text) => $this->Translate($text));
    }

    private function library(): array
    {
        return IPS_LibraryExists(self::LIBRARY_GUID) ? IPS_GetLibrary(self::LIBRARY_GUID) : [];
    }

    private function lastRun(): array
    {
        $run = json_decode((string) $this->ReadAttributeString('LastRun'), true);
        return is_array($run) ? $run : [];
    }

    private function runStatus(): string
    {
        $time = (int) ($this->lastRun()['time'] ?? 0);
        return $time > 0
            ? ADOK_Text::t('✅ Documentation last created on %s.', date(ADOK_Text::t('Y-m-d H:i'), $time))
            : ADOK_Text::t('ℹ️ No documentation created yet. The first run takes up to a minute.');
    }

    private function baselineStatus(): string
    {
        $mid = @IPS_GetObjectIDByIdent('Baseline', $this->InstanceID);
        if ($mid === false || !IPS_MediaExists($mid)) {
            return ADOK_Text::t('ℹ️ No handover state saved yet. It is only needed for the change report.');
        }
        $date = date(ADOK_Text::t('Y-m-d H:i'), (int) IPS_GetMedia($mid)['MediaUpdated']);
        return (string) $this->ReadAttributeString('BaselineSchema') === (string) ADOK_Collector::SCHEMA
            ? ADOK_Text::t('✅ Handover state of %s is saved.', $date)
            : ADOK_Text::t('⚠️ The handover state of %s comes from an older module version. Please save it again.', $date);
    }

    /**
     * Woher die Räume kommen. Fragt keine andere Instanz ab, damit das Formular sofort aufgeht: Die Zahl der Räume
     * aus dem Modul Raumstruktur stammt vom letzten Lauf.
     *
     * @return array{caption:string, color:int}
     */
    private function roomsStatus(int $rootId): array
    {
        $line = fn (string $text, bool $auto = false) => ['caption' => $text, 'color' => $auto ? 0x2E8B3D : -1];
        $root = self::objectId($rootId);
        if ($root > 0) {
            if (!IPS_ObjectExists($root)) {
                return $line(ADOK_Text::t('⚠️ The selected category no longer exists. Please select another one.'));
            }
            $rooms = count($this->roomNames($root));
            return $line($rooms > 0
                ? ADOK_Text::t('✏️ Own selection “%s”: %d rooms.', IPS_GetName($root), $rooms)
                : ADOK_Text::t('⚠️ “%s” contains no subcategories, so there are no rooms.', IPS_GetName($root)));
        }
        $ids = IPS_ModuleExists(self::ROOMS_GUID) ? IPS_GetInstanceListByModuleID(self::ROOMS_GUID) : [];
        if (!$ids) {
            return $line(ADOK_Text::t('ℹ️ No category selected and module Raumstruktur not found. The operator manual follows the object tree.'));
        }
        // Bei mehreren Instanzen zählt eine aktive, gewarnt wird nur, wenn keine aktiv ist
        $active = array_values(array_filter($ids, fn ($i) => (int) IPS_GetInstance($i)['InstanceStatus'] === 102));
        $id = $active[0] ?? $ids[0];
        if (!$active) {
            return $line(ADOK_Text::t('⚠️ Raumstruktur “%s” #%d is not active. Without a selection the operator manual follows the object tree.', IPS_GetName($id), $id));
        }
        $rooms = (int) ($this->lastRun()['rooms'] ?? 0);
        return $line($rooms > 0 && self::objectId((int) $this->ReadPropertyInteger('RoomsRootID')) === 0
            ? ADOK_Text::t('🔗 Rooms come automatically from Raumstruktur “%s” #%d: %d rooms in the last run.', IPS_GetName($id), $id, $rooms)
            : ADOK_Text::t('🔗 Rooms come automatically from Raumstruktur “%s” #%d.', IPS_GetName($id), $id), true);
    }

    /** Räume unter einer Kategorie: Unterkategorien eines Geschosses, sonst die Kategorie selbst. @return string[] */
    private function roomNames(int $root): array
    {
        $categories = fn (int $id) => array_filter(IPS_GetChildrenIDs($id), fn (int $child) => IPS_GetObject($child)['ObjectType'] === 0);
        $names = [];
        foreach ($categories($root) as $id) {
            foreach ($categories($id) ?: [$id] as $room) {
                $names[] = IPS_GetName($room);
            }
        }
        return $names;
    }

    private function filter(): ADOK_SecretFilter
    {
        $keywords = array_filter(array_map('trim', explode(',', $this->ReadPropertyString('ExtraSecretKeywords'))));
        return new ADOK_SecretFilter($this->ReadPropertyBoolean('ShowUsernames'), $keywords, $this->ReadPropertyBoolean('ShowPublicAddresses'));
    }

    private function collect(): array
    {
        $collector = new ADOK_Collector($this->filter(), $this->ReadPropertyBoolean('IncludeConfig'), self::MODULE_GUID);
        return $collector->collect(self::objectId($this->ReadPropertyInteger('RootID')), (string) ($this->library()['Version'] ?? ''), [$this->InstanceID]);
    }

    /** Die Konsole speichert „Kein(e)“ als 1, die oberste Ebene ist 0. Beides ist kein auswählbares Gerät. */
    private static function objectId(int $id): int
    {
        return $id > 1 ? $id : 0;
    }

    /** Räume: gewählte Kategorie, sonst das Modul Raumstruktur, sonst null (Renderer gliedert nach dem Objektbaum). */
    private function rooms(array $snapshot): ?array
    {
        $root = self::objectId($this->ReadPropertyInteger('RoomsRootID'));
        if ($root > 0) {
            return ADOK_Rooms::fromCategory($snapshot, $root) ?: null;
        }
        if (!function_exists('RAUM_GetStructure')) {
            return null;
        }
        $structures = [];
        foreach (IPS_GetInstanceListByModuleID(self::ROOMS_GUID) as $id) {
            try {
                $structures[] = json_decode((string) @RAUM_GetStructure($id), true);
            } catch (Throwable $e) {
                $this->LogMessage(ADOK_Text::t('Raumstruktur #%d not readable: %s', $id, $e->getMessage()), KL_WARNING);
            }
        }
        return ADOK_Rooms::fromStructures($snapshot, $structures) ?: null;
    }

    /** Von Hand gepflegte Zeilen der Stückliste, siehe ADOK_Parts. */
    private function parts(): array
    {
        $rows = json_decode($this->ReadPropertyString('Parts'), true);
        return array_map(
            fn ($r) => ['id' => self::objectId((int) ($r['ObjectID'] ?? 0)), 'vendor' => trim((string) ($r['Vendor'] ?? '')), 'model' => trim((string) ($r['Model'] ?? '')), 'count' => (int) ($r['Count'] ?? 1)],
            array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'))
        );
    }

    /** @return array<int, array{id:int, text:string}> */
    private function keyDevices(): array
    {
        $rows = json_decode($this->ReadPropertyString('KeyDevices'), true);
        return array_map(
            fn ($r) => ['id' => self::objectId((int) ($r['ObjectID'] ?? 0)), 'text' => (string) ($r['Text'] ?? '')],
            array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'))
        );
    }

    private function branding(): array
    {
        $logo = '';
        $raw = $this->ReadPropertyString('Logo'); // SelectFile liefert den Inhalt base64-kodiert
        if ($raw !== '') {
            $bin = base64_decode($raw, true);
            if ($bin !== false) {
                $logo = ADOK_Renderer::logoDataUri($bin);
            }
        }
        return [
            'company'  => $this->ReadPropertyString('CompanyName'),
            'address'  => $this->ReadPropertyString('CompanyAddress'),
            'contact'  => $this->ReadPropertyString('CompanyContact'),
            'logo'     => $logo,
            'plant'    => $this->ReadPropertyString('PlantName'),
            'location' => $this->ReadPropertyString('PlantLocation'),
            'operator' => $this->ReadPropertyString('Operator'),
            'notes'    => $this->ReadPropertyString('Notes'),
        ];
    }

    private function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    private function logoHint(bool $ok): string
    {
        return $ok ? '' : ' ' . ADOK_Text::t('The logo could not be included in the PDF, please provide it as JPEG.');
    }

    /** Eigene HTML-Dateien früherer Fassungen entfernen, sie würden auf altem Stand stehen bleiben. */
    private function discard(array $idents): void
    {
        foreach ($idents as $ident) {
            $mid = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($mid !== false && IPS_MediaExists($mid)) {
                IPS_DeleteMedia($mid, true);
            }
        }
    }

    /** Legt den Inhalt als Medienobjekt unter der Instanz ab. */
    private function store(string $ident, string $name, string $ext, string $content): void
    {
        $mid = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        if ($mid === false || !IPS_MediaExists($mid)) {
            $mid = IPS_CreateMedia(self::MEDIA_DOCUMENT);
            IPS_SetParent($mid, $this->InstanceID);
            IPS_SetIdent($mid, $ident);
            IPS_SetName($mid, $name);
            IPS_SetMediaFile($mid, 'media/' . $mid . '.' . $ext, false);
        }
        IPS_SetMediaContent($mid, base64_encode($content));
    }
}
