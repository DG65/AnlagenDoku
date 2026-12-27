<?php

declare(strict_types=1);

/**
 * Sammelt den Stand der Installation in ein Array (Snapshot).
 * Einzige Stelle neben module.php, die IPS_*-Funktionen aufruft.
 * Geheimnisse werden hier gefiltert, der Snapshot ist danach frei davon.
 */
class ADOK_Collector
{
    public const SCHEMA = 3;
    public const ARCHIVE_GUID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    public const IPSVIEW_GUID = '{62BF2392-753F-444F-B4B4-C6F657A22CD4}'; // IPSViewDesigner

    private const ADDRESS_KEY = '/^(host|hostname|ip|ipaddress|address|adresse|url|uri|port|baudrate|readaddress|writeaddress|deviceid|unitid|unit|slaveid|stationid|topic|mqtttopic|basetopic|serial(number)?|mac(address)?|channel|kanal|groupaddress|busaddress|nodeid)$/i';

    private array $statusTexts = []; // je Instanz mit schon gelesenem Formular: Status => Text
    private ADOK_SecretFilter $filter;
    private bool $withConfig;
    /**
     * Ab dieser Dauer gilt eine Abfrage als blockiert. Symcon wartet bis zu 30 s auf eine belegte Instanz,
     * Konfiguratoren mit Netzsuche brauchen dagegen normal um 5 s (gemessen am 24.12.2026).
     */
    private const SLOW_SECONDS = 15.0;
    /** So viele blockierte Abfragen, dann werden keine weiteren Instanzen mehr befragt */
    private const MAX_BLOCKED = 2;

    private const MATTER_DEVICE = '{72390BA3-67DD-40E1-B907-ECC7889DB620}';
    private const MATTER_CONFIGURATOR = '{6740C65A-8DBA-E62B-25CE-52C855225B70}';

    public const NOTE_OWN = 'own instance, not queried';
    public const NOTE_FORM = 'form not readable, password fields not recognizable';
    public const NOTE_CONFIG = 'configuration not readable';
    public const NOTE_BLOCKED = 'not queried because several instances were blocked before';

    /** Modul-GUID, deren Instanzen nie befragt werden (sie könnten gerade selbst sammeln und sich gegenseitig blockieren) */
    private string $ownModule;
    private float $slowSeconds;
    private int $blocked = 0;
    /** @var array<string,string> Herstellerangabe je Modul */
    private array $vendors = [];

    /** Feld- bzw. Variablennamen (klein geschrieben) mit Angaben zum Gerät */
    private const PRODUCT_FIELDS = [
        'manufacturer' => 'vendor', 'hersteller' => 'vendor', 'vendor' => 'vendor',
        'model' => 'model', 'modell' => 'model', 'modelid' => 'model',
        'serial' => 'serial', 'serialid' => 'serial', 'serialnumber' => 'serial', 'seriennummer' => 'serial',
        'firmware' => 'firmware', 'firmwareversion' => 'firmware', 'firmware-version' => 'firmware',
    ];
    /** Idents von Batteriestand (in Prozent) und Warnung bei schwacher Batterie */
    private const BATTERY_LEVEL = '/^(battery|batteryvariable|battery_?level|.*BatPercentRemaining|.*battery_percent)$/i';
    private const BATTERY_LOW = '/^(battery_?low|batterylowvariable|low_?bat(tery)?)$/i';
    /** Ladezustand oder Gesundheit eines Stromspeichers, Grenzwerte und Sollwerte (soc_min …) gehören nicht dazu */
    private const STORAGE_IDENT = '/^(v_)?(bat(tery|terie)?_?\d*_?)?(soc|soh)(_sys)?$|^state_?of_?(charge|health)$/i';
    private const STORAGE_NAME = '/^((bat\S*|akku|speicher)\s*\d*\s*-?\s*)?(soc|soh|ladezustand|ladestand|state of charge)( \(?%\)?)?$/iu';
    private int $formQueries = 0;
    /** @var array<string, array{fields: array<string,bool>, pw: array<string,bool>}> Felder je Modul, aus bereits gelesenen Formularen */
    private array $forms = [];

    public function __construct(ADOK_SecretFilter $filter, bool $withConfig = true, string $ownModule = '', float $slowSeconds = self::SLOW_SECONDS)
    {
        $this->slowSeconds = $slowSeconds;
        $this->ownModule = $ownModule;
        $this->filter = $filter;
        $this->withConfig = $withConfig;
    }

