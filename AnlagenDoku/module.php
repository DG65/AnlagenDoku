<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/Text.php';
require_once __DIR__ . '/../libs/FormPanels.php';
require_once __DIR__ . '/../libs/SecretFilter.php';
require_once __DIR__ . '/../libs/Collector.php';
require_once __DIR__ . '/../libs/Analyzer.php';
require_once __DIR__ . '/../libs/Rooms.php';
require_once __DIR__ . '/../libs/Parts.php';
require_once __DIR__ . '/../libs/Guide.php';
require_once __DIR__ . '/../libs/Pdf.php';
require_once __DIR__ . '/../libs/Renderer.php';
require_once __DIR__ . '/../libs/Differ.php';

class AnlagenDoku extends IPSModule
{
    use ADOK_FormPanels;

    private const LIBRARY_GUID = '{0EDBCDCD-E192-4E33-A2C9-6E0DCD47FF1D}';
    private const REPO_URL = 'https://github.com/DG65/AnlagenDoku';
    /** Leer bis zur Veröffentlichung. Ist der Forum-Thread eingetragen, erscheint der Feedback-Hinweis im Formular. */
    private const FORUM_URL = '';
    private const MEDIA_DOCUMENT = 5;
    private const MODULE_GUID = '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}';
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
        $this->RegisterPropertyString('ExtraSecretKeywords', '');
        $this->RegisterPropertyString('ExportDir', '');
        $this->RegisterPropertyBoolean('CreatePdf', true);
        $this->RegisterPropertyInteger('RoomsRootID', 1);
        $this->RegisterPropertyString('KeyDevices', '[]');
        $this->RegisterPropertyString('Parts', '[]');

