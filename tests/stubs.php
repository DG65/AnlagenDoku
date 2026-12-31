<?php

declare(strict_types=1);

/**
 * Minimale Nachbildung der benötigten Symcon-Funktionen auf Basis von $GLOBALS['FX'].
 * Nur für Entwicklung und Test außerhalb von Symcon.
 */
const KL_WARNING = 10204;

function fx(): array { return $GLOBALS['FX']; }
function IPS_GetObjectList(): array { return array_merge(array_keys(fx()['objects']), fx()['vanished'] ?? []); }
function IPS_GetObject(int $id): array { return fx()['objects'][$id]; }
function IPS_GetInstanceList(): array { return array_keys(fx()['instances']); }
function IPS_GetMediaList(): array { return array_keys(fx()['media']); }
function IPS_GetName(int $id): string { return fx()['objects'][$id]['ObjectName']; }
function IPS_ObjectExists(int $id): bool { return isset(fx()['objects'][$id]); }
function IPS_GetChildrenIDs(int $id): array
{
    $out = [];
    foreach (fx()['objects'] as $oid => $o) {
        if ($o['ParentID'] === $id && $oid !== 0) {
            $out[] = $oid;
        }
    }
    return $out;
}
function IPS_GetLocation(int $id): string
{
    $parts = [];
    while ($id !== 0) {
        array_unshift($parts, fx()['objects'][$id]['ObjectName']);
        $id = fx()['objects'][$id]['ParentID'];
    }
    return implode('\\', $parts);
}
function IPS_GetInstance(int $id): array
{
    $i = fx()['instances'][$id];
    $guid = $i['ModuleInfo']['ModuleID'];
    $m = fx()['modules'][$guid] ?? ['ModuleName' => 'Unbekannt', 'ModuleType' => 3];
    $i['ModuleInfo'] = ['ModuleID' => $guid, 'ModuleName' => $m['ModuleName'], 'ModuleType' => $m['ModuleType']];
    return $i;
}
function IPS_GetConfiguration(int $id): string { $GLOBALS['QUERIED'][$id] = true; return json_encode(fx()['config'][$id] ?? []); }
function IPS_GetConfigurationForm(int $id): string
{
    $GLOBALS['FORMS'][$id] = true;
    $GLOBALS['QUERIED'][$id] = true;
    if (isset(fx()['formDelay'][$id])) {
        usleep((int) (fx()['formDelay'][$id] * 1e6));
    }
    $raw = fx()['formRaw'][$id] ?? null; // Rohantwort, z. B. '' oder Exception
    if ($raw instanceof Throwable) {
        throw $raw;
    }
    return $raw ?? json_encode((fx()['forms'][$id] ?? []) ?: ['elements' => []]);
}
function IPS_Translate(int $id, string $text): string { return fx()['translate'][$text] ?? $text; }
function IPS_GetReferenceList(int $id): array { return fx()['refs'][$id] ?? []; }
function IPS_GetVariable(int $id): array { return fx()['variables'][$id]; }
function IPS_GetScript(int $id): array { return fx()['scripts'][$id]; }
function IPS_GetScriptContent(int $id): string { return fx()['scriptContent'][$id] ?? ''; }
function IPS_GetEvent(int $id): array { return fx()['events'][$id]; }
function IPS_GetLink(int $id): array { return fx()['links'][$id]; }
function IPS_GetMedia(int $id): array { return fx()['media'][$id]; }
function IPS_GetLibraryList(): array { return array_keys(fx()['libraries']); }
function IPS_LibraryExists(string $id): bool { return isset(fx()['libraries'][$id]); }
function IPS_GetLibrary(string $id): array { return fx()['libraries'][$id]; }
function IPS_GetLibraryModules(string $id): array
{
    return array_keys(array_filter(fx()['modules'], fn ($m) => $m['LibraryID'] === $id));
}
function IPS_ModuleExists(string $id): bool { return isset(fx()['modules'][$id]); }
function IPS_GetModule(string $id): array { return fx()['modules'][$id]; }
function GetValue(int $id) { return fx()['values'][$id] ?? ''; }
function IPS_GetInstanceListByModuleID(string $guid): array
{
    return array_keys(array_filter(fx()['instances'], fn ($i) => $i['ModuleInfo']['ModuleID'] === $guid));
}
function AC_GetAggregationVariables(int $id, bool $datesAsString): array { return fx()['archive']; }
function IPS_GetKernelVersion(): string { return $GLOBALS['KERNEL_VERSION'] ?? '8.1'; }
function IPS_GetKernelDir(): string { return '/var/lib/symcon/'; }
function IPS_GetKernelPlatform(): string { return 'Ubuntu (Beispiel)'; }
function IPS_GetLimitVariables(): int { return 1000; }
function IPS_GetLimitWebFront(): int { return 0; }
function IPS_GetDemoExpiration(): int { return 0; }
function IPS_GetSubscriptionExpiration(): int { return mktime(0, 0, 0, 12, 8, 2029); }
function ZW_GetInformation(int $id): string { return fx()['zwave'][$id] ?? ''; }
function IVD_GetLicense(int $id): string { return fx()['viewLicense'] ?? ''; }
function IPS_GetKernelDate(): int { return mktime(0, 0, 0, 11, 3, 2026); }