    /**
     * @param int   $rootId        Startobjekt, 0 = gesamte Installation
     * @param int[] $excludeBelow  Objekte, deren Kinder ausgelassen werden (eigene Ausgabedateien)
     */
    public function collect(int $rootId = 0, string $generatorVersion = '', array $excludeBelow = []): array
    {
        $allIds = IPS_GetObjectList();
        $idSet = array_fill_keys($allIds, true);
        if ($rootId > 0 && !isset($idSet[$rootId])) {
            $rootId = 0; // Startobjekt existiert nicht mehr
        }
        $scope = $this->scope($rootId, $allIds);
        foreach ($excludeBelow as $ex) {
            foreach (array_keys($this->scope((int) $ex, $allIds)) as $sub) {
                if ($sub !== (int) $ex) {
                    unset($scope[$sub]);
                }
            }
        }

        $this->blocked = 0;
        $this->formQueries = 0;
        $this->forms = [];
        $snap = [
            'meta' => [
                'schema'    => self::SCHEMA,
                'created'   => time(),
                'generator' => $generatorVersion,
                'root'      => $rootId,
                'rootName'  => $rootId > 0 ? $this->filter->filterName(IPS_GetName($rootId)) : '',
            ],
            'system'    => $this->system(),
            'libraries' => [],
            'objects'   => [],
            'instances' => [],
            'variables' => [],
            'scripts'   => [],
            'events'    => [],
            'links'     => [],
            'media'     => [],
            'archive'   => ['instanceId' => 0, 'variables' => []],
            'filterLog' => [],
        ];

        foreach (array_keys($scope) as $id) {
            // Kurzlebige Objekte (z. B. von einem Skript angelegt) können seit dem Auflisten verschwunden sein
            if ($id !== 0 && !IPS_ObjectExists($id)) {
                continue;
            }
            $o = IPS_GetObject($id);
            $snap['objects'][$id] = [
                'id'       => $id,
                'type'     => (int) $o['ObjectType'],
                'name'     => $this->filter->filterName((string) $o['ObjectName']),
                'parent'   => (int) $o['ParentID'],
                'ident'    => $this->filter->filterName((string) ($o['ObjectIdent'] ?? '')),
                'info'     => $this->filter->filterText((string) ($o['ObjectInfo'] ?? '')),
                'position' => (int) ($o['ObjectPosition'] ?? 0),
                'hidden'   => (bool) ($o['ObjectIsHidden'] ?? false),
                'disabled' => (bool) ($o['ObjectIsDisabled'] ?? false),
                'location' => $id === 0 ? '' : $this->filter->filterName((string) IPS_GetLocation($id)),
            ];
            switch ((int) $o['ObjectType']) {
                case 1:
                    $snap['instances'][$id] = $this->instance($id);
                    break;
                case 2:
                    $snap['variables'][$id] = $this->variable($id);
                    break;
                case 3:
                    $snap['scripts'][$id] = $this->script($id, $idSet);
                    break;
                case 4:
                    $snap['events'][$id] = $this->event($id);
                    break;
                case 5:
                    $m = IPS_GetMedia($id);
                    $snap['media'][$id] = [
                        'type' => (int) ($m['MediaType'] ?? 0),
                        'file' => basename((string) ($m['MediaFile'] ?? '')),
                        'size' => (int) ($m['MediaSize'] ?? 0),
                    ];
                    break;
                case 6:
                    $l = IPS_GetLink($id);
                    $snap['links'][$id] = ['target' => (int) ($l['TargetID'] ?? 0)];
                    break;
            }
        }

        // Verbindungskette: Eltern-Instanzen außerhalb des Startobjekts nachziehen
        if ($rootId > 0) {
            $todo = array_column($snap['instances'], 'connectionId');
            while ($todo) {
                $cid = (int) array_pop($todo);
                if ($cid <= 0 || isset($snap['instances'][$cid]) || !isset($idSet[$cid]) || !IPS_ObjectExists($cid)) {
                    continue;
                }
                $o = IPS_GetObject($cid);
                $snap['objects'][$cid] = [
                    'id' => $cid, 'type' => 1, 'name' => $this->filter->filterName((string) $o['ObjectName']), 'parent' => (int) $o['ParentID'],
                    'ident' => '', 'info' => '', 'position' => 0, 'hidden' => false, 'disabled' => false,
                    'location' => $this->filter->filterName((string) IPS_GetLocation($cid)), 'outOfScope' => true,
                ];
                $snap['instances'][$cid] = $this->instance($cid);
                $todo[] = $snap['instances'][$cid]['connectionId'];
            }
        }

        $this->fillConfigs($snap['instances']);
        $this->fillStatus($snap['instances']);
        $this->fillProducts($snap);
        $this->fillZWave($snap['instances']);
        $this->fillMatter($snap['instances']);
        $this->fillBatteries($snap);
        $this->fillStorages($snap);
        $snap['meta']['formQueries'] = $this->formQueries;
        $snap['libraries'] = $this->libraries();
        $snap['archive'] = $this->archive($snap['variables']);
        foreach ($snap['archive']['variables'] as $vid => $a) {
            if (isset($snap['variables'][$vid])) {
                $snap['variables'][$vid]['logged'] = true;
            }
        }
        $snap['filterLog'] = $this->filter->getLog();
        return $snap;
    }

