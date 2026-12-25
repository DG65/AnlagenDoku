<?php

declare(strict_types=1);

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
    private const VERSION = '0.1';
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
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $dir = trim($this->ReadPropertyString('ExportDir'));
        $this->SetStatus($dir !== '' && (!is_dir($dir) || !is_writable($dir)) ? 201 : 102);
    }

    /** Erzeugt Technik- und Betreiber-Doku. */
    public function Generate(): bool
    {
        $snapshot = $this->collect();
        $rooms = $this->rooms($snapshot);
        $renderer = new ADOK_Renderer($snapshot, $this->branding(), ['rooms' => $rooms, 'key' => $this->keyDevices(), 'parts' => $this->parts()]);

        $this->store('TechnikDoku', 'Technik-Doku', 'html', $renderer->renderTechnik($this->ReadPropertyBoolean('IncludeVariables')));
        $this->store('BetreiberDoku', 'Betreiber-Doku', 'html', $renderer->renderBetreiber());

        $hint = '';
        if ($this->ReadPropertyBoolean('CreatePdf')) {
            try {
                $pdf = $renderer->renderBetreiberPdf($logoOk);
            } catch (Throwable $e) {
                return $this->report(false, 'Die HTML-Dokumente sind erzeugt, das PDF der Betreiber-Doku ist fehlgeschlagen: ' . $e->getMessage());
            }
            $this->store('BetreiberPdf', 'Betreiber-Doku (PDF)', 'pdf', $pdf);
            $hint = $logoOk ? '' : ' Das Logo konnte nicht ins PDF übernommen werden, bitte als JPEG hinterlegen.';
        }

        if ($rooms === null) {
            $hint .= ' Keine Räume gefunden, die Betreiber-Doku ist nach dem Objektbaum gegliedert. Unter „Betreiber-Doku“ lässt sich die Raumkategorie auswählen.';
        }

        $masked = array_sum($snapshot['filterLog']);
        return $this->report(true, 'Doku erzeugt: ' . count($snapshot['objects']) . ' Objekte, ' . $masked . ' Felder gefiltert. '
            . 'Die Dokumente liegen als Medienobjekte unter dieser Instanz.' . $hint);
    }

    /** Speichert den aktuellen Stand als Übergabestand. */
    public function SaveBaseline(): bool
    {
        $snapshot = $this->collect();
        $this->store('Baseline', 'Übergabestand', 'json', $this->encode($snapshot));
        return $this->report(true, 'Übergabestand vom ' . date('d.m.Y H:i', $snapshot['meta']['created']) . ' gespeichert.');
    }

    /** Vergleicht den Übergabestand mit dem aktuellen Stand. */
    public function GenerateDiff(): bool
    {
        $mid = @IPS_GetObjectIDByIdent('Baseline', $this->InstanceID);
        if ($mid === false || !IPS_MediaExists($mid)) {
            return $this->report(false, 'Kein Übergabestand vorhanden. Bitte zuerst „Übergabestand festschreiben“.');
        }
        $old = json_decode((string) base64_decode(IPS_GetMediaContent($mid)), true);
        if (!is_array($old) || ($old['meta']['schema'] ?? 0) !== ADOK_Collector::SCHEMA) {
            return $this->report(false, 'Übergabestand ist nicht lesbar oder stammt aus einer anderen Modulversion.');
        }
        // Aktuellen Stand wie den gespeicherten durch JSON schicken, damit Typen vergleichbar sind
        $new = json_decode($this->encode($this->collect()), true);
        $diff = ADOK_Differ::diff($old, $new);

        $renderer = new ADOK_Renderer($new, $this->branding());
        $this->store('Aenderungsbericht', 'Änderungsbericht', 'html', $renderer->renderDiff($diff));
        return $this->report(true, 'Änderungsbericht erzeugt: ' . count($diff['added']) . ' neu, ' . count($diff['removed']) . ' entfernt, ' . count($diff['changed']) . ' geändert.');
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
        $this->SetBuffer('LastMessage', $message);
        if (!$ok) {
            $this->LogMessage($message, KL_WARNING);
        }
        return $ok;
    }

    private function collect(): array
    {
        $keywords = array_filter(array_map('trim', explode(',', $this->ReadPropertyString('ExtraSecretKeywords'))));
        $filter = new ADOK_SecretFilter($this->ReadPropertyBoolean('ShowUsernames'), $keywords);
        $collector = new ADOK_Collector($filter, $this->ReadPropertyBoolean('IncludeConfig'), self::MODULE_GUID);
        return $collector->collect(self::objectId($this->ReadPropertyInteger('RootID')), self::VERSION, [$this->InstanceID]);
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
                $this->LogMessage('Raumstruktur #' . $id . ' nicht lesbar: ' . $e->getMessage(), KL_WARNING);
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
                $this->LogMessage('Export nach ' . $file . ' fehlgeschlagen', KL_WARNING);
            }
        }
    }
}