// Medien und Objektverwaltung für module.php
function IPS_GetObjectIDByIdent(string $ident, int $parent)
{
    foreach (fx()['objects'] as $id => $o) {
        if ($o['ParentID'] === $parent && $o['ObjectIdent'] === $ident) {
            return $id;
        }
    }
    return false;
}
function IPS_MediaExists(int $id): bool { return isset(fx()['media'][$id]); }
function IPS_CreateMedia(int $type): int
{
    $id = $GLOBALS['FX']['nextId']++;
    $GLOBALS['FX']['objects'][$id] = ['ObjectID' => $id, 'ObjectType' => 5, 'ObjectName' => 'Medium', 'ParentID' => 0, 'ObjectInfo' => '',
        'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
    $GLOBALS['FX']['media'][$id] = ['MediaType' => $type, 'MediaFile' => '', 'MediaSize' => 0, 'MediaUpdated' => 0];
    return $id;
}
function IPS_SetParent(int $id, int $parent): bool { $GLOBALS['FX']['objects'][$id]['ParentID'] = $parent; return true; }
function IPS_SetIdent(int $id, string $ident): bool { $GLOBALS['FX']['objects'][$id]['ObjectIdent'] = $ident; return true; }
function IPS_SetName(int $id, string $name): bool { $GLOBALS['FX']['objects'][$id]['ObjectName'] = $name; return true; }
function IPS_SetMediaFile(int $id, string $file, bool $exists): bool { $GLOBALS['FX']['media'][$id]['MediaFile'] = $file; return true; }
function IPS_SetMediaContent(int $id, string $b64): bool
{
    $GLOBALS['FX']['mediaContent'][$id] = $b64;
    $GLOBALS['FX']['media'][$id]['MediaUpdated'] = time();
    $GLOBALS['FX']['media'][$id]['MediaSize'] = strlen(base64_decode($b64));
    return true;
}
function IPS_DeleteMedia(int $id, bool $file): bool { unset($GLOBALS['FX']['media'][$id], $GLOBALS['FX']['mediaContent'][$id], $GLOBALS['FX']['objects'][$id]); return true; }
function IPS_GetMediaContent(int $id): string { return fx()['mediaContent'][$id]; }

/** Deutsche Fassung aus locale.json, wie Translate() auf einem deutschen System */
function adok_german(string $text): string
{
    static $de = null;
    $de = $de ?? json_decode((string) file_get_contents(__DIR__ . '/../AnlagenDoku/locale.json'), true)['translations']['de'];
    return $de[$text] ?? $text;
}

class IPSModule
{
    protected int $InstanceID;
    private array $props = [];
    public int $status = 0;

    public function __construct(int $id) { $this->InstanceID = $id; }
    public function Create() {}
    public function ApplyChanges() {}
    public function setProps(array $p): void { $this->props = $p + $this->props; }
    protected function RegisterPropertyString(string $n, string $d) { $this->props[$n] = $d; }
    protected function RegisterPropertyInteger(string $n, int $d) { $this->props[$n] = $d; }
    protected function RegisterPropertyBoolean(string $n, bool $d) { $this->props[$n] = $d; }
    protected function ReadPropertyString(string $n) { return (string) $this->props[$n]; }
    protected function ReadPropertyInteger(string $n) { return (int) $this->props[$n]; }
    protected function ReadPropertyBoolean(string $n) { return (bool) $this->props[$n]; }
    private array $attributes = [];
    /** Aufrufe von UpdateFormField und ReloadForm */
    public array $formUpdates = [];
    public string $language = 'de';
    protected function RegisterAttributeString(string $n, string $d) { $this->attributes[$n] = $d; }
    protected function RegisterAttributeBoolean(string $n, bool $d) { $this->attributes[$n] = $d; }
    protected function RegisterAttributeInteger(string $n, int $d) { $this->attributes[$n] = $d; }
    protected function ReadAttributeInteger(string $n) { return (int) $this->attributes[$n]; }
    protected function WriteAttributeInteger(string $n, int $v) { $this->attributes[$n] = $v; }
    protected function ReadAttributeString(string $n) { return $this->attributes[$n]; }
    protected function ReadAttributeBoolean(string $n) { return $this->attributes[$n]; }
    protected function WriteAttributeString(string $n, string $v) { $this->attributes[$n] = $v; }
    protected function WriteAttributeBoolean(string $n, bool $v) { $this->attributes[$n] = $v; }
    protected function UpdateFormField(string $n, string $p, $v) { $this->formUpdates[] = [$n, $p, $v]; }
    protected function ReloadForm() { $this->formUpdates[] = ['ReloadForm']; }
    public function Translate(string $t): string { return $this->language === 'de' ? adok_german($t) : $t; }
    private array $buffers = [];
    protected function SetBuffer(string $n, string $v) { $this->buffers[$n] = $v; }
    protected function GetBuffer(string $n) { return $this->buffers[$n] ?? ''; }
    protected function SetStatus(int $s) { $this->status = $s; }
    protected function LogMessage(string $m, int $t) { fwrite(STDERR, "LOG: $m\n"); }
}