    /** @return array<int,bool> */
    private function scope(int $rootId, array $allIds): array
    {
        if ($rootId <= 0) {
            return array_fill_keys($allIds, true);
        }
        if (!in_array($rootId, $allIds, true)) {
            return [];
        }
        $scope = [];
        $stack = [$rootId];
        while ($stack) {
            $id = array_pop($stack);
            if (isset($scope[$id])) {
                continue;
            }
            $scope[$id] = true;
            foreach (@IPS_GetChildrenIDs($id) ?: [] as $c) {
                $stack[] = $c;
            }
        }
        return $scope;
    }

    private function system(): array
    {
        return [
            'kernelVersion' => function_exists('IPS_GetKernelVersion') ? (string) IPS_GetKernelVersion() : '',
            'platform'      => function_exists('IPS_GetKernelPlatform') ? (string) IPS_GetKernelPlatform() : '',
            'kernelDate'    => function_exists('IPS_GetKernelDate') ? (int) IPS_GetKernelDate() : 0,
            'license'       => self::license() + $this->viewLicense(),
        ];
    }

    /** Umfang der Symcon-Lizenz, 0 = unbegrenzt bzw. ohne Ablauf. Lizenznehmer und Lizenzdatei bleiben außen vor. */
    public static function license(): array
    {
        $out = [];
        foreach (['variables' => 'IPS_GetLimitVariables', 'views' => 'IPS_GetLimitWebFront', 'demo' => 'IPS_GetDemoExpiration', 'subscription' => 'IPS_GetSubscriptionExpiration'] as $key => $function) {
            if (function_exists($function)) {
                $out[$key] = (int) $function();
            }
        }
        return $out;
    }

    /**
     * Ende der IPSView-Subskription, 0 = nicht lesbar, leer ohne IPSView. Die Lizenz enthält auch Name und E-Mail,
     * deshalb wird nur das Datum herausgelöst und nichts anderes behalten.
     */
    private function viewLicense(): array
    {
        $ids = IPS_ModuleExists(self::IPSVIEW_GUID) ? IPS_GetInstanceListByModuleID(self::IPSVIEW_GUID) : [];
        if (!$ids) {
            return [];
        }
        $found = !function_exists('IVD_GetLicense') ? null : $this->query(function () use ($ids) {
            preg_match('/<SD>\s*(\d{4})(\d{2})(\d{2})\s*<\/SD>/', (string) IVD_GetLicense($ids[0]), $m);
            return json_encode(array_map('intval', array_slice($m, 1)));
        });
        return ['ipsview' => $found && checkdate($found[1], $found[2], $found[0]) ? (int) mktime(0, 0, 0, $found[1], $found[2], $found[0]) : 0];
    }

    private function instance(int $id): array
    {
        $i = IPS_GetInstance($id);
        $mi = $i['ModuleInfo'] ?? [];
        $own = $this->isOwn((string) ($mi['ModuleID'] ?? ''));

        $refs = [];
        if (!$own && function_exists('IPS_GetReferenceList')) {
            $r = @IPS_GetReferenceList($id);
            if (is_array($r)) {
                $refs = array_values(array_map('intval', $r));
            }
        }

        return [
            'moduleId'     => (string) ($mi['ModuleID'] ?? ''),
            'moduleName'   => (string) ($mi['ModuleName'] ?? ''),
            'moduleType'   => (int) ($mi['ModuleType'] ?? 3),
            'status'       => (int) ($i['InstanceStatus'] ?? 0),
            'connectionId' => (int) ($i['ConnectionID'] ?? 0),
            'changed'      => (int) ($i['InstanceChanged'] ?? 0),
            // füllt fillConfigs()
            'config'       => [],
            'configNote'   => '',
            'statusNote'   => '', // Klartext zum Fehlerstatus, füllt fillStatus()
            'masked'       => [],
            'address'      => '',
            'references'   => $refs,
            'product'      => ['moduleVendor' => $this->moduleVendor((string) ($mi['ModuleID'] ?? ''))],
        ];
    }