        $this->registerPanels();
        $this->RegisterAttributeString('BaselineSchema', ''); // Aufbau, in dem der Übergabestand gespeichert wurde
        $this->RegisterAttributeString('LastRun', '{}'); // Ergebnis des letzten Laufs für die Statuszeilen im Formular
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $dir = trim((string) $this->ReadPropertyString('ExportDir'));
        $this->SetStatus($dir !== '' && (!is_dir($dir) || !is_writable($dir)) ? 201 : 102);
    }

    public function GetConfigurationForm(): string
    {
        $this->useTexts();
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $form['elements'] = array_values(array_filter(array_merge(
            [$this->purposePanel(), $this->docPanel()],
            $this->arrangePanels($form['elements']),
            [$this->forumPanel(), $this->licensePanel()]
        )));
        $set = [
            'RoomsStatus'    => $this->roomsStatus((int) $this->ReadPropertyInteger('RoomsRootID')),
            'RunStatus'      => ['caption' => $this->runStatus()],
            'BaselineStatus' => ['caption' => $this->baselineStatus()],
            'ExportDirHere'  => ['caption' => ADOK_Text::t('ℹ️ On this system (%s): %s', IPS_GetKernelPlatform(), IPS_GetKernelDir() . 'doku')],
        ];
        $fill = function (array &$items) use (&$fill, $set): void {
            foreach ($items as &$item) {
                $item = array_merge($item, $set[$item['name'] ?? ''] ?? []);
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
        if ($Ident !== 'RoomsStatus') {
            throw new Exception('Invalid ident: ' . $Ident);
        }
        // Zeile folgt der Auswahl im offenen Formular, nicht dem gespeicherten Stand
        $this->useTexts();
        foreach ($this->roomsStatus((int) $Value) as $field => $value) {
            $this->UpdateFormField('RoomsStatus', $field, $value);
        }
    }

    /** Erzeugt Technik- und Betreiber-Doku. */
    public function Generate(): bool
    {
        return $this->run(fn () => $this->generateDocs());
    }

    /** Speichert den aktuellen Stand als Übergabestand. */
    public function SaveBaseline(): bool
    {
        return $this->run(fn () => $this->saveState());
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
        }
    }

    private function generateDocs(): bool
    {
        $snapshot = $this->collect();
        $rooms = $this->rooms($snapshot);
        $renderer = new ADOK_Renderer($snapshot, $this->branding(), ['rooms' => $rooms, 'key' => $this->keyDevices(), 'parts' => $this->parts()]);

        $this->store('TechnikDoku', ADOK_Text::t('Technical manual'), 'html', $renderer->renderTechnik($this->ReadPropertyBoolean('IncludeVariables')));
        $this->store('BetreiberDoku', ADOK_Text::t('Operator manual'), 'html', $renderer->renderBetreiber());

        $hint = '';
        if ($this->ReadPropertyBoolean('CreatePdf')) {
            try {
                $pdf = $renderer->renderBetreiberPdf($logoOk);
            } catch (Throwable $e) {
                return $this->report(false, ADOK_Text::t('The HTML documents have been created, but the PDF of the operator manual failed: %s', $e->getMessage()));
            }
            $this->store('BetreiberPdf', ADOK_Text::t('Operator manual (PDF)'), 'pdf', $pdf);
            $hint = $logoOk ? '' : ' ' . ADOK_Text::t('The logo could not be included in the PDF, please provide it as JPEG.');
        }

        if ($rooms === null) {
            $hint .= ' ' . ADOK_Text::t('No rooms found, the operator manual follows the object tree. The category with the rooms can be selected under “Operator manual”.');
        }

        $this->WriteAttributeString('LastRun', $this->encode(['time' => time(), 'rooms' => $rooms === null ? 0 : count($rooms)]));
        $masked = array_sum($snapshot['filterLog']);
        return $this->report(true, ADOK_Text::t('Documentation created: %d objects, %d fields filtered. The documents are stored as media objects below this instance.', count($snapshot['objects']), $masked) . $hint);
    }

    private function saveState(): bool
    {
        $snapshot = $this->collect();
        $this->store('Baseline', ADOK_Text::t('Handover state'), 'json', $this->encode($snapshot));
        $this->WriteAttributeString('BaselineSchema', (string) ADOK_Collector::SCHEMA);
        return $this->report(true, ADOK_Text::t('Handover state of %s saved.', date(ADOK_Text::t('Y-m-d H:i'), $snapshot['meta']['created'])));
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
        // Aktuellen Stand wie den gespeicherten durch JSON schicken, damit Typen vergleichbar sind
        $new = json_decode($this->encode($this->collect()), true);
        $diff = ADOK_Differ::diff($old, $new);

        $renderer = new ADOK_Renderer($new, $this->branding());
        $this->store('Aenderungsbericht', ADOK_Text::t('Change report'), 'html', $renderer->renderDiff($diff));
        return $this->report(true, ADOK_Text::t('Change report created: %d new, %d removed, %d changed.', count($diff['added']), count($diff['removed']), count($diff['changed'])));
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
            $isCategory = fn (int $id) => IPS_GetObject($id)['ObjectType'] === 0;
            $rooms = 0;
            foreach (array_filter(IPS_GetChildrenIDs($root), $isCategory) as $id) {
                $rooms += count(array_filter(IPS_GetChildrenIDs($id), $isCategory)) ?: 1;
            }
            return $line($rooms > 0
                ? ADOK_Text::t('✏️ Own selection “%s”: %d rooms.', IPS_GetName($root), $rooms)
                : ADOK_Text::t('⚠️ “%s” contains no subcategories, so there are no rooms.', IPS_GetName($root)));
        }
        $ids = IPS_ModuleExists(self::ROOMS_GUID) ? IPS_GetInstanceListByModuleID(self::ROOMS_GUID) : [];
        if (!$ids) {
            return $line(ADOK_Text::t('ℹ️ No category selected and module Raumstruktur not found. The operator manual follows the object tree.'));
        }
        $id = $ids[0];
        if ((int) IPS_GetInstance($id)['InstanceStatus'] !== 102) {
            return $line(ADOK_Text::t('⚠️ Raumstruktur “%s” #%d is not active. Without a selection the operator manual follows the object tree.', IPS_GetName($id), $id));
        }
        $rooms = (int) ($this->lastRun()['rooms'] ?? 0);
        return $line($rooms > 0 && self::objectId((int) $this->ReadPropertyInteger('RoomsRootID')) === 0
            ? ADOK_Text::t('🔗 Rooms come automatically from Raumstruktur “%s” #%d: %d rooms in the last run.', IPS_GetName($id), $id, $rooms)
            : ADOK_Text::t('🔗 Rooms come automatically from Raumstruktur “%s” #%d.', IPS_GetName($id), $id), true);
    }

    private function collect(): array
    {
        $keywords = array_filter(array_map('trim', explode(',', $this->ReadPropertyString('ExtraSecretKeywords'))));
        $filter = new ADOK_SecretFilter($this->ReadPropertyBoolean('ShowUsernames'), $keywords);
        $collector = new ADOK_Collector($filter, $this->ReadPropertyBoolean('IncludeConfig'), self::MODULE_GUID);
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

    /** Legt den Inhalt als Medienobjekt unter der Instanz ab und optional im Exportverzeichnis. */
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

        $dir = rtrim(trim($this->ReadPropertyString('ExportDir')), '/\\');
        if ($dir !== '' && is_dir($dir) && is_writable($dir)) {
            $file = $dir . DIRECTORY_SEPARATOR . date('Y-m-d_Hi') . '_' . $ident . '.' . $ext;
            if (@file_put_contents($file, $content) === false) {
                $this->LogMessage(ADOK_Text::t('Export to %s failed', $file), KL_WARNING);
            }
        }
    }
}
