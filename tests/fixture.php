<?php

declare(strict_types=1);

/**
 * Synthetische Beispielanlage (PV, Speicher, Wärmepumpe). Keine echten Daten.
 * Alle Werte in ADOK_CANARIES sind absichtlich eingebaute „Geheimnisse“:
 * Taucht eines davon in einer Ausgabe auf, schlägt der Test fehl.
 */
const ADOK_CANARIES = [
    'CANARY-mqtt-Passw0rt',
    'CANARY-mqtt-user',
    'CANARY-cloud-token-9f8e7d',
    'CANARY-url-pass',
    'CANARY-list-pw',
    'CANARY-script-secret',
    'CANARY-wr-installer-code',
    'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJDQU5BUlkifQ.c2lnbmF0dXJlQ0FOQVJZ',
    'k3Jd82hsLQ90xmZp47TgBvC1nR6yWe5a8UiOoP2s',
    'CANARY-query-token',
    'CANARY-info-pass',
    'CANARY-custom-field',
    'CANARY-licensee@example.org',
    'CANARY-license-key',
];

function adok_fixture(): array
{
    $t0 = mktime(8, 0, 0, 12, 1, 2026);
    $fx = [
        'objects' => [], 'instances' => [], 'variables' => [], 'scripts' => [], 'events' => [],
        'links' => [], 'media' => [], 'config' => [], 'forms' => [], 'refs' => [], 'scriptContent' => [],
        'libraries' => [], 'modules' => [], 'archive' => [], 'mediaContent' => [], 'nextId' => 60000,
    ];
    $obj = function (int $id, int $type, string $name, int $parent, string $info = '', int $pos = 0) use (&$fx) {
        $fx['objects'][$id] = ['ObjectID' => $id, 'ObjectType' => $type, 'ObjectName' => $name, 'ParentID' => $parent,
            'ObjectInfo' => $info, 'ObjectIdent' => '', 'ObjectPosition' => $pos, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
    };
    $inst = function (int $id, string $name, int $parent, string $modGuid, int $status, int $conn, array $cfg = [], array $form = []) use (&$fx, $obj, $t0) {
        $obj($id, 1, $name, $parent);
        $fx['instances'][$id] = ['InstanceID' => $id, 'ConnectionID' => $conn, 'InstanceStatus' => $status, 'InstanceChanged' => $t0, 'ModuleInfo' => ['ModuleID' => $modGuid]];
        $fx['config'][$id] = $cfg;
        $fx['forms'][$id] = $form;
    };
    $var = function (int $id, string $name, int $parent, int $type, string $profile = '', int $customAction = 0) use (&$fx, $obj, $t0) {
        $obj($id, 2, $name, $parent);
        $fx['variables'][$id] = ['VariableType' => $type, 'VariableProfile' => $profile, 'VariableCustomProfile' => '', 'VariableAction' => 0, 'VariableCustomAction' => $customAction, 'VariableUpdated' => $t0 + 3600];
    };

    // Module und Bibliotheken
    $M = [
        'archive' => '{43192F0B-135B-4CE7-A0A7-1475603F3060}',
        'socket'  => '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}',
        'mbgw'    => '{A5F663AB-C400-4FE5-B207-4D67CC030564}',
        'mbdev'   => '{CB197E50-273D-4535-8C91-BB35273E3CA5}',
        'mqttsrv' => '{C6D2AEB3-6E1F-4B2E-8E69-3A1A00246850}',
        'shelly'  => '{11111111-2222-4333-8444-555555555501}',
        'cloud'   => '{11111111-2222-4333-8444-555555555502}',
        'ems'     => '{11111111-2222-4333-8444-555555555503}',
        'cfg'     => '{11111111-2222-4333-8444-555555555504}',
    ];
    $fx['modules'] = [
        $M['archive'] => ['ModuleName' => 'Archive Control', 'ModuleType' => 0, 'LibraryID' => '{LIB-CORE}'],
        $M['socket']  => ['ModuleName' => 'Client Socket', 'ModuleType' => 1, 'LibraryID' => '{LIB-CORE}'],
        $M['mbgw']    => ['ModuleName' => 'ModBus Gateway', 'ModuleType' => 2, 'LibraryID' => '{LIB-CORE}'],
        $M['mbdev']   => ['ModuleName' => 'ModBus Device', 'ModuleType' => 3, 'LibraryID' => '{LIB-CORE}'],
        $M['mqttsrv'] => ['ModuleName' => 'MQTT Server', 'ModuleType' => 2, 'LibraryID' => '{LIB-CORE}'],
        $M['shelly']  => ['ModuleName' => 'Shelly 3EM', 'ModuleType' => 3, 'LibraryID' => '{LIB-SHELLY}'],
        $M['cloud']   => ['ModuleName' => 'Beispiel Wetter-Cloud', 'ModuleType' => 3, 'LibraryID' => '{LIB-CLOUD}'],
        $M['ems']     => ['ModuleName' => 'Beispiel EMS Regler', 'ModuleType' => 3, 'LibraryID' => '{LIB-EMS}'],
        $M['cfg']     => ['ModuleName' => 'Shelly Konfigurator', 'ModuleType' => 4, 'LibraryID' => '{LIB-SHELLY}'],
    ];
    $fx['libraries'] = [
        '{LIB-CORE}'   => ['Name' => 'Symcon Kern (Beispiel)', 'Author' => 'Symcon GmbH', 'Version' => '8.1', 'Build' => 0, 'Date' => 0, 'URL' => 'https://www.symcon.de'],
        '{LIB-SHELLY}' => ['Name' => 'Beispiel Shelly', 'Author' => 'Beispielautor A', 'Version' => '3.20', 'Build' => 412, 'Date' => mktime(0, 0, 0, 10, 2, 2026), 'URL' => 'https://example.org/shelly'],
        '{LIB-CLOUD}'  => ['Name' => 'Beispiel Wetter', 'Author' => 'Beispielautor B', 'Version' => '1.4', 'Build' => 17, 'Date' => mktime(0, 0, 0, 5, 11, 2026), 'URL' => 'https://example.org/wetter?token=CANARY-query-token'],
        '{LIB-EMS}'    => ['Name' => 'Beispiel EMS', 'Author' => 'Beispielautor C', 'Version' => '0.9', 'Build' => 88, 'Date' => mktime(0, 0, 0, 11, 20, 2026), 'URL' => 'https://example.org/ems'],
    ];

    // Baum
    $obj(0, 0, 'Beispielanlage Musterhof', 0);
    $obj(10100, 0, 'Technik', 0, '', 1);
    $obj(10200, 0, 'PV-Anlage', 0, '', 2);
    $obj(10300, 0, 'Speicher', 0, '', 3);
    $obj(10400, 0, 'Wärmepumpe', 0, 'Zugang Hersteller-Portal: https://service:CANARY-info-pass@portal.example.org/wp', 4);
    $obj(10500, 0, 'Automatik', 0, '', 5);
    $obj(10600, 0, 'Bedienung', 0, '', 6);

    // Kern
    $inst(12000, 'Archiv', 10100, $M['archive'], 102, 0);

    // Modbus-Strang
    $inst(20100, 'Modbus TCP Wechselrichter', 10100, $M['socket'], 102, 0, ['Host' => '192.168.10.20', 'Port' => 502, 'Open' => true]);
    $inst(20110, 'Modbus Gateway Wechselrichter', 10100, $M['mbgw'], 102, 20100, ['GatewayMode' => 0, 'DeviceID' => 1, 'SwapWords' => true]);
    $inst(20200, 'Wechselrichter 1', 10200, $M['mbdev'], 102, 20110, ['DataType' => 7, 'ReadAddress' => 30775, 'Poller' => 5000, 'InstallerCode' => 'CANARY-wr-installer-code']);
    $inst(20210, 'Netzzähler', 10200, $M['mbdev'], 102, 20110, ['DataType' => 8, 'ReadAddress' => 30865, 'Poller' => 1000, 'Factor' => 1.0]);
    $inst(20300, 'Batteriespeicher', 10300, $M['mbdev'], 201, 20110, ['DataType' => 7, 'ReadAddress' => 30845, 'Poller' => 10000]);

    // MQTT-Strang mit Zugangsdaten
    $inst(21100, 'MQTT Server', 10100, $M['mqttsrv'], 102, 0,
        ['Port' => 1883, 'Username' => 'CANARY-mqtt-user', 'Password' => 'CANARY-mqtt-Passw0rt', 'UseAuthentication' => true, 'TLS' => false],
        ['elements' => [
            ['type' => 'NumberSpinner', 'name' => 'Port'],
            ['type' => 'ExpansionPanel', 'items' => [
                ['type' => 'ValidationTextBox', 'name' => 'Username'],
                ['type' => 'PasswordTextBox', 'name' => 'Password'],
            ]],
        ]]);
    $inst(21200, 'Zähler Wärmepumpe', 10400, $M['shelly'], 102, 21100, ['MQTTTopic' => 'shelly3em-wp', 'Device' => '3EM']);
    $inst(21300, 'Shelly Konfigurator', 10100, $M['cfg'], 104, 21100, []);

    // Cloud-Modul mit Token, URL mit Zugangsdaten, Liste mit Passwortspalte, unauffälligem Feldnamen
    $inst(22100, 'Wetterprognose', 10100, $M['cloud'], 102, 0,
        [
            'ApiToken'   => 'CANARY-cloud-token-9f8e7d',
            'Endpoint'   => 'https://prognose:CANARY-url-pass@api.example.org/v2/forecast',
            'Callback'   => 'https://hook.example.org/in?station=4711&token=CANARY-query-token',
            'Interval'   => 900,
            'Latitude'   => 48.34,
            'Longitude'  => 8.03,
            'Stations'   => json_encode([
                ['Name' => 'Dach Süd', 'Login' => 'CANARY-mqtt-user', 'Password' => 'CANARY-list-pw', 'Active' => true],
                ['Name' => 'Dach Ost', 'Login' => '', 'Password' => '', 'Active' => false],
            ]),
            'Zugang'     => 'k3Jd82hsLQ90xmZp47TgBvC1nR6yWe5a8UiOoP2s',
            'Sitzung'    => 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJDQU5BUlkifQ.c2lnbmF0dXJlQ0FOQVJZ',
            'Fernwartung'  => 'CANARY-custom-field',
        ],
        ['elements' => [
            ['type' => 'ValidationTextBox', 'name' => 'Endpoint'],
            ['type' => 'List', 'name' => 'Stations', 'columns' => [
                ['name' => 'Name', 'edit' => ['type' => 'ValidationTextBox']],
                ['name' => 'Password', 'edit' => ['type' => 'PasswordTextBox']],
            ]],
        ]]);

    // EMS-Regler mit Referenzen
    $inst(23100, 'EMS Überschussregler', 10500, $M['ems'], 102, 0, ['SourcePower' => 30211, 'TargetSwitch' => 30410, 'Threshold' => 1500, 'Hysteresis' => 300]);
    $fx['refs'][23100] = [30211, 30410];

    // Variablen
    $var(30201, 'Leistung AC', 20200, 2, '~Watt');
    $var(30202, 'Tagesertrag', 20200, 2, '~Electricity');
    $var(30211, 'Netzleistung', 20210, 2, '~Watt');
    $var(30212, 'Bezug gesamt', 20210, 2, '~Electricity');
    $var(30213, 'Einspeisung gesamt', 20210, 2, '~Electricity');
    $var(30301, 'Ladezustand', 20300, 1, '~Battery.100');
    $var(30401, 'Leistung', 21200, 2, '~Watt');
    $var(30402, 'Energie gesamt', 21200, 2, '~Electricity');
    $var(30410, 'SG-Ready Freigabe', 10400, 0, '~Switch', 40100);
    $var(30501, 'Betriebsart', 10600, 1, 'EMS.Betriebsart', 40100);
    $var(30601, 'Prognose morgen', 22100, 2, '~Electricity');
    $refTime = mktime(0, 0, 0, 3, 14, 2025);
    foreach ([30201 => 0, 30202 => 1, 30211 => 0, 30212 => 1, 30213 => 1, 30301 => 0, 30401 => 0, 30402 => 1] as $vid => $agg) {
        $fx['archive'][] = ['VariableID' => $vid, 'AggregationType' => $agg, 'AggregationActive' => true, 'AggregationVisible' => $agg === 1,
            'FirstTime' => $refTime, 'LastTime' => $t0 + 3600, 'RecordCount' => 100000 + $vid * 7];
    }
    $fx['refs'][12000] = [30201, 30202, 30211, 30212, 30213, 30301, 30401, 30402];

    // Skripte
    $script = function (int $id, string $name, int $parent, string $content, bool $broken = false) use (&$fx, $obj, $t0) {
        $obj($id, 3, $name, $parent);
        $fx['scripts'][$id] = ['ScriptType' => 0, 'ScriptFile' => $id . '.ips.php', 'ScriptIsBroken' => $broken, 'ScriptExecuted' => $t0 + 1800];
        $fx['scriptContent'][$id] = $content;
    };
    $script(40100, 'Aktion Betriebsart', 10500, "<?php\n// schaltet SG-Ready\nSetValue(\$_IPS['VARIABLE'], \$_IPS['VALUE']);\nif (GetValue(30501) == 2) {\n    RequestAction(30410, true);\n}\n");
    $script(40200, 'Tagesbericht senden', 10500, "<?php\n\$smtpPass = 'CANARY-script-secret';\n\$ertrag = GetValue(30202);\n\$bezug = GetValue(30212);\n// Port 50200 ist keine Objekt-ID\nmail_senden(\$ertrag, \$bezug, \$smtpPass);\n");
    $script(40300, 'Alt: Heizstab', 10500, "<?php\nRequestAction(39999, true\n", true);

    // Ereignisse
    $event = function (int $id, string $name, int $parent, array $e) use (&$fx, $obj, $t0) {
        $obj($id, 4, $name, $parent);
        $fx['events'][$id] = $e + [
            'EventType' => 0, 'EventActive' => true, 'EventLimit' => 0, 'EventConditions' => [], 'TriggerType' => 0, 'TriggerVariableID' => 0,
            'TriggerValue' => 0, 'CyclicDateType' => 0, 'CyclicDateValue' => 0, 'CyclicTimeType' => 0, 'CyclicTimeValue' => 0,
            'CyclicTimeFrom' => ['Hour' => 0, 'Minute' => 0, 'Second' => 0], 'EventScript' => '', 'EventActionID' => '', 'EventActionParameters' => [],
            'ScheduleActions' => [], 'ScheduleGroups' => [], 'LastRun' => $t0, 'NextRun' => $t0 + 86400,
        ];
    };
    $event(50100, 'Täglicher Bericht', 40200, ['EventType' => 1, 'CyclicDateType' => 2, 'CyclicDateValue' => 1, 'CyclicTimeFrom' => ['Hour' => 20, 'Minute' => 30, 'Second' => 0]]);
    $event(50200, 'Überschuss erkannt', 40100, ['EventType' => 0, 'TriggerType' => 3, 'TriggerVariableID' => 30211, 'TriggerValue' => -1500,
        'EventConditions' => [['Operation' => 0, 'Rules' => ['Variable' => [['VariableID' => 30301, 'Comparison' => 2, 'Value' => 80, 'Type' => 0]]]]]]);
    $event(50300, 'Speicher voll', 10500, ['EventType' => 0, 'TriggerType' => 4, 'TriggerVariableID' => 30301, 'TriggerValue' => 100,
        'EventActionID' => '{3644F802-C152-464A-868A-242C2A3DEC5C}', 'EventActionParameters' => ['TARGET' => 30410, 'VALUE' => true]]);
    $event(50400, 'Heizstab Zeitplan', 40300, ['EventType' => 2, 'EventActive' => false, 'ScheduleActions' => [['ID' => 1, 'Name' => 'Aus'], ['ID' => 2, 'Name' => 'Ein']], 'ScheduleGroups' => [
        ['ID' => 0, 'Days' => 31, 'Points' => [
            ['ID' => 1, 'Start' => ['Hour' => 22, 'Minute' => 0, 'Second' => 0], 'ActionID' => 1],
            ['ID' => 0, 'Start' => ['Hour' => 6, 'Minute' => 30, 'Second' => 0], 'ActionID' => 2],
            ['ID' => 2, 'Start' => ['Hour' => 7, 'Minute' => 0, 'Second' => 0], 'ActionID' => 2],
        ]],
        ['ID' => 1, 'Days' => 96, 'Points' => []],
    ]]);
    $event(50500, 'Leistung abfragen', 40100, ['EventType' => 1, 'CyclicDateType' => 0, 'CyclicTimeType' => 2, 'CyclicTimeValue' => 5]);

    // Links und Medien
    $obj(51100, 6, 'PV-Leistung', 10600);
    $fx['links'][51100] = ['TargetID' => 30201];
    $obj(51200, 6, 'Alter Zähler', 10600);
    $fx['links'][51200] = ['TargetID' => 38888];
    $obj(52100, 5, 'Anlagenschema', 10600);
    $fx['media'][52100] = ['MediaType' => 1, 'MediaFile' => 'media/52100.png', 'MediaSize' => 48213];

    // Herstellerangaben für die Stückliste
    foreach (['mbdev' => 'ModBus', 'shelly' => 'Shelly', 'cloud' => 'Beispiel Wetterdienst'] as $k => $vendor) {
        $fx['modules'][$M[$k]]['Vendor'] = $vendor;
    }
    $var(30403, 'Modell', 21200, 3);
    $var(30404, 'Seriennummer', 21200, 3);
    $fx['values'] = [30403 => 'Pro 3EM', 30404 => 'SH3-0815-4711'];

    // Räume mit Verknüpfungen, Geräte liegen nach Technik sortiert
    $fx['modules']['{11111111-2222-4333-8444-555555555505}'] = ['ModuleName' => 'Beispiel Aktor', 'ModuleType' => 3, 'LibraryID' => '{LIB-EMS}'];
    $link = function (int $id, string $name, int $parent, int $target, int $pos = 0) use (&$fx, $obj) {
        $obj($id, 6, $name, $parent, '', $pos);
        $fx['links'][$id] = ['TargetID' => $target];
    };
    $obj(10700, 0, 'Räume', 0, '', 7);
    $obj(10710, 0, 'Erdgeschoss', 10700, '', 1);
    $obj(10720, 0, 'Obergeschoss', 10700, '', 2);
    $obj(10800, 0, 'Aktoren und Sensoren', 0, '', 8);
    $inst(24190, 'Anwesenheit', 10800, '{11111111-2222-4333-8444-555555555505}', 102, 0);
    $n = 0;
    foreach (['Wohnzimmer' => 10710, 'Küche' => 10710, 'Hauswirtschaftsraum' => 10710, 'Schlafzimmer' => 10720, 'Bad' => 10720] as $roomName => $floor) {
        $n++;
        $room = 10710 + ($floor === 10710 ? $n : 10 + $n);
        $obj($room, 0, $roomName, $floor, '', $n);
        $inst(24100 + $n, 'Licht ' . $roomName, 10800, '{11111111-2222-4333-8444-555555555505}', 102, 0);
        $inst(24110 + $n, 'Sensor ' . $roomName, 10800, '{11111111-2222-4333-8444-555555555505}', $roomName === 'Bad' ? 201 : 102, 0);
        $var(31100 + $n, 'Status', 24100 + $n, 0, '~Switch', 40100);
        $var(31110 + $n, 'Lufttemperatur', 24110 + $n, 2, '~Temperature');
        $link(51300 + $n, 'Licht', $room, 31100 + $n, 1);
        $link(51310 + $n, 'Temperatur', $room, 31110 + $n, 2);
        $link(51320 + $n, 'Unnamed Object (ID: ' . (51320 + $n) . ')', $room, 24190, 3);
    }
    foreach ([24111 => [31201, 'Battery', 1, 85], 24112 => [31202, 'BatteryLow', 0, true], 24113 => [31203, 'E0_PowerSource_BatPercentRemaining', 1, 80]] as $dev => [$vid, $ident, $type, $value]) {
        $var($vid, 'Batterie', $dev, $type);
        $fx['objects'][$vid]['ObjectIdent'] = $ident;
        $fx['values'][$vid] = $value;
    }
    $inst(24120, 'Kaffeemaschine', 10800, '{11111111-2222-4333-8444-555555555505}', 102, 0);
    $var(31210, 'Status', 24120, 0, '~Switch', 40100);
    $var(31211, 'Wirkleistung', 24120, 2, '~Watt');
    $var(31212, 'Wirkenergie', 24120, 2, '~Electricity');
    $link(51340, '', 10712, 24120, 4);
    $link(51330, '', 10711, 24101, 4);             // ohne Namen: Name des Ziels
    $link(51331, 'Alte Lampe', 10711, 38889, 5);   // Ziel fehlt
    $link(51332, 'Diagramm Küche', 10712, 52100, 6); // kein Kamerabild
    $link(51333, 'Versteckter Wert', 10712, 30201, 7);
    $fx['objects'][51333]['ObjectIsHidden'] = true;
    $event(50600, 'Nachtlicht', 31105, ['TriggerType' => 1, 'TriggerVariableID' => 31115]);

    // Visualisierung: Kacheln, IPSView mit einer Ansicht und einer Sicherung davon
    $fx['modules']['{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}'] = ['ModuleName' => 'Tile Visualization', 'ModuleType' => 6, 'LibraryID' => '{LIB-CORE}'];
    $fx['modules']['{62BF2392-753F-444F-B4B4-C6F657A22CD4}'] = ['ModuleName' => 'IPSViewDesigner', 'ModuleType' => 0, 'LibraryID' => '{LIB-EMS}'];
    $inst(25100, 'Visualisierung Familie', 10600, '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}', 102, 0);
    $inst(25200, 'IPSViewDesigner', 10100, '{62BF2392-753F-444F-B4B4-C6F657A22CD4}', 102, 0);
    foreach ([52200 => 'Tablet Flur.ipsView', 52201 => 'Tablet Flur (Sicherung 01.12.2026)'] as $id => $name) {
        $obj($id, 5, $name, 10600);
        $fx['media'][$id] = ['MediaType' => 0, 'MediaFile' => 'media/' . $id . '.ipsView', 'MediaSize' => 2048];
    }
    $fx['viewLicense'] = '<?xml version="1.0"?><License><LicenseName>CANARY-licensee@example.org</LicenseName><SD>' . date('Ymd', strtotime('+60 days')) . '</SD><LicenseView>CANARY-license-key</LicenseView></License>';

    return $fx;
}