    /** Herstellerangabe des Moduls. Leer, wenn das Modul nicht mehr installiert ist. */
    private function moduleVendor(string $guid): string
    {
        if (!array_key_exists($guid, $this->vendors)) {
            $exists = $guid !== '' && (!function_exists('IPS_ModuleExists') || IPS_ModuleExists($guid));
            $m = $exists ? @IPS_GetModule($guid) : null;
            $this->vendors[$guid] = is_array($m) ? trim((string) ($m['Vendor'] ?? '')) : '';
        }
        return $this->vendors[$guid];
    }

    /** Hersteller, Modell, Seriennummer und Firmware aus der gefilterten Konfiguration. */
    private function productFromConfig(array $config): array
    {
        $out = [];
        foreach ($config as $k => $v) {
            $field = self::PRODUCT_FIELDS[strtolower((string) $k)] ?? '';
            if ($field !== '' && !isset($out[$field]) && $this->isProductText($v)) {
                $out[$field] = trim($v);
            }
        }
        return $out;
    }

    /** Dieselben Angaben aus Variablen direkt unter der Instanz; sie sind genauer als die Konfiguration. */
    private function fillProducts(array &$snap): void
    {
        foreach ($snap['variables'] as $vid => $v) {
            $o = $snap['objects'][$vid];
            if ($v['type'] !== 3 || ($snap['instances'][$o['parent']]['moduleType'] ?? 0) !== 3) {
                continue;
            }
            $key = strtolower((string) preg_replace('/^dev_/i', '', $o['ident']));
            $field = self::PRODUCT_FIELDS[$key] ?? self::PRODUCT_FIELDS[mb_strtolower($o['name'])] ?? '';
            if ($field === '') {
                continue;
            }
            $value = $this->filter->filterLabeled($o['name'], (string) @GetValue($vid));
            if ($this->isProductText($value)) {
                $snap['instances'][$o['parent']]['product'][$field] = trim($value);
            }
        }
    }

    /** Z-Wave: Symcon hat die Angaben des Geräts gespeichert, das Gerät selbst wird nicht angefunkt. */
    private function fillZWave(array &$instances): void
    {
        if (!function_exists('ZW_GetInformation')) {
            return;
        }
        foreach ($instances as $id => $i) {
            if ($i['moduleId'] !== ADOK_ZWave::MODULE_GUID || $this->blocked >= self::MAX_BLOCKED) {
                continue;
            }
            $info = $this->query(fn () => ZW_GetInformation($id));
            $this->addProduct($instances[$id], $info ? ADOK_ZWave::product($info) : []);
            // Je Kanal eine Instanz, aber ein Gerät: Gateway und Knotennummer gehören zusammen.
            // 233 bis 255 vergibt Z-Wave nicht an Geräte, dort sind oft ausgebaute Geräte geparkt.
            if (preg_match('/(?:^|, )NodeID: ([1-9]\d*)/', $i['address'], $m) && ((int) $m[1] <= 232 || (int) $m[1] > 255)) {
                $instances[$id]['product']['node'] = $i['connectionId'] . '/' . $m[1];
            }
        }
    }

    /** Matter: Hersteller und Modell stehen nur in der Geräteliste des Konfigurators. */
    private function fillMatter(array &$instances): void
    {
        if (!in_array(self::MATTER_DEVICE, array_column($instances, 'moduleId'), true) || !IPS_ModuleExists(self::MATTER_CONFIGURATOR)) {
            return;
        }
        $walk = function (array $node) use (&$walk, &$instances): void {
            $id = $node['instanceID'] ?? 0;
            if (is_int($id) && ($instances[$id]['moduleId'] ?? '') === self::MATTER_DEVICE) {
                $this->addProduct($instances[$id], ['vendor' => $node['VendorName'] ?? '', 'model' => $node['ProductName'] ?? '']);
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        foreach (IPS_GetInstanceListByModuleID(self::MATTER_CONFIGURATOR) as $cid) {
            if ($this->blocked >= self::MAX_BLOCKED) {
                return;
            }
            $this->formQueries++;
            $walk($this->query(fn () => IPS_GetConfigurationForm($cid)) ?? []);
        }
    }

    /** Vom Funksystem gemeldete Angaben ergänzen. „radio“ merkt, dass der Hersteller nicht vom Modul selbst kommt. */
    private function addProduct(array &$instance, array $found): void
    {
        foreach ($found as $field => $value) {
            $value = is_string($value) ? trim($this->filter->filterText($value)) : '';
            if (($instance['product'][$field] ?? '') === '' && $this->isProductText($value)) {
                $instance['product'][$field] = $value;
                if ($field === 'vendor') {
                    $instance['product']['radio'] = true;
                }
            }
        }
    }

    /** Batteriestand aus Variablen direkt unter der Instanz (Stand zum Zeitpunkt der Erfassung). */
    private function fillBatteries(array &$snap): void
    {
        foreach ($snap['variables'] as $vid => $v) {
            $o = $snap['objects'][$vid];
            if (($snap['instances'][$o['parent']]['moduleType'] ?? 0) !== 3) {
                continue;
            }
            if ($v['type'] === 0 && preg_match(self::BATTERY_LOW, $o['ident'])) {
                $snap['instances'][$o['parent']]['battery']['low'] = (bool) @GetValue($vid);
            } elseif (in_array($v['type'], [1, 2], true) && preg_match(self::BATTERY_LEVEL, $o['ident'])) {
                $raw = (float) @GetValue($vid);
                // Matter meldet in halben Prozent (0 bis 200)
                $level = (int) round(stripos($o['ident'], 'BatPercentRemaining') !== false ? $raw / 2 : $raw);
                if ($level >= 0 && $level <= 100 && $v['updated'] > 0) {
                    $snap['instances'][$o['parent']]['battery']['level'] = $level;
                    $snap['instances'][$o['parent']]['battery']['time'] = $v['updated'];
                }
            }
        }
    }

    /**
     * Geräte, die einen Stromspeicher mitliefern (Hybrid-Wechselrichter). Ohne Batterie melden sie 0 oder gar nichts,
     * deshalb zählt nur ein Wert über 0. Auch ein leerer Speicher hat noch eine Gesundheit (SOH).
     */
    private function fillStorages(array &$snap): void
    {
        foreach ($snap['variables'] as $vid => $v) {
            $o = $snap['objects'][$vid];
            if (!in_array($v['type'], [1, 2], true) || $v['updated'] <= 0 || !(preg_match(self::STORAGE_IDENT, $o['ident']) || preg_match(self::STORAGE_NAME, $o['name']))) {
                continue;
            }
            $dev = ADOK_Rooms::deviceOf($snap, $vid);
            if ($dev > 0 && $snap['instances'][$dev]['moduleType'] === 3 && (float) @GetValue($vid) > 0) {
                $snap['instances'][$dev]['storage'] = true;
            }
        }
    }

    private function isProductText($v): bool
    {
        return is_string($v) && trim($v) !== '' && mb_strlen($v) <= 80 && $v !== ADOK_SecretFilter::MASK
            && !in_array(mb_strtolower(trim($v)), ['auto', 'unknown', 'unbekannt', 'none', 'n/a', '-', '0'], true);
    }

    private function isOwn(string $moduleId): bool
    {
        return $this->ownModule !== '' && strcasecmp($moduleId, $this->ownModule) === 0;
    }

    /**
     * Gefilterte Konfiguration aller Instanzen nachtragen. Konfiguratoren und Discovery kommen zuletzt:
     * Ihre Formulare suchen oft im Netz und sollen den übrigen Instanzen nichts wegnehmen.
     */
    private function fillConfigs(array &$instances): void
    {
        $first = [];
        $last = [];
        foreach ($instances as $id => $i) {
            if (in_array($i['moduleType'], [4, 5], true)) {
                $last[] = $id;
            } else {
                $first[] = $id;
            }
        }
        foreach (array_merge($first, $last) as $id) {
            if ($this->isOwn($instances[$id]['moduleId'])) {
                $instances[$id]['configNote'] = self::NOTE_OWN;
                continue;
            }
            [$raw, $pwFields, $note] = $this->readConfig($id, $instances[$id]['moduleId']);
            $instances[$id]['configNote'] = $note;
            if ($raw === null) {
                continue;
            }
            [$config, $masked] = $this->filter->filterConfig($raw, $pwFields);
            $instances[$id]['masked'] = $masked;
            $instances[$id]['address'] = $this->address($config);
            $instances[$id]['product'] += $this->productFromConfig($config);
            if ($this->withConfig) {
                $instances[$id]['config'] = $config;
            }
        }
    }

    /**
     * Klartext zu Fehlerstatus nachtragen, wie ihn die Konsole zeigt. Er steht im Formular des Moduls.
     * Konfiguratoren und Discovery werden dafür nicht eigens gefragt, ihre Formulare suchen oft im Netz.
     */
    private function fillStatus(array &$instances): void
    {
        foreach ($instances as $id => $i) {
            if ($i['status'] < 200 || $this->isOwn($i['moduleId'])) {
                continue;
            }
            if (!isset($this->statusTexts[$id])) {
                if ($this->blocked >= self::MAX_BLOCKED || in_array($i['moduleType'], [4, 5], true)) {
                    continue;
                }
                $this->formQueries++;
                $this->statusTexts[$id] = self::statusFromForm($this->query(fn () => IPS_GetConfigurationForm($id)));
            }
            $text = $this->statusTexts[$id][$i['status']] ?? '';
            if ($text === '') {
                continue;
            }
            try {
                $local = function_exists('IPS_Translate') ? @IPS_Translate($id, $text) : $text;
            } catch (Throwable $e) {
                $local = $text;
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', is_string($local) && $local !== '' ? $local : $text));
            $instances[$id]['statusNote'] = $this->filter->filterText(mb_strlen($text) > 200 ? mb_substr($text, 0, 199) . '…' : $text);
        }
    }

    /** @return array<int, string> Status => Text */
    private static function statusFromForm(?array $form): array
    {
        $out = [];
        foreach (is_array($form['status'] ?? null) ? $form['status'] : [] as $row) {
            if (is_array($row) && is_numeric($row['code'] ?? null) && is_string($row['caption'] ?? null)) {
                $out[(int) $row['code']] = $row['caption'];
            }
        }
        return $out;
    }

    /**
     * Konfiguration und Passwortfelder einer Instanz. Ohne lesbares Formular gibt es keine Konfiguration,
     * weil die Passwortfelder dann nicht erkennbar sind.
     *
     * Ein Formular aufzubauen kostet die Instanz Zeit und kann weitere Module aufrufen. Deshalb nur, wenn nötig:
     * nicht bei Konfigurationen ohne offenen Text, und nicht, wenn alle Felder schon von einer anderen Instanz
     * desselben Moduls bekannt sind.
     *
     * @return array{0: ?array, 1: string[], 2: string} Konfiguration, Passwortfelder, Grund für das Weglassen
     */
    private function readConfig(int $id, string $moduleId): array
    {
        if ($this->blocked >= self::MAX_BLOCKED) {
            return [null, [], self::NOTE_BLOCKED];
        }
        $raw = $this->query(fn () => IPS_GetConfiguration($id));
        if (!is_array($raw)) {
            return [null, [], self::NOTE_CONFIG];
        }
        if (!$raw) {
            return [[], [], '']; // keine Einstellungen (z. B. Dummy-Modul): Formular nicht nötig, nichts zu melden
        }
        $known = $this->forms[$moduleId] ?? ['fields' => [], 'pw' => []];
        if (!$this->filter->needsForm($raw, $known['fields'])) {
            return [$raw, array_map('strval', array_keys($known['pw'])), ''];
        }
        if ($this->blocked >= self::MAX_BLOCKED) {
            return [null, [], self::NOTE_BLOCKED];
        }
        $this->formQueries++;
        $form = $this->query(fn () => IPS_GetConfigurationForm($id));
        if (!is_array($form) || !is_array($form['elements'] ?? null)) {
            return [null, [], self::NOTE_FORM];
        }
        $this->statusTexts[$id] = self::statusFromForm($form);
        $known['pw'] += array_fill_keys(ADOK_SecretFilter::passwordFieldsFromForm($form), true);
        $known['fields'] += array_fill_keys(ADOK_SecretFilter::fieldNamesFromForm($form), true);
        $this->forms[$moduleId] = $known;
        return [$raw, array_map('strval', array_keys($known['pw'])), ''];
    }

    /** JSON-Abfrage an eine Instanz; Fehler ergeben null, lange Wartezeiten zählen als Blockade. */
    private function query(callable $call): ?array
    {
        $start = microtime(true);
        try {
            $res = json_decode((string) @$call(), true);
        } catch (Throwable $e) {
            $res = null;
        }
        if (microtime(true) - $start >= $this->slowSeconds) {
            $this->blocked++;
        }
        return is_array($res) ? $res : null;
    }

    /** Adresse aus bereits gefilterter Konfiguration ableiten. */
    private function address(array $config): string
    {
        $parts = [];
        foreach ($config as $k => $v) {
            if (!is_scalar($v) || is_bool($v) || $v === '' || $v === ADOK_SecretFilter::MASK) {
                continue;
            }
            if (preg_match(self::ADDRESS_KEY, (string) $k)) {
                $parts[] = $k . ': ' . $v;
            }
        }
        return implode(', ', array_slice($parts, 0, 5));
    }

    private function variable(int $id): array
    {
        $v = IPS_GetVariable($id);
        return [
            'type'          => (int) ($v['VariableType'] ?? 0),
            'profile'       => (string) ($v['VariableProfile'] ?? ''),
            'customProfile' => (string) ($v['VariableCustomProfile'] ?? ''),
            'action'        => (int) ($v['VariableAction'] ?? 0),
            'customAction'  => (int) ($v['VariableCustomAction'] ?? 0),
            'updated'       => (int) ($v['VariableUpdated'] ?? 0),
            'logged'        => false,
        ];
    }

    private function script(int $id, array $idSet): array
    {
        $s = IPS_GetScript($id);
        $content = (string) @IPS_GetScriptContent($id);
        $refs = [];
        // Textsuche: fünfstellige Zahlen, die als Objekt-ID existieren
        if (preg_match_all('/(?<![\d.])\d{5}(?![\d.])/', $content, $m)) {
            foreach (array_unique($m[0]) as $n) {
                $n = (int) $n;
                if ($n !== $id && isset($idSet[$n])) {
                    $refs[] = $n;
                }
            }
            sort($refs);
        }
        return [
            'file'     => basename((string) ($s['ScriptFile'] ?? '')),
            'type'     => (int) ($s['ScriptType'] ?? 0),
            'broken'   => (bool) ($s['ScriptIsBroken'] ?? false),
            'executed' => (int) ($s['ScriptExecuted'] ?? 0),
            'lines'    => $content === '' ? 0 : substr_count($content, "\n") + 1,
            'hash'     => substr(hash('sha256', $content), 0, 16),
            'refs'     => $refs,
        ];
    }

    /** Schaltpunkte eines Wochenplans: je Tagesgruppe Wochentage (Bitmaske) und [Uhrzeit, Aktion]. */
    private function schedule(array $e): array
    {
        $names = array_column(is_array($e['ScheduleActions'] ?? null) ? $e['ScheduleActions'] : [], 'Name', 'ID');
        $out = [];
        foreach (is_array($e['ScheduleGroups'] ?? null) ? $e['ScheduleGroups'] : [] as $g) {
            $points = array_map(fn ($p) => [substr($this->hms($p['Start'] ?? []), 0, 5), (string) ($names[$p['ActionID'] ?? -1] ?? '')], is_array($g['Points'] ?? null) ? $g['Points'] : []);
            sort($points);
            $out[] = ['days' => (int) ($g['Days'] ?? 0), 'points' => $points];
        }
        return $out;
    }

    private function event(int $id): array
    {
        $e = IPS_GetEvent($id);
        $condVars = [];
        $walk = function ($node) use (&$walk, &$condVars) {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $k => $v) {
                if ($k === 'VariableID' && is_numeric($v) && (int) $v > 0) {
                    $condVars[(int) $v] = true;
                }
                if ($k === 'Value' && is_numeric($v) && isset($node['Type']) && (int) $node['Type'] === 1 && (int) $v > 0) {
                    $condVars[(int) $v] = true; // dynamischer Vergleich gegen andere Variable
                }
                if (is_array($v)) {
                    $walk($v);
                }
            }
        };
        $walk($e['EventConditions'] ?? []);

        $params = $e['EventActionParameters'] ?? [];
        if (is_string($params)) {
            $params = json_decode($params, true) ?: [];
        }
        $params = is_array($params) ? $params : [];
        // Der geschaltete Wert wird nach dem Namen der Zielvariable beurteilt (z. B. „Alarmcode“)
        $value = null;
        if (isset($params['VALUE']) && is_scalar($params['VALUE'])) {
            $target = is_numeric($params['TARGET'] ?? null) ? (int) $params['TARGET'] : (int) (IPS_GetObject($id)['ParentID'] ?? 0);
            $value = $this->filter->filterLabeled($this->label($target), $params['VALUE']);
            unset($params['VALUE']);
        }
        [$params] = $this->filter->filterConfig($params);
        if ($value !== null) {
            $params['VALUE'] = $value;
        }
        // Skriptcode in Aktionsparametern nicht übernehmen
        foreach ($params as $k => $v) {
            if (is_string($v) && (stripos((string) $k, 'script') !== false || strlen($v) > 200)) {
                $params[$k] = '… (' . strlen($v) . ')';
            }
        }

        return [
            'type'           => (int) ($e['EventType'] ?? 0),
            'active'         => (bool) ($e['EventActive'] ?? false),
            'triggerType'    => (int) ($e['TriggerType'] ?? 0),
            'triggerVar'     => (int) ($e['TriggerVariableID'] ?? 0),
            'triggerValue'   => is_scalar($e['TriggerValue'] ?? null)
                ? $this->filter->filterLabeled($this->label((int) ($e['TriggerVariableID'] ?? 0)), $e['TriggerValue']) : '',
            'dateType'       => (int) ($e['CyclicDateType'] ?? 0),
            'dateValue'      => (int) ($e['CyclicDateValue'] ?? 0),
            'timeType'       => (int) ($e['CyclicTimeType'] ?? 0),
            'timeValue'      => (int) ($e['CyclicTimeValue'] ?? 0),
            'timeFrom'       => $this->hms($e['CyclicTimeFrom'] ?? []),
            'conditionVars'  => array_keys($condVars),
            'hasConditions'  => !empty($e['EventConditions']),
            'actionId'       => (string) ($e['EventActionID'] ?? ''),
            'actionParams'   => $params,
            'hasInlineCode'  => trim((string) ($e['EventScript'] ?? '')) !== '',
            'scheduleGroups' => is_array($e['ScheduleGroups'] ?? null) ? count($e['ScheduleGroups']) : 0,
            'scheduleActions' => array_values(array_map(
                fn ($a) => (string) ($a['Name'] ?? ''),
                is_array($e['ScheduleActions'] ?? null) ? $e['ScheduleActions'] : []
            )),
            'schedule'       => $this->schedule($e),
            'lastRun'        => (int) ($e['LastRun'] ?? 0),
            'nextRun'        => (int) ($e['NextRun'] ?? 0),
        ];
    }

    /** Objektname für die Namensregel, leer wenn das Objekt fehlt. */
    private function label(int $id): string
    {
        return $id > 0 && IPS_ObjectExists($id) ? (string) IPS_GetName($id) : '';
    }

    private function hms($t): string
    {
        if (!is_array($t)) {
            return '';
        }
        return sprintf('%02d:%02d:%02d', $t['Hour'] ?? 0, $t['Minute'] ?? 0, $t['Second'] ?? 0);
    }

    private function libraries(): array
    {
        $out = [];
        if (!function_exists('IPS_GetLibraryList')) {
            return $out;
        }
        foreach (self::libraryList() as $l) {
            $mods = [];
            foreach (IPS_GetLibraryModules($l['id']) as $mid) {
                $m = IPS_GetModule($mid);
                $mods[] = [
                    'id'        => (string) $mid,
                    'name'      => (string) ($m['ModuleName'] ?? ''),
                    'type'      => (int) ($m['ModuleType'] ?? 3),
                    'instances' => function_exists('IPS_GetInstanceListByModuleID') ? count(IPS_GetInstanceListByModuleID($mid)) : 0,
                ];
            }
            usort($mods, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $out[$l['id']] = ['modules' => $mods] + $l;
        }
        return $out;
    }

    /**
     * Installierte Bibliotheken nach Namen. Die Adresse ist eine öffentliche Angabe des Autors und bleibt lesbar,
     * nur Zugangsdaten und Parameter fallen weg.
     */
    public static function libraryList(): array
    {
        $out = [];
        foreach (IPS_GetLibraryList() as $lid) {
            $l = IPS_GetLibrary($lid);
            $out[] = [
                'id'      => (string) $lid,
                'name'    => (string) ($l['Name'] ?? ''),
                'author'  => (string) ($l['Author'] ?? ''),
                'version' => (string) ($l['Version'] ?? ''),
                'build'   => (int) ($l['Build'] ?? 0),
                'date'    => (int) ($l['Date'] ?? 0),
                'url'     => (string) preg_replace(['~//[^/?#]*@~', '~[?#].*$~s'], ['//', ''], (string) ($l['URL'] ?? '')),
            ];
        }
        usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    private function archive(array $variablesInScope): array
    {
        $res = ['instanceId' => 0, 'variables' => []];
        if (!function_exists('AC_GetAggregationVariables') || !function_exists('IPS_GetInstanceListByModuleID')) {
            return $res;
        }
        $ids = IPS_GetInstanceListByModuleID(self::ARCHIVE_GUID);
        if (!$ids) {
            return $res;
        }
        $res['instanceId'] = (int) $ids[0];
        $list = @AC_GetAggregationVariables($ids[0], false);
        if (!is_array($list)) {
            return $res;
        }
        foreach ($list as $a) {
            $vid = (int) ($a['VariableID'] ?? 0);
            if ($vid <= 0 || !isset($variablesInScope[$vid])) {
                continue;
            }
            if (isset($a['AggregationActive']) && !$a['AggregationActive']) {
                continue;
            }
            $res['variables'][$vid] = [
                'aggregationType' => (int) ($a['AggregationType'] ?? 0),
                'visible'         => (bool) ($a['AggregationVisible'] ?? false),
                'firstTime'       => (int) ($a['FirstTime'] ?? 0),
                'lastTime'        => (int) ($a['LastTime'] ?? 0),
                'recordCount'     => (int) ($a['RecordCount'] ?? 0),
            ];
        }
        ksort($res['variables']);
        return $res;
    }
}
