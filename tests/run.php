<?php

declare(strict_types=1);

/**
 * Testlauf ohne Symcon:  php tests/run.php
 * Ende mit Exit-Code 1, sobald eine Prüfung fehlschlägt.
 */
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
    throw new ErrorException($str, 0, $no, $file, $line);
});

require __DIR__ . '/stubs.php';
require __DIR__ . '/fixture.php';
require __DIR__ . '/../AnlagenDoku/module.php';

ADOK_Text::use('adok_german');

$fail = 0;
$checks = 0;
function check(bool $ok, string $what): void
{
    global $fail, $checks;
    $checks++;
    if (!$ok) {
        $fail++;
        echo "FEHLER: $what\n";
    }
}
function noCanary(string $haystack, string $where, array $allow = []): void
{
    foreach (ADOK_CANARIES as $c) {
        if (in_array($c, $allow, true)) {
            continue;
        }
        check(strpos($haystack, $c) === false, "Geheimnis „{$c}“ in $where");
    }
    check(strpos($haystack, 'CANARY') === false || $allow !== [], "Rest eines Geheimnisses in $where");
}

// ---- Filter, Einzelfälle
$f = new ADOK_SecretFilter();
[$cfg, $masked] = $f->filterConfig(['Host' => '192.168.1.5', 'Port' => 502, 'Password' => 'x', 'UseAuthentication' => true, 'ApiKey' => '', 'Poller' => 5000]);
check($cfg['Host'] === '192.168.1.5' && $cfg['Port'] === 502 && $cfg['Poller'] === 5000, 'harmlose Werte bleiben');
check($cfg['Password'] === ADOK_SecretFilter::MASK, 'Password maskiert');
check($cfg['UseAuthentication'] === true, 'Boolean bleibt');
check($cfg['ApiKey'] === ADOK_SecretFilter::EMPTY, 'leeres Geheimnis als (leer)');
check($masked === ['Password'], 'Liste maskierter Felder');
check($f->filterText('rtsp://admin:geheim@192.168.1.9:554/stream') === 'rtsp://***@192.168.1.9:554/stream', 'Zugangsdaten in URL');
check($f->filterText('{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}') === '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}', 'GUID bleibt');
check($f->filterText('Wohnzimmer Erdgeschoss Steckdose links neben der Tür am Fenster') !== ADOK_SecretFilter::MASK, 'normaler Text bleibt');
check(ADOK_SecretFilter::passwordFieldsFromForm(['elements' => [['type' => 'RowLayout', 'items' => [['type' => 'PasswordTextBox', 'name' => 'Geheim']]]]]) === ['Geheim'], 'PasswordTextBox verschachtelt');
[$cfg] = $f->filterConfig(['Geheim' => 'abc', 'Offen' => 'abc'], ['Geheim']);
check($cfg['Geheim'] === ADOK_SecretFilter::MASK && $cfg['Offen'] === 'abc', 'Formularregel');

// ---- Filter, geschlossene Lücken
$leaks = [
    'Name/Wert-Liste'       => ['Params' => '[{"Name":"Password","Value":"GEHEIM1"}]'],
    'Name/Wert numerisch'   => ['Params' => [['Name' => 'PIN', 'Value' => 47110815]]],
    'Key/Value'             => ['Params' => [['Key' => 'Password', 'Value' => 'GEHEIM1']]],
    'Header-Liste'          => ['Headers' => '[{"Name":"X-API-Key","Value":"GEHEIM1"}]'],
    'Header-Text'           => ['Header' => "Accept: text/html\nX-API-Key: GEHEIM1 GEHEIM2"],
    'Header als Listenwert' => ['Headers' => ['X-API-Key: GEHEIM1']],
    'Authorization'         => ['Header' => 'Authorization: Digest GEHEIM1'],
    'WLAN-Schlüssel'        => ['WLANSchluessel' => 'GEHEIM1', 'WLAN-Schlüssel' => 'GEHEIM2'],
    'Codes'                 => ['AlarmCode' => 'GEHEIM1', 'Code' => 'GEHEIM2'],
    'URL-Passwort mit /'    => ['URL' => 'http://admin:GEHEIM1/GEHEIM2@10.0.0.1/'],
    'URL-Passwort mit @'    => ['URL' => 'http://admin:GEHEIM1@GEHEIM2@10.0.0.1/'],
    'Parameter pw'          => ['URL' => 'http://h/x?a=1&pw=GEHEIM1&user_token=GEHEIM2'],
    'Befehlszeile'          => ['Cmd' => 'login --password=GEHEIM1 -token GEHEIM2 --host 10.0.0.1'],
    'Zuweisungen'           => ['Extra' => 'password=GEHEIM1 token = "GEHEIM2 GEHEIM3"'],
    'JSON-Bruchstück'       => ['Extra' => 'x {"password":"GEHEIM1","a":1}'],
    'JSON maskiert'         => ['Extra' => 'x {\"password\":\"GEHEIM1\"}'],
];
foreach ($leaks as $what => $in) {
    $res = json_encode((new ADOK_SecretFilter())->filterConfig($in)[0], JSON_UNESCAPED_UNICODE);
    check(strpos($res, 'GEHEIM') === false && strpos($res, '47110815') === false, "Lücke geschlossen: $what → $res");
}
$harmless = [
    'Params' => [['Name' => 'Host', 'Value' => '10.0.0.1']], 'URL' => 'http://10.0.0.1:8080/api?station=4711', 'Text' => 'Zähler im Keller: links',
    'Extra' => 'UseAuthentication: true', 'Medium' => 'https://nas.local/@name/x', 'CountryCode' => 'DE', 'Topic' => 'shelly/wp/power',
];
check((new ADOK_SecretFilter())->filterConfig($harmless)[0] === $harmless, 'harmlose Werte bleiben unverändert');
$t = (new ADOK_SecretFilter())->filterConfig($leaks['Befehlszeile'])[0]['Cmd'];
check(strpos($t, '--host 10.0.0.1') !== false, 'Rest der Befehlszeile bleibt lesbar');
check(strpos((new ADOK_SecretFilter())->filterText('{"Password":"GEHEIM1"}'), 'GEHEIM') === false, 'JSON in freiem Text');
check(strpos((new ADOK_SecretFilter())->filterText("pass\xE4 password=GEHEIM1"), 'GEHEIM') === false, 'ungültiges UTF-8 fällt nicht durch');

// Hook-Adressen, Funkcodes, Fahrzeug- und Standortdaten, E-Mail-Adressen (alles erfunden)
$vin = '5YJ3E1EA7KF000001';
$private = [
    'Schlüssel k in Adresse'  => ['IPSViewURL' => 'http://10.0.0.1:8971/view?k=GEHEIM1x9'],
    'Hook-Adresse'            => ['Link' => 'http://10.0.0.1:3777/hook/GEHEIM1/a?b=GEHEIM2'],
    'Hook-Name'               => ['HookName' => 'GEHEIM1'],
    'Hook in JSON'            => ['Hooks' => '[{"Hook":"/hook/GEHEIM1","TargetID":12345}]'],
    'Lizenzschlüssel'         => ['Lizenz' => 'GEHEIM1', 'Notiz' => 'frei NRG1.GEHEIM2.GEHEIM3-x'],
    'Funkcodes'               => ['Codes' => '[{"Name":"An","Data":"GEHEIM1"}]', 'IRCode' => 'GEHEIM2'],
    'Fahrgestellnummer'       => ['VIN' => 'GEHEIM1', 'Vin' => 'GEHEIM2', 'CarVin' => 'GEHEIM3'],
    'Kennzeichen'             => ['Kennzeichen' => 'GEHEIM1', 'Plate' => 'GEHEIM2', 'license_plate' => 'GEHEIM3'],
    'Koordinaten'             => ['PVF_Latitude' => 47110815.5, 'Coords' => 'GEHEIM1', 'HomeLat' => 'GEHEIM2', 'Location' => '{"latitude":47110815.1,"longitude":47110815.2}'],
    'Geofences'               => ['GeofenceList' => '[{"Name":"GEHEIM1","Radius":100}]'],
];
foreach ($private as $what => $in) {
    $res = json_encode((new ADOK_SecretFilter())->filterConfig($in)[0], JSON_UNESCAPED_UNICODE);
    check(strpos($res, 'GEHEIM') === false && strpos($res, '47110815') === false, "Lücke geschlossen: $what → $res");
}
foreach (['Konto' => 'max.muster@example.org', 'Empfänger' => 'an Max <max@mail.example.co.uk>, bitte', 'Notiz' => 'Auto ' . $vin . ' Garage', 'Ort' => '48.13743, 11.57549', 'Fernbedienung' => '26005800' . str_repeat('0', 20)] as $k => $v) {
    $res = (new ADOK_SecretFilter())->filterConfig([$k => $v])[0][$k];
    check(strpos($res, ADOK_SecretFilter::MASK) !== false && !preg_match('/example|' . $vin . '|48\.1|58000/', $res), "Wert unter unauffälligem Namen „{$k}“ → $res");
}
$shown = (new ADOK_SecretFilter(true))->filterConfig(['Konto' => 'max@example.org', 'User' => 'max', 'VIN' => $vin, 'Notiz' => $vin])[0];
check($shown['Konto'] === 'max@example.org' && $shown['User'] === 'max' && $shown['VIN'] === ADOK_SecretFilter::MASK && $shown['Notiz'] === ADOK_SecretFilter::MASK, 'Schalter zeigt nur Logins und E-Mail-Adressen');
$harmless = [
    'Seriennummer' => '9010KETU227W0123X', 'Standort' => 'Keller', 'Salon' => 'links', 'Plan' => 'A', 'Flat' => 'EG', 'MAC' => '26:00:58:00:12:34', 'Offset' => '48.5, 11.2', 'Port' => 26005,
    'Shop' => 'http://shop.fritz.box/s?k=lampe+e27', 'Repo' => 'git@example.org:a/b.git', 'Template' => 'x', 'DeviceID' => '260058001234', 'Weblink' => 'http://nas.local/webhooks/info', 'Lizenzstatus' => 'gültig', 'ZipCode' => '12345',
];
$res = (new ADOK_SecretFilter())->filterConfig($harmless)[0];
check($res === $harmless, 'harmlose Werte bleiben unverändert: ' . json_encode(array_diff_assoc($res, $harmless), JSON_UNESCAPED_UNICODE));
$f = new ADOK_SecretFilter();
check($f->filterLabeled('Latitude', 48.13743) === ADOK_SecretFilter::MASK && $f->filterLabeled('Temperatur', 21.5) === 21.5, 'Auslösewert: Koordinate entfernt, Messwert bleibt');
check($f->filterName('Schlüssel: Haustür') === 'Schlüssel: Haustür' && $f->filterName('Tesla ' . $vin) === 'Tesla ' . ADOK_SecretFilter::MASK, 'Objektname: Fahrgestellnummer entfernt, normaler Name bleibt');

// ---- Öffentliche Adressen
$publicValues = [
    'Host' => ['203.0.113.7', 'haus.example.org', 'haus.example.org:8883', '2001:db8::17', 'anlage.example.org/'], 'URL' => ['https://haus.example.org:3777/console/', 'http://203.0.113.7/x', 'https://[2001:db8::1]:82/', 'mqtts://***@broker.example.org'],
    'BrokerAddress' => ['broker.example.org'], 'Notiz' => ['Fernzugriff meinhaus.myfritz.net, Port 82', 'WAN 203.0.113.7 (fest)', 'siehe https://portal.example.org/wp', 'IP=203.0.113.7', 'v6 2001:db8:0:1::5.', 'ABC123.ipmagic.de'],
    'Falle' => ['https://github.com.example.org/x', 'https://notgithub.com/2001'],
    'Kopfzeilen' => ['[{"Name":"Host","Value":"haus.example.org"}]'],
    'Liste' => ['[{"Name":"Außenstelle","Host":"haus.example.org"}]'],
];
foreach ($publicValues as $k => $values) {
    foreach ($values as $v) {
        $f = new ADOK_SecretFilter();
        $res = json_encode($f->filterConfig([$k => $v])[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        check(strpos($res, ADOK_SecretFilter::ADDRESS_MASK) !== false && !preg_match('/example|203\.|2001:|myfritz|ABC123|notgithub/', $res) && $f->getLog() === ['Value (public address)' => 1], "Öffentliche Adresse {$k}={$v} → {$res}");
        check((new ADOK_SecretFilter(false, [], true))->filterConfig([$k => $v])[0] === (is_array(json_decode($v, true)) ? [$k => json_decode($v, true)] : [$k => $v]), "Öffentliche Adresse sichtbar, wenn eingeschaltet: {$v}");
    }
}
$keepAddr = ['Host' => '192.168.10.20', 'IP' => '10.0.0.1', 'Server' => '172.16.4.2', 'Broker' => 'mqtt.fritz.box', 'HostName' => 'nas', 'Gateway' => '100.64.1.2', 'Multicast' => '224.0.23.12', 'Maske' => '255.255.255.0', 'Lokal' => '127.0.0.1',
    'URL' => 'http://192.168.10.20:8123/api', 'Kamera' => 'rtsp://cam.local/1', 'Firmware' => '3.10.4.1', 'Info' => 'Version 8.1.2.3 vom 26.12.2026', 'Text' => 'v1.2.3.4', 'MAC' => 'A4:CF:12:00:11:22', 'Zeit' => '12:30:45', 'IPv6' => 'fd00::12', 'LL' => 'fe80::1',
    'Quelle' => 'https://github.com/beispiel/modul', 'Hilfe' => 'https://www.symcon.de/de/', 'Model' => 'dreame.vacuum.r9547a', 'Datei' => 'config.json', 'OID' => '1.3.6.1.4.1.2021', 'GA' => '1/2/3', 'Topic' => 'haus/wp.main/x', 'Betrag' => '1.234.567'];
$res = (new ADOK_SecretFilter())->filterConfig($keepAddr)[0];
check($res === $keepAddr, 'Adressen im Heimnetz und Versionsnummern bleiben: ' . json_encode(array_diff_assoc($res, $keepAddr), JSON_UNESCAPED_SLASHES));
check((new ADOK_SecretFilter())->filterName('Router 203.0.113.7') === 'Router ' . ADOK_SecretFilter::ADDRESS_MASK, 'Öffentliche Adresse im Objektnamen');
$t = microtime(true);
(new ADOK_SecretFilter())->filterText(str_repeat('a.b-c.', 20000) . '#');
(new ADOK_SecretFilter())->filterText(str_repeat('1.2.3.', 20000) . str_repeat('2abc:', 5000));
check(microtime(true) - $t < 2, 'Adressfilter: lange Texte bremsen nicht: ' . round(microtime(true) - $t, 2) . ' s');

// ---- Auslösewert, unlesbare Formulare, Blockaden
$own = '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}';
$GLOBALS['FX'] = adok_fixture();
$fx = &$GLOBALS['FX'];
$trig = 0;
foreach ($fx['events'] as $eid => $e) {
    if (($e['EventType'] ?? 0) === 0) {
        $trig = $eid;
        break;
    }
}
$fx['events'][$trig]['EventActive'] = true;
$fx['events'][$trig]['TriggerType'] = 4;
$fx['events'][$trig]['TriggerValue'] = 'Bearer GEHEIM123456';
$run = fn (string $guid = '') => (new ADOK_Collector(new ADOK_SecretFilter(), true, $guid))->collect();
$all = function (array $s): string {
    $r = new ADOK_Renderer($s);
    return json_encode($s) . $r->renderTechnik() . $r->renderBetreiber();
};
check(strpos($all($run()), 'GEHEIM') === false, 'Auslösewert: Wertregel');
$fx['objects'][$fx['events'][$trig]['TriggerVariableID']]['ObjectName'] = 'Alarmcode';
foreach (['GEHEIM', 47110815] as $v) {
    $fx['events'][$trig]['TriggerValue'] = $v;
    check(strpos($all($run()), (string) $v) === false, 'Auslösewert: Name der Variable, ' . gettype($v));
}

$readable = $run();
foreach (['leer' => '', 'kein JSON' => '<html>', 'ohne Elemente' => '{}', 'leere Liste' => '[]', 'Ausnahme' => new Exception('belegt')] as $what => $raw) {
    $fx['formRaw'] = [22100 => $raw];
    $fx['config'][22100]['Zugang'] = 'GEHEIM';
    $s = $run();
    check($s['instances'][22100]['config'] === [] && $s['instances'][22100]['address'] === '', "Formular $what: Konfiguration weggelassen");
    check(strpos($all($s), 'GEHEIM') === false, "Formular $what: kein Geheimnis");
    check(strpos((new ADOK_Renderer($s))->renderTechnik(), 'Konfiguration weggelassen: Formular nicht lesbar') !== false, "Formular $what: als Auffälligkeit gemeldet");
}
$ch = array_column(ADOK_Differ::diff($readable, $s)['changed'], 'changes', 'id')[22100] ?? [];
check(count($ch) === 1 && $ch[0]['field'] === 'Konfiguration', 'Vergleich: weggelassene Konfiguration ergibt genau eine Meldung');
$fx['formRaw'] = [];
unset($fx['config'][22100]['Zugang']);

foreach ([23901, 23902] as $iid) { // zwei eigene Instanzen dürfen sich nicht gegenseitig befragen
    $fx['objects'][$iid] = ['ObjectID' => $iid, 'ObjectType' => 1, 'ObjectName' => 'Doku ' . $iid, 'ParentID' => 10100, 'ObjectInfo' => '',
        'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
    $fx['instances'][$iid] = ['InstanceID' => $iid, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => $own]];
}
$GLOBALS['QUERIED'] = [];
$run($own);
check(!isset($GLOBALS['QUERIED'][23901]) && !isset($GLOBALS['QUERIED'][23902]), 'eigene Instanzen werden nicht befragt');
check(isset($GLOBALS['QUERIED'][20100]), 'fremde Instanzen werden befragt');

// Blockaden, mit kleiner Zeitgrenze statt 15 s
$timed = fn () => (new ADOK_Collector(new ADOK_SecretFilter(), true, $own, 0.05))->collect();
$skipped = fn (array $s) => array_keys(array_filter($s['instances'], fn ($i) => $i['configNote'] === ADOK_Collector::NOTE_BLOCKED));
$fx['formDelay'] = [20100 => 0.08, 21200 => 0.08]; // beide brauchen ihr Formular
$GLOBALS['QUERIED'] = [];
$s = $timed();
check(array_diff([21300, 22100, 23100], $skipped($s)) === [] && !isset($GLOBALS['QUERIED'][23100]), 'nach zwei Blockaden keine weiteren Abfragen');
check((new ReflectionClassConstant('ADOK_Collector', 'SLOW_SECONDS'))->getValue() >= 10.0, 'normale Netzsuche (gemessen 5,2 s) gilt nicht als Blockade');

// Zwei langsame Konfiguratoren am Anfang der Objektliste nehmen den übrigen Instanzen nichts weg
foreach ([10011, 10012] as $iid) {
    $fx['objects'] = [$iid => ['ObjectID' => $iid, 'ObjectType' => 1, 'ObjectName' => 'Konfigurator ' . $iid, 'ParentID' => 10100, 'ObjectInfo' => '',
        'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false]] + $fx['objects'];
    $fx['instances'][$iid] = ['InstanceID' => $iid, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0,
        'ModuleInfo' => ['ModuleID' => '{11111111-2222-4333-8444-555555555504}']];
    $fx['config'][$iid] = ['Suche' => 'Netz A'];
}
$fx['formDelay'] = [10011 => 0.08, 10012 => 0.08];
$GLOBALS['FORMS'] = [];
$s = $timed();
check(isset($GLOBALS['FORMS'][10011], $GLOBALS['FORMS'][10012]), 'Testaufbau: beide Konfiguratoren werden befragt');
check($s['instances'][10011]['moduleType'] === 4, 'Testaufbau: Konfigurator');
$hit = array_filter($skipped($s), fn ($id) => !in_array($s['instances'][$id]['moduleType'], [4, 5], true));
check($hit === [] && $s['instances'][23100]['config'] !== [], 'langsame Konfiguratoren kommen zuletzt');
$fx['formDelay'] = [];

// Formulare nur, wenn nötig
$f = new ADOK_SecretFilter();
check(!$f->needsForm(['Port' => 502, 'Aktiv' => true, 'Leer' => '', 'Password' => 'x', 'Liste' => '[{"ID":1,"Token":"x"}]']), 'needsForm: ohne offenen Text nein');
check($f->needsForm(['Zugang' => 'abc']) && $f->needsForm(['Liste' => '[{"Zugang":"abc"}]']), 'needsForm: offener Text ja');
check(!$f->needsForm(['Zugang' => 'abc'], ['Zugang' => true]) && $f->needsForm(['Zugang' => 'abc', 'Neu' => 'x'], ['Zugang' => true]), 'needsForm: bekannte Felder');
check($f->getLog() === [], 'needsForm zählt nicht im Filterprotokoll');
check(ADOK_SecretFilter::fieldNamesFromForm(['elements' => [['type' => 'List', 'name' => 'L', 'columns' => [['name' => 'A', 'edit' => ['type' => 'PasswordTextBox']], ['name' => 'B']]]]]) === ['L', 'A'], 'Spalte ohne Eingabetyp gilt als unbekannt');
$same = '{11111111-2222-4333-8444-555555555501}'; // mehrere Instanzen eines Moduls, Passwortfeld ohne verdächtigen Namen
$sameForm = ['elements' => [['type' => 'ValidationTextBox', 'name' => 'Ort'], ['type' => 'PasswordTextBox', 'name' => 'Zugang']]];
foreach ([24001 => ['Ort' => 'Bad', 'Zugang' => ''], 24002 => ['Ort' => 'Flur', 'Zugang' => 'GEHEIM1'], 24003 => ['Ort' => 'Keller', 'Zugang' => 'GEHEIM2', 'Zusatz' => 'GEHEIM3'], 24004 => ['Nummer' => 5]] as $iid => $conf) {
    $fx['objects'][$iid] = ['ObjectID' => $iid, 'ObjectType' => 1, 'ObjectName' => 'Gleich ' . $iid, 'ParentID' => 10100, 'ObjectInfo' => '',
        'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
    $fx['instances'][$iid] = ['InstanceID' => $iid, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => $same]];
    $fx['config'][$iid] = $conf;
    $fx['forms'][$iid] = $sameForm;
}
$fx['forms'][24003]['elements'][] = ['type' => 'PasswordTextBox', 'name' => 'Zusatz']; // Feld, das nur diese Instanz zeigt
$GLOBALS['FORMS'] = [];
$s = $run();
check(!isset($GLOBALS['FORMS'][24002]) && !isset($GLOBALS['FORMS'][24004]), 'bekannte Felder und reine Zahlen: kein Formular');
check(isset($GLOBALS['FORMS'][24003]), 'unbekanntes Feld: eigenes Formular');
check(strpos($all($s), 'GEHEIM') === false, 'gesparte Formulare verraten kein Geheimnis');
check($s['instances'][24002]['config'] === ['Ort' => 'Flur', 'Zugang' => ADOK_SecretFilter::MASK], 'Passwortfeld gilt für alle Instanzen des Moduls');
check($s['meta']['formQueries'] === count($GLOBALS['FORMS']), 'Zahl der Formularabfragen');
foreach ([24001, 24002, 24003, 24004] as $iid) {
    unset($fx['objects'][$iid], $fx['instances'][$iid], $fx['config'][$iid], $fx['forms'][$iid]);
}

// Ohne Einstellungen: keine Formularabfrage, kein Hinweis
$fx['config'][23100] = [];
$fx['formRaw'] = [23100 => '{"translations":{}}'];
$s = $run();
$notes = array_filter(ADOK_Analyzer::findings($s), fn ($f) => $f['id'] === 23100 && strpos($f['text'], 'weggelassen') !== false);
check($s['instances'][23100]['configNote'] === '' && !$notes, 'Instanz ohne Einstellungen wird nicht gemeldet');
$fx['config'][23100] = ['DefaultSkin' => 'x'];
check($run()['instances'][23100]['configNote'] === ADOK_Collector::NOTE_FORM, 'mit Einstellungen, aber ohne Formularfelder: gemeldet');
$fx['formRaw'] = [];
unset($fx);

// ---- Gesamtlauf über das Modul
$GLOBALS['FX'] = adok_fixture();
$GLOBALS['FX']['objects'][23900] = ['ObjectID' => 23900, 'ObjectType' => 1, 'ObjectName' => 'Anlagendoku', 'ParentID' => 10100, 'ObjectInfo' => '',
    'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
$GLOBALS['FX']['instances'][23900] = ['InstanceID' => 23900, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}']];

$m = new AnlagenDoku(23900);
$m->Create();
$m->setProps([
    'CompanyName' => 'Muster Solartechnik GmbH', 'CompanyAddress' => "Beispielweg 1\n12345 Musterstadt", 'CompanyContact' => 'Tel. 01234 567890',
    'PlantName' => 'PV-Anlage Musterhof <Test & "Zitat">', 'PlantLocation' => 'Musterhof 3, 12345 Musterstadt', 'Operator' => 'Familie Beispiel',
    'Notes' => "Bei Störung zuerst die Sicherung F3 prüfen.\nWartung jährlich im März.", 'ExtraSecretKeywords' => 'fernwartung, ',
]);
$m->ApplyChanges();

// Ausgaben würden in Symcon den Rückgabewert verfälschen
$quiet = function (callable $call, bool $expect, string $message, string $what) use (&$m) {
    ob_start();
    $r = $call();
    $out = ob_get_clean();
    check($r === $expect && $out === '', $what . ': Rückgabewert ohne Ausgabe');
    check(preg_match('/^(✅|⚠️) ' . preg_quote($message, '/') . '/u', $m->GetLastMessage()) === 1, $what . ': Meldung');
};
$quiet(fn () => @$m->GenerateDiff(), false, 'Kein Übergabestand', 'GenerateDiff() ohne Übergabestand');
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate()');
$busy = new ReflectionMethod('AnlagenDoku', 'busyHint');
check($busy->invoke($m, ['instances' => [['configNote' => ''], ['configNote' => ADOK_Collector::NOTE_OWN]]]) === '' && strpos($m->GetLastMessage(), 'Unvollständig') === false, 'Generate(): vollständig ohne Hinweis');
check(strpos($busy->invoke($m, ['instances' => [5 => ['configNote' => ADOK_Collector::NOTE_BLOCKED], 7 => ['configNote' => ''], 9 => ['configNote' => ADOK_Collector::NOTE_BLOCKED]]]), '⚠️ Unvollständig: Bei 2 Instanzen') === 1, 'Generate(): Hinweis bei ausgelastetem System');
$quiet(fn () => $m->CheckDocuments(), false, 'Keine eingefrorenen Dokumente', 'CheckDocuments() ohne Übergabestand');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() ohne Übergabestand');
check(strpos($m->GetLastMessage(), 'enthält keine Prüfsummen, weil noch keine') !== false, 'Leistungsnachweis: Hinweis ohne eingefrorene Dokumente');
$quiet(fn () => $m->SaveBaseline(), true, 'Übergabestand vom', 'SaveBaseline()');

// Ausgegeben werden nur PDFs. Für die Inhaltsprüfungen liefert $doc bei diesen drei Namen denselben Inhalt vor dem Satz.
$private = fn (string $name, ...$args) => (new ReflectionMethod('AnlagenDoku', $name))->invoke($GLOBALS['m'], ...$args);
$doc = function (string $ident) use ($private): string {
    if (in_array($ident, ['TechnikDoku', 'BetreiberDoku', 'Leistungsnachweis'], true)) {
        check(@IPS_GetObjectIDByIdent($ident, 23900) === false, 'keine HTML-Datei ' . $ident);
        $s = $private('collect');
        if ($ident === 'Leistungsnachweis') {
            [$r, $survey, $compare, $reference] = $private('record', $s);
            return $r->renderService($survey, $compare, $reference);
        }
        $r = $private('manuals', $s, $private('rooms', $s));
        return $ident === 'BetreiberDoku' ? $r->renderBetreiber() : $r->renderTechnik($private('ReadPropertyBoolean', 'IncludeVariables'));
    }
    $id = IPS_GetObjectIDByIdent($ident, 23900);
    return (string) base64_decode(IPS_GetMediaContent($id));
};
$technik = $doc('TechnikDoku');
$betreiber = $doc('BetreiberDoku');
$baseline = $doc('Baseline');

// Eingefrorene Dokumente und ihre Prüfsummen
$sum = fn (string $ident) => hash('sha256', $doc($ident));
$grouped = fn (string $hash) => implode(' ', str_split(substr($hash, 32), 8));
$pdfText = function (string $pdf): string {
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $all);
    return implode("\n", array_map(fn ($s) => (string) (@gzuncompress($s) ?: $s), $all[1]));
};
// Text eines PDFs ohne Leerraum, damit umbrochene Zellen auffindbar bleiben
$bare = fn (string $s) => (string) preg_replace('/\s+/u', '', $s);
$frozenIdents = ['TechnikPdfFest', 'BetreiberPdfFest', 'Baseline'];
foreach ($frozenIdents as $ident) {
    noCanary($doc($ident) . $pdfText($doc($ident)), 'Eingefroren: ' . $ident);
}
check(strpos($m->GetLastMessage(), '3 Dokumente eingefroren') !== false, 'Einfrieren: Meldung nennt die Zahl');
$quiet(fn () => $m->CheckDocuments(), true, 'Alle eingefrorenen Dokumente vom', 'CheckDocuments() unverändert');
check(strpos($m->GetLastMessage(), ADOK_Renderer::checksum($sum('TechnikPdfFest'))) !== false && max(array_map('strlen', preg_grep('/^[0-9a-f ]+$/', explode("\n", $m->GetLastMessage())))) === 35 && substr_count($m->GetLastMessage(), ': unverändert') === 3, 'Prüfen: Prüfsummen in der Meldung');
$before = array_map($sum, $frozenIdents);
$m->setProps(['PlantName' => 'Später umbenannt']);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() nach dem Einfrieren');
check(strpos($pdfText($doc('TechnikPdf')), 'ter umbenannt') !== false && array_map($sum, $frozenIdents) === $before, 'Einfrieren: neuer Lauf lässt die Fassung unberührt');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() mit Prüfsummen');
$record = $doc('Leistungsnachweis');
foreach ($frozenIdents as $n => $ident) {
    check(strpos($record, $grouped($before[$n])) !== false, 'Leistungsnachweis: Prüfsumme ' . $ident);
    check(strpos($pdfText($doc('LeistungsnachweisPdf')), substr($before[$n], 0, 8)) !== false, 'Leistungsnachweis PDF: Prüfsumme ' . $ident);
}
check(strpos($record, 'Prüfsumme (SHA-256)') < strrpos($record, 'Unterschrift') && strpos($m->GetLastMessage(), 'keine Prüfsummen') === false, 'Leistungsnachweis: Prüfsummen über den Unterschriften');
check(strpos($doc('BetreiberDoku') . $doc('TechnikDoku'), 'Prüfsumme (SHA-256)') === false, 'Prüfsummen nur im Leistungsnachweis');
$fid = IPS_GetObjectIDByIdent('TechnikPdfFest', 23900);
$keep = IPS_GetMediaContent($fid);
IPS_SetMediaContent($fid, base64_encode(base64_decode($keep) . ' '));
$quiet(fn () => $m->CheckDocuments(), false, 'Nicht alle eingefrorenen Dokumente', 'CheckDocuments() nach einer Änderung');
check(strpos($m->GetLastMessage(), '❌ Technik-Doku (Übergabestand), PDF: verändert') !== false && strpos($m->GetLastMessage(), "Prüfsumme jetzt:\n" . ADOK_Renderer::checksum($sum('TechnikPdfFest'))) !== false && substr_count($m->GetLastMessage(), ': unverändert') === 2, 'Prüfen: ein Leerzeichen genügt');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() mit veränderter Datei');
check(strpos($doc('Leistungsnachweis'), 'Prüfsumme (SHA-256)') === false && strpos($m->GetLastMessage(), 'verändert wurden oder fehlen') !== false, 'Leistungsnachweis: keine Prüfsummen bei veränderter Datei');
IPS_SetMediaContent($fid, $keep);
$quiet(fn () => $m->CheckDocuments(), true, 'Alle eingefrorenen', 'CheckDocuments() nach dem Zurückspielen');
IPS_DeleteMedia($fid, true);
$quiet(fn () => $m->CheckDocuments(), false, 'Nicht alle', 'CheckDocuments() nach dem Löschen');
check(strpos($m->GetLastMessage(), '❌ Technik-Doku (Übergabestand), PDF: fehlt') !== false, 'Prüfen: gelöschte Datei');
// HTML-Dateien aus früheren Fassungen: weg, sobald ihr Nachfolger da ist, eingefrorene erst mit dem nächsten Übergabestand
foreach (['TechnikDoku', 'BetreiberDoku', 'Leistungsnachweis', 'Aenderungsbericht', 'TechnikDokuFest', 'BetreiberDokuFest'] as $ident) {
    $private('store', $ident, 'alt', 'html', 'alt');
}
$old = fn () => array_values(array_filter(['TechnikDoku', 'BetreiberDoku', 'Leistungsnachweis', 'Aenderungsbericht', 'TechnikDokuFest', 'BetreiberDokuFest'], fn ($i) => @IPS_GetObjectIDByIdent($i, 23900) !== false));
$m->Generate();
$m->GenerateServiceRecord();
$m->GenerateDiff();
check($old() === ['TechnikDokuFest', 'BetreiberDokuFest'], 'Alte HTML-Dateien ersetzt, eingefrorene bleiben: ' . implode(', ', $old()));
$quiet(fn () => $m->SaveBaseline(), true, 'Übergabestand vom', 'SaveBaseline() ersetzt alte Fassung');
check($old() === [], 'Eingefrorene HTML-Dateien mit dem neuen Übergabestand ersetzt');
$m->setProps(['PlantName' => 'PV-Anlage Musterhof <Test & "Zitat">']);
$m->SaveBaseline();
$m->Generate();
$technik = $doc('TechnikDoku');
$betreiber = $doc('BetreiberDoku');
$baseline = $doc('Baseline');

noCanary($technik, 'Technik-Doku');
noCanary($betreiber, 'Betreiber-Doku');
noCanary($baseline, 'Übergabestand');

check(strpos($technik, '192.168.10.20') !== false, 'Technik: Adresse enthalten');
check(strpos($technik, '#20200') !== false, 'Technik: IDs enthalten');
check(strpos($technik, 'Beispiel Shelly') !== false && strpos($technik, '3.20') !== false, 'Technik: Bibliothek mit Version');
check(strpos($technik, 'Skript ist als defekt markiert') !== false, 'Technik: defektes Skript gemeldet');
check(strpos($technik, 'Link zeigt auf nicht vorhandenes Objekt #38888') !== false, 'Technik: toter Link gemeldet');
check(strpos($technik, 'Fehlerstatus 201') !== false, 'Technik: Instanzfehler gemeldet');
check(strpos($technik, 'Leistung abfragen') !== false && strpos($technik, 'Alle 5 Minuten') !== false, 'Technik: Ereignisse');
// Bekannte Grenze der Textsuche: die Zahl 50200 im Kommentar von Skript 40200 zählt als Verwendung von Ereignis 50200
check(in_array(50200, json_decode($baseline, true)['scripts'][40200]['refs'], true), 'Skript-Textsuche: Fehltreffer wie dokumentiert');
check(strpos($technik, 'TechnikDoku') === false && strpos($baseline, '"Technik-Doku"') === false, 'eigene Ausgabedateien nicht dokumentiert');
check(strpos($technik, '&lt;Test &amp; &quot;Zitat&quot;&gt;') !== false && strpos($technik, '<Test &') === false, 'HTML-Escaping');

check(!preg_match('/#\d{5}/', $betreiber), 'Betreiber: keine IDs');
check(strpos($betreiber, '192.168.') === false, 'Betreiber: keine IP-Adressen');
check(!preg_match('/\{[0-9A-F]{8}-/i', $betreiber), 'Betreiber: keine GUIDs');
check(strpos($betreiber, 'Sicherung F3') !== false, 'Betreiber: Hinweise enthalten');
check(strpos($betreiber, 'Störung – bitte Installateur informieren') !== false, 'Betreiber: Störung in Klartext');
check(strpos($betreiber, 'Täglich, um 20:30 Uhr') !== false, 'Betreiber: Automatik als Satz');
check(strpos($betreiber, 'Heizstab Zeitplan') === false, 'Betreiber: inaktive Automatik fehlt');

// ---- PDF der Betreiber-Doku
// Sichtbarer Text eines PDF (Inhaltsströme entpackt), nach UTF-8
$pdfText = function (string $pdf): string {
    $out = '';
    preg_match_all('#<</Filter/FlateDecode/Length (\d+)>>\nstream\n#', $pdf, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[0] as $i => [$head, $pos]) {
        $c = gzuncompress(substr($pdf, $pos + strlen($head), (int) $m[1][$i][0]));
        preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\) Tj/s', $c, $x);
        $out .= implode("\n", array_map('stripslashes', $x[1])) . "\n";
    }
    return mb_convert_encoding($out, 'UTF-8', 'Windows-1252');
};
// Jeder Eintrag der Querverweistabelle muss auf sein Objekt zeigen
$pdfValid = function (string $pdf): bool {
    if (strncmp($pdf, '%PDF-1.4', 8) !== 0 || !preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $m) || substr($pdf, (int) $m[1], 5) !== "xref\n") {
        return false;
    }
    preg_match_all('/^(\d{10}) \d{5} ([nf]) $/m', substr($pdf, (int) $m[1]), $e);
    foreach ($e[1] as $id => $off) {
        if ($e[2][$id] === 'n' && strpos(substr($pdf, (int) $off, 20), $id . " 0 obj\n") !== 0) {
            return false;
        }
    }
    return count($e[1]) > 10;
};
$pdf = $doc('BetreiberPdf');
$text = $pdfText($pdf);
check($pdfValid($pdf), 'PDF: Aufbau gültig');
noCanary($pdf . $text, 'Betreiber-PDF');
check(!preg_match('/#\d{5}|192\.168\.|\{[0-9A-F]{8}-/i', $text), 'PDF: keine IDs, IP-Adressen, GUIDs');
foreach (['Muster Solartechnik GmbH', 'Familie Beispiel', 'Ihre Anlage in Kürze', 'Wärmepumpe', 'Sicherung F3', 'Täglich, um 20:30 Uhr', 'PV-Anlage Musterhof <Test & "Zitat">', 'Seite 1 / '] as $needle) {
    check(strpos($text, $needle) !== false, "PDF enthält „{$needle}“");
}
check(strpos($text, 'Heizstab Zeitplan') === false, 'PDF: inaktive Automatik fehlt');

$p = new ADOK_Pdf('T', str_repeat('Lange Fußzeile ', 30), 0);
$p->heading('Kapitel (1) \\ Test');
$p->paragraph("Zerlegt: U\u{0308}ber 🔥 5 °C → 6 €, ΔT, „Ж“ \xFF");
$p->table(['Kopf', 'B'], array_merge(array_fill(0, 150, ['Zeile', 'x']), [[str_repeat('Endlos', 3000), 'y']]), [1, 1]);
$out = $p->output();
$tx = $pdfText($out);
check($pdfValid($out), 'PDF: große Tabelle gültig');
check(strpos($tx, 'Kapitel (1) \\ Test') !== false, 'PDF: Klammern und Rückstrich');
check(strpos($tx, 'Zerlegt: Über 5 °C -> 6 €, Delta T, „?“') !== false, 'PDF: Sonderzeichen ersetzt');
check(substr_count($tx, 'Kopf') === preg_match_all('#/Type/Page/#', $out), 'PDF: Tabellenkopf auf jeder Seite');
check(substr_count(str_replace("\n", '', $tx), 'Endlos') >= 2900, 'PDF: überlange Zelle vollständig umbrochen');
// Seitenumbruch: Text je Seite
$pdfPages = function (string $pdf) use ($pdfText): array {
    $pages = preg_split('/^Seite \d+ \/ \d+$/mu', $pdfText($pdf)) ?: [];
    return array_values(array_filter(array_map('trim', $pages), fn ($t) => $t !== ''));
};
$short = function (int $lead, int $rows, bool $keep) use ($pdfPages): array {
    $p = new ADOK_Pdf('T', 'Fuss', 0, 'Seite');
    for ($i = 0; $i < $lead; $i++) {
        $p->paragraph('Vorlauf');
    }
    $draw = function () use ($p, $rows): void {
        $p->heading('Gruppe');
        $p->table(['Kopf', 'B'], array_map(fn ($i) => ["Eintrag$i.", 'x'], range(1, $rows)), [1, 1]);
    };
    $keep ? $p->keep($draw) : $draw();
    $out = $p->output();
    return [$pdfPages($out), substr_count($out, '/Dest[')];
};
$splits = 0;
for ($lead = 20; $lead <= 42; $lead++) {
    [$pages, $marks] = $short($lead, 5, true);
    $with = array_values(array_filter($pages, fn ($t) => strpos($t, 'Eintrag') !== false));
    check(count($with) === 1 && strpos($with[0], 'Gruppe') !== false && substr_count(implode($pages), 'Eintrag') === 5 && substr_count(implode($pages), 'Vorlauf') === $lead && $marks === 1, "PDF: kurze Tabelle bleibt bei der Überschrift (Vorlauf $lead)");
    $splits += count(array_filter($short($lead, 5, false)[0], fn ($t) => strpos($t, 'Eintrag') !== false)) > 1 ? 1 : 0;
    [$pages] = $short($lead, 45, true);
    $tail = substr_count((string) end($pages), 'Eintrag');
    check(count($pages) < 2 || $tail >= 2, "PDF: letzte Zeile nicht allein (Vorlauf $lead, $tail)");
    check(substr_count(implode($pages), 'Eintrag') === 45 && strpos($pages[0], 'Eintrag1.') !== false || $lead > 35, "PDF: lange Tabelle beginnt sofort (Vorlauf $lead)");
}
check($splits > 0, 'PDF: ohne Zusammenhalten würde geteilt');
if (function_exists('imagecreatetruecolor')) {
    $img = imagecreatetruecolor(40, 20);
    foreach (['png' => 'imagepng', 'jpeg' => 'imagejpeg'] as $kind => $fn) {
        ob_start();
        $fn($img);
        $bin = (string) ob_get_clean();
        $r = new ADOK_Renderer(json_decode($baseline, true), ['logo' => ADOK_Renderer::logoDataUri($bin)]);
        $with = $r->renderBetreiberPdf($ok);
        check($ok && strpos($with, '/Subtype/Image') !== false && $pdfValid($with), "PDF: Logo $kind");
    }
}
check((new ADOK_Pdf('T', 'F', 0))->brand(str_repeat('kein Bild ', 5), '', '') === false, 'PDF: unlesbares Logo wird gemeldet');

// ---- Technik-Doku als PDF: derselbe Text wie vor dem Satz
$tp = $doc('TechnikPdf');
$tt = $pdfText($tp);
check($pdfValid($tp), 'Technik-PDF: Aufbau gültig');
noCanary($tp . $tt, 'Technik-PDF');
$flat = $bare($tt);
$cells = 0;
$lost = [];
$win = new ReflectionMethod('ADOK_Pdf', 'encode');
$enc = fn (string $s) => $bare(mb_convert_encoding($win->invoke(new ADOK_Pdf('', '', 0), $s), 'UTF-8', 'Windows-1252'));
preg_match_all('~<(td|th|h3|p|li)[^>]*>(.*?)(?=</?(?:td|th|h3|p|li|ul)\b)~s', substr($doc('TechnikDoku'), (int) strpos($doc('TechnikDoku'), '<main>')), $all);
foreach ($all[2] as $piece) {
    foreach (preg_split('~<br ?/?>~', $piece) ?: [] as $part) {
        $part = html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (mb_strlen($part) > 600 || $enc($part) === '') {
            continue;
        }
        $cells++;
        if (strpos($flat, $enc($part)) === false) {
            $lost[$part] = true;
        }
    }
}
check($cells > 500 && !$lost, "Technik-PDF: vollständig ($cells Texte), es fehlt: " . implode(' | ', array_slice(array_keys($lost), 0, 5)));
check(preg_match('/Inhalt\n.*Geräte\n\d+\n/s', $tt) === 1 && strpos($tt, 'Vertraulich') !== false, 'Technik-PDF: Deckblatt mit Inhaltsverzeichnis');
$blocks = (new ReflectionMethod('ADOK_Renderer', 'blocks'))->invoke(new ADOK_Renderer(json_decode($baseline, true)), '<table class="kv small"><tr><th>Kurz</th><td>ja</td></tr><tr><th>Lang</th><td>' . str_repeat('ä', 700) . '</td></tr></table>'
    . '<table><thead><tr><th>Name / Ort</th><th>B</th></tr></thead><tbody>' . str_repeat('<tr><td>x &lt;b&gt; <span class="id">#1</span><br><span class="sub">Keller</span></td><td><span class="lvl err">aus</span></td></tr>', 3) . '</tbody></table>');
$p = new ADOK_Pdf('T', 'F', 0);
$p->compact();
$p->table(['Name', 'Datum', 'Adresse'], array_fill(0, 3, [str_repeat('Name ', 9), '31.07.2026', 'https://example.org/' . str_repeat('x', 60)]), [40, 5, 55]);
$p->table(['Wort', 'Preis'], [['x', 'IPSView Professional 119,90 €']], [30, 5]);
$lines = explode("\n", $pdfText($p->output()));
check(count(array_keys($lines, '31.07.2026', true)) === 3, 'PDF: Datum wird in schmaler Spalte nicht getrennt');
check(!in_array('€', $lines, true) && in_array('119,90 €', $lines, true), 'PDF: € bleibt beim Betrag');
$cell2 = (new ReflectionMethod('ADOK_Renderer', 'blocks'))->invoke(new ADOK_Renderer(json_decode($baseline, true)), '<table><thead><tr><th>A</th></tr></thead><tbody><tr><td>' . nl2br("Autor\nMail") . '</td></tr></tbody></table>')[0]['rows'][0][0];
check($cell2 === "Autor\nMail", 'Technik-PDF: Umbruch in einer Zelle ohne Leerzeile');
check($blocks[0]['t'] === 'pairs' && $blocks[0]['rows'] === [['Kurz', 'ja']] && mb_strlen($blocks[1]['rows'][0][1]) < 660 && strpos($blocks[1]['rows'][0][1], '(gekürzt, insgesamt 700 Zeichen)') !== false, 'Technik-PDF: kurze Werte nebeneinander, lange gekürzt');
check(count($blocks[2]['rows']) === 4 && $blocks[2]['rows'][0] === ['group' => 'Keller'] && $blocks[2]['rows'][1][0]['text'] === 'x <b> #1' && $blocks[2]['rows'][1][1]['err'], 'Technik-PDF: gleicher Ort einmal als Zwischenzeile');

// ---- Stückliste
$rs = json_decode($baseline, true);
$pt = ADOK_Parts::build($rs);
check(array_keys($pt['vendors']) === ['Beispiel Wetterdienst', 'Shelly'], 'Stückliste: Hersteller, Übertragungswege zählen nicht');
check($pt['vendors']['Shelly'][0]['label'] === 'Pro 3EM' && $pt['vendors']['Shelly'][0]['devices'][0]['serial'] === 'SH3-0815-4711', 'Stückliste: Modell und Seriennummer aus Variablen');
check(count($pt['unknown']) === 1 && $pt['unknown'][0]['via'] === 'ModBus' && $pt['unknown'][0]['count'] === 3, 'Stückliste: Hersteller nicht auslesbar');
check(($pt['plain']['Beispiel Aktor'] ?? 0) === 12, 'Stückliste: ohne Angabe nur gezählt');
$man = [['id' => 20200, 'vendor' => 'SMA', 'model' => 'Tripower', 'count' => 1], ['id' => 0, 'vendor' => 'sma', 'model' => 'Home Manager', 'count' => 2],
    ['id' => 22100, 'vendor' => '', 'model' => '', 'count' => 0], ['id' => 30301, 'vendor' => 'BYD', 'model' => '', 'count' => 1], ['id' => 99999, 'vendor' => 'Weg', 'model' => '', 'count' => 1]];
$pm = ADOK_Parts::build($rs, $man);
check(array_keys($pm['vendors']) === ['BYD', 'Shelly', 'SMA'], 'Stückliste: von Hand ergänzt, berichtigt, weggelassen');
$entered = fn (array $rows) => array_column(array_merge(...array_column($rows, 'devices')), 'entered');
check($entered($pm['vendors']['SMA']) === [true, true] && $entered($pm['vendors']['Shelly']) === [false] && $entered($pt['unknown']) === [false, false, false], 'Stückliste: erkannt und eingetragen getrennt');
$countOnly = ADOK_Parts::build($rs, [['id' => 30301, 'vendor' => '', 'model' => '', 'count' => 3]]);
check(!in_array(true, $entered(array_merge($countOnly['unknown'], ...array_values($countOnly['vendors']))), true), 'Stückliste: nur die Anzahl geändert gilt als erkannt');
check(ADOK_Parts::missing($pt) === 3 && ADOK_Parts::missing($pm) === 1 && ADOK_Parts::missing(ADOK_Parts::build(['instances' => []])) === 0, 'Stückliste: Lücken gezählt');
$gap = 'Einträge ohne auslesbaren Hersteller: 3.';
check(strpos($technik, $gap) !== false && strpos($technik, $gap) < strpos($technik, 'SN SH3-0815-4711') && strpos($betreiber, 'ohne auslesbaren Hersteller') === false, 'Stückliste: Lückenhinweis steht am Anfang');
$mh = (new ADOK_Renderer($rs, [], ['parts' => $man]))->renderTechnik();
check(strpos($technik, 'Die meisten davon: ' . $pt['unknown'][0]['label'] . ' (3).') !== false, 'Stückliste: Hinweis nennt die größten Posten');
check(strpos($mh, '<td>eingetragen</td>') !== false && strpos($mh, '<td>erkannt</td>') !== false && strpos($mh, 'Hersteller: 1.') !== false, 'Stückliste: Spalte Angaben');
$full = (new ADOK_Renderer($rs, [], ['parts' => array_map(fn ($r) => ['id' => $r['id'], 'vendor' => 'X', 'model' => '', 'count' => 1], $pt['unknown'][0]['devices'])]))->renderTechnik();
check(strpos($full, 'Einträge ohne auslesbaren Hersteller') === false, 'Stückliste: ohne Lücken kein Hinweis');
check(array_column($pm['vendors']['SMA'], 'count', 'label') === ['Home Manager' => 2, 'Tripower' => 1] && $pm['unknown'][0]['count'] === 1, 'Stückliste: Anzahl und Schreibweise');
$two = $rs;
$two['instances'][24101]['product'] = ['vendor' => 'Allterco', 'serial' => 'sh3-0815-4711'];
$two['instances'][24102]['product'] = ['moduleVendor' => 'Shelly'];
$two['instances'][24102]['moduleName'] = 'Shelly Tile';
$two['instances'][24103]['product'] = ['vendor' => 'panasonic', 'moduleVendor' => 'MQTT'];
check(isset(ADOK_Parts::build($two)['vendors']['Panasonic']), 'Stückliste: Kürzel aus der Konfiguration groß geschrieben');
$pd = ADOK_Parts::build($two);
check(!isset($pd['vendors']['Allterco']) && count($pd['vendors']['Shelly']) === 1 && isset($pd['plain']['Shelly Tile']), 'Stückliste: gleiche Seriennummer einmal, Kacheln nicht');
$old = $rs;
foreach ($old['instances'] as &$oi) {
    unset($oi['product']);
}
unset($oi);
check(ADOK_Parts::build($old)['vendors'] === [], 'Stückliste: Übergabestand älterer Fassung');
check(strpos($technik, 'Stückliste nach Hersteller') !== false && strpos($technik, 'SN SH3-0815-4711') !== false && strpos($betreiber, 'SH3-0815') === false, 'Stückliste nur in der Technik-Doku');
// Software ist kein Gerät, MQTT-Einträge gehören zu ihrem Thema
$dev = fn (string $module, int $conn = 0, string $address = '', array $product = [], string $note = '') => ['moduleId' => '{' . $module . '}', 'moduleName' => $module, 'moduleType' => 3, 'status' => 102, 'connectionId' => $conn, 'address' => $address, 'configNote' => $note, 'product' => $product];
$lib = fn (string $author, array $modules) => ['author' => $author, 'modules' => array_map(fn ($m) => ['id' => '{' . $m . '}'], $modules)];
$sw = ['libraries' => [$lib('Autorin', ['Fahrtenbuch', 'Eigenbau', 'Anzeige']), $lib('Autorin', ['Box', 'BoxSprache', 'BoxGruppe', 'BoxAnzeige']), $lib('Autorin', ['Wolke'])], 'instances' => [
    1 => $dev('Fahrtenbuch', 0, '', ['moduleVendor' => 'autorin']), 2 => $dev('Eigenbau', 0, 'Host: 192.0.2.1', ['moduleVendor' => 'Autorin']), 3 => $dev('Anzeige', 77, '', ['moduleVendor' => 'Autorin']),
    4 => $dev('Box', 0, 'Host: 192.0.2.2', ['moduleVendor' => 'Klang']), 5 => $dev('BoxSprache', 0, '', ['moduleVendor' => 'Klang']), 6 => $dev('Box', 0, '', ['moduleVendor' => 'Klang']),
    10 => $dev('BoxAnzeige', 0, 'DeviceID: 4', ['moduleVendor' => 'Klang']), 7 => $dev('BoxGruppe', 0, '', ['moduleVendor' => 'Klang'], 'x'), 8 => $dev('Wolke', 0, '', ['moduleVendor' => 'Wärme AG']), 9 => $dev('Fremd', 0, '', ['moduleVendor' => 'Ohne Bibliothek'])]];
$objs = fn (array $s) => array_map(fn () => ['type' => 1, 'parent' => 0, 'name' => 'x'], $s['instances']);
$sw['objects'] = $objs($sw);
$sp = ADOK_Parts::build($sw);
check(array_keys($sp['plain']) === ['Anzeige', 'BoxSprache', 'Fahrtenbuch'], 'Stückliste: Software ohne Gerät: ' . json_encode(array_keys($sp['plain'])));
check(array_map(fn ($l) => array_sum(array_column($l, 'count')), $sp['vendors']) === ['Autorin' => 1, 'Klang' => 4, 'Ohne Bibliothek' => 1, 'Wärme AG' => 1], 'Stückliste: Gerät mit Adresse, gestörtes Gerät, Cloud-Gerät und unlesbare Konfiguration bleiben: ' . json_encode($sp['vendors'], JSON_UNESCAPED_UNICODE));
check(ADOK_Parts::vendor($sw, 5) === '' && ADOK_Parts::known($sw) === [2, 4, 6, 10, 7, 8, 9], 'Stückliste: Hersteller einzeln wie in der Liste');
check(array_keys(ADOK_Parts::build($sw, [['id' => 5, 'vendor' => 'Klang', 'model' => 'Mini', 'count' => 1]])['plain']) === ['Anzeige', 'Fahrtenbuch'], 'Stückliste: Eintrag von Hand macht Software zum Gerät');

$mq = fn (string $topic, int $conn = 50) => $dev('MQTT Server Device', $conn, 'Topic: ' . $topic, ['moduleVendor' => 'MQTT']);
$ms = ['instances' => [1 => $mq('WP/main/Temp'), 2 => $mq('WP/main/Druck'), 3 => $mq('WB1/eto'), 4 => $mq('WB1/ate'), 5 => $mq('tele/lampe/STATE'), 6 => $mq('cmnd/lampe/POWER'), 7 => $mq('/Gate/x'), 8 => $mq('+/alle'), 9 => $mq('WB1/eto', 51),
    10 => $dev('Pumpe', 50, 'Host: x, MQTTTopic: WP', ['moduleVendor' => 'Wärme AG']), 11 => $dev('MQTT Server Device', 50, '', ['moduleVendor' => 'MQTT']), 12 => $dev('Sensor', 50, 'Topic: WB1/z', ['moduleVendor' => 'MQTT', 'model' => 'S1'])]];
$ms['objects'] = $objs($ms);
$mp = ADOK_Parts::build($ms);
$rows = [];
foreach ($mp['unknown'] as $r) {
    $rows[] = $r['label'] . ':' . $r['count'] . ':' . $r['merged'];
}
sort($rows);
check($rows === ['Gate:1:1', 'MQTT Server Device:2:0', 'S1:1:0', 'WB1:1:1', 'WB1:1:2', 'lampe:1:2'], 'MQTT: nach Thema und Verbindung zusammengefasst: ' . json_encode($rows));
check($mp['vendors']['Wärme AG'][0]['devices'][0]['also'] === 2 && ADOK_Parts::missing($mp) === 7, 'MQTT: Werte gehören zum Gerät mit demselben Thema');
$mm = ADOK_Parts::build($ms, [['id' => 3, 'vendor' => 'Lader GmbH', 'model' => 'W1', 'count' => 1], ['id' => 5, 'vendor' => '', 'model' => '', 'count' => 0]]);
check($mm['vendors']['Lader GmbH'][0]['devices'][0]['also'] === 1 && !in_array('lampe', array_column($mm['unknown'], 'label'), true) && ADOK_Parts::missing($mm) === 5, 'MQTT: ein Eintrag von Hand genügt für das ganze Gerät, Anzahl 0 lässt es weg');

// Z-Wave: Angaben des Geräts, je Kanal eine Instanz
$zi = fn (string $id, array $more = []) => $more + array_combine(['ManufacturerID', 'ProductType', 'ProductID'], explode(':', $id)) + ['VersionApplication' => '3.2', 'SerialNumber' => '00000000001A2B3C'];
check(ADOK_ZWave::product($zi('010f:0203:1000')) === ['vendor' => 'Fibaro', 'model' => '0203:1000', 'firmware' => '3.2', 'serial' => '00000000001A2B3C'], 'Z-Wave: Hersteller und Kennung');
check(ADOK_ZWave::product($zi('0ABC:0001:0002', ['VersionApplication' => [], 'SerialNumber' => '0000000000000000'])) === ['model' => '0ABC:0001:0002'], 'Z-Wave: unbekannter Hersteller mit Nummer, leere Angaben fehlen');
check(ADOK_ZWave::product($zi('0000:0000:0000')) === [] && ADOK_ZWave::product([]) === [] && ADOK_ZWave::product(['ManufacturerID' => ['x']]) === [], 'Z-Wave: noch nicht abgefragt oder unlesbar');
(function () use ($zi) {
    $keepFx = $GLOBALS['FX'];
    $fx = &$GLOBALS['FX'];
    $zwGuid = ADOK_ZWave::MODULE_GUID;
    $matter = '{72390BA3-67DD-40E1-B907-ECC7889DB620}';
    $mconf = '{6740C65A-8DBA-E62B-25CE-52C855225B70}';
    $mod = fn (string $name, int $type, string $vendor) => ['ModuleName' => $name, 'ModuleType' => $type, 'Vendor' => $vendor, 'LibraryID' => '{LIB-CORE}'] + reset($fx['modules']);
    $fx['modules'] += [$zwGuid => $mod('Z-Wave Module', 3, 'Z-Wave'), $matter => $mod('Matter Composite Device', 3, 'CSA'), $mconf => $mod('Matter Configurator', 4, '')];
    foreach ([61 => [$zwGuid, 7], 62 => [$zwGuid, 7], 63 => [$zwGuid, 8], 64 => [$zwGuid, 9], 65 => [$zwGuid, 10], 66 => [$zwGuid, 250], 67 => [$zwGuid, 250], 71 => [$matter, 1], 72 => [$matter, 2], 73 => [$mconf, 0]] as $id => [$guid, $node]) {
        $fx['objects'][$id] = ['ObjectID' => $id, 'ObjectType' => 1, 'ObjectName' => 'Funk ' . $id, 'ParentID' => 10100, 'ObjectInfo' => '', 'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
        $fx['instances'][$id] = ['InstanceID' => $id, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => $guid]];
        $fx['config'][$id] = $guid === $zwGuid ? ['NodeID' => $node, 'MultiInstanceID' => $id === 62 ? 2 : 0] : ($guid === $matter ? ['NodeId' => $node] : []);
    }
    $fx['zwave'] = [61 => json_encode($zi('010F:0203:1000')), 62 => json_encode($zi('010F:0203:1000')), 63 => json_encode($zi('010F:0203:1000')), 64 => json_encode($zi('0ABC:0001:0002')), 65 => 'kaputt', 66 => json_encode($zi('0002:0005:0004')), 67 => json_encode($zi('0002:0005:0004', ['SerialNumber' => '']))];
    $fx['forms'][73] = ['elements' => [], 'actions' => [['type' => 'Configurator', 'values' => [
        ['id' => 1, 'VendorName' => 'IKEA of Sweden', 'ProductName' => 'MYGGBETT <b>', 'instanceID' => 71], ['id' => 2, 'VendorName' => 'Fremd', 'ProductName' => 'X', 'instanceID' => 20200], ['VendorName' => ['x'], 'instanceID' => 72], 'kaputt']]]];
    $zs = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')), true);
    $zp = ADOK_Parts::build($zs);
    $fib = $zp['vendors']['Fibaro'][0];
    check($fib['label'] === '0203:1000' && $fib['count'] === 2 && array_column($fib['devices'], 'id') === [61, 62, 63], 'Z-Wave: zwei Kanäle zählen einmal, gleiche Seriennummer an zwei Knoten nicht: ' . json_encode($fib));
    check($zp['vendors']['Danfoss'][0]['count'] === 2 && array_column($zp['vendors']['Danfoss'][0]['devices'], 'id') === [66, 67], 'Z-Wave: ungültiger Knoten fasst nicht zusammen');
    check($zp['vendors']['IKEA of Sweden'][0]['label'] === 'MYGGBETT <b>' && !isset($zp['vendors']['Fremd']), 'Matter: Hersteller und Modell aus dem Konfigurator, fremde Zeilen zählen nicht');
    $un = array_column($zp['unknown'], 'count', 'label');
    check($un['0ABC:0001:0002'] === 1 && $un['Z-Wave Module'] === 1 && $un['Matter Composite Device'] === 1, 'Funk: ohne Angaben bleibt der Hersteller offen: ' . json_encode($un));
    $zm = ADOK_Parts::build($zs, [['id' => 62, 'vendor' => 'Eigener', 'model' => '', 'count' => 1], ['id' => 64, 'vendor' => '', 'model' => '', 'count' => 0]]);
    check(array_column($zm['vendors']['Eigener'][0]['devices'], 'id') === [62, 61] && $zm['vendors']['Fibaro'][0]['count'] === 1 && !in_array('0ABC:0001:0002', array_column($zm['unknown'], 'label'), true), 'Z-Wave: Eintrag von Hand gilt für das ganze Gerät, Anzahl 0 lässt es weg');
    check(!array_intersect([61, 71], ADOK_Parts::known($zs)) && ADOK_Parts::vendor($zs, 61) === '', 'Funk: Aktoren werden nicht zur zentralen Technik');
    $zt = (new ADOK_Renderer($zs))->renderTechnik();
    check(strpos($zt, 'Fibaro (2)') !== false && strpos($zt, 'MYGGBETT &lt;b&gt;') !== false && strpos($zt, 'MYGGBETT <b>') === false, 'Funk: Ausgabe in der Technik-Doku');
    $fx['formRaw'][73] = new Exception('kaputt');
    check(!isset((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['instances'][71]['product']['vendor']), 'Matter: Fehler im Konfigurator schadet nicht');
    unset($fx['instances'][71], $fx['instances'][72], $fx['objects'][71], $fx['objects'][72]);
    $GLOBALS['FORMS'] = [];
    (new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '');
    check(!isset($GLOBALS['FORMS'][73]), 'Matter: ohne Geräte wird der Konfigurator nicht gefragt');
    unset($fx);
    $GLOBALS['FX'] = $keepFx;
})();
$mr = json_decode($baseline, true);
$mr['instances'][24101] = ['address' => 'Topic: WP/a', 'product' => ['moduleVendor' => 'MQTT']] + $mr['instances'][24101];
$mr['instances'][24102] = ['address' => 'Topic: WP/b', 'product' => ['moduleVendor' => 'MQTT']] + $mr['instances'][24102];
$mrh = (new ADOK_Renderer($mr))->renderTechnik();
check(strpos($mrh, 'WP<br><span class="sub">Modul Beispiel Aktor, 2 Einträge</span>') !== false && strpos($mrh, '<td>Hersteller fehlt</td>') !== false, 'MQTT: Zeile nennt Thema und Einträge, Hersteller fehlt');

// Der Filter lässt Themen aus Wörtern stehen
$pf = new ADOK_SecretFilter();
foreach (['WP/main/Z1_Heat_Curve_Outside_High_Temp', 'WP/main/Z2_Cool_Curve_Target_Low_Temp', 'haus/keller/heizung/vorlauf_temperatur_2'] as $topic) {
    check($pf->filterText($topic) === $topic, 'Filter: Thema bleibt lesbar: ' . $topic);
}
foreach (['k3Jd82hsLQ90xmZp47TgBvC1nR6yWe5a8UiOoP2s', 'aGVs/bG8gd29ybGQ9PQa1/b2c3d4e5f6g7h8', 'Topic/9f8e7d6c5b4a39281706f5e4d3c2b1a0', 'main/Heat_Curve_k3Jd82hsLQ90xmZp47TgBvC1', 'wort-wort-wort-wort-wort-wort-wort-12'] as $secret) {
    check($pf->filterText($secret) !== $secret, 'Filter: Zufälliges bleibt gesperrt: ' . $secret);
}
$t = microtime(true);
$pf->filterText(str_repeat('abc/', 5000) . '#1');
check(microtime(true) - $t < 1, 'Filter: langer Pfad bremst nicht');

// Fehlerstatus im Klartext
$keepFx = $GLOBALS['FX'];
$GLOBALS['FX']['translate'] = ['Device <b> not reachable, password=CANARY-status' => 'Gerät <b> nicht erreichbar, password=CANARY-status'];
$GLOBALS['FX']['forms'][20300] = ['elements' => [], 'status' => [['code' => 102, 'caption' => 'ok'], ['code' => 201, 'icon' => 'error', 'caption' => 'Device <b> not reachable, password=CANARY-status'], 'kaputt', ['code' => 202]]];
$es = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter(false, ['fernwartung'])))->collect(0, '')), true);
check(strpos($es['instances'][20300]['statusNote'], 'Gerät <b> nicht erreichbar') === 0 && $es['instances'][20200]['statusNote'] === '', 'Status: übersetzter Klartext nur bei Fehlern');
$et = (new ADOK_Renderer($es))->renderTechnik();
check(strpos($et, 'Instanz meldet einen Fehler: Gerät &lt;b&gt; nicht erreichbar') !== false && strpos($et, '(Status 201)') !== false, 'Status: Klartext in den Auffälligkeiten');
noCanary($et, 'Technik-Doku mit Statustext');
$GLOBALS['FX']['formRaw'][20300] = new Exception('kaputt');
check((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['instances'][20300]['statusNote'] === '', 'Status: Fehler im fremden Formular schadet nicht');
unset($GLOBALS['FX']['formRaw'][20300]);
$GLOBALS['FX']['instances'][21300]['InstanceStatus'] = 202;
$GLOBALS['FORMS'] = [];
(new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '');
check(!isset($GLOBALS['FORMS'][21300]), 'Status: Konfigurator wird dafür nicht eigens gefragt');
$GLOBALS['FX'] = $keepFx;

$fx = &$GLOBALS['FX'];
$keep = $fx;
unset($fx['modules']['{11111111-2222-4333-8444-555555555502}']);
$fx['config'][20200] += ['Manufacturer' => '<b>SMA</b>', 'Model' => 'auto', 'Password' => 'CANARY-parts'];
$fx['values'][30404] = 'token=CANARY-serial-123456789';
$ms = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '', [23900])), true);
check($ms['instances'][22100]['product']['moduleVendor'] === '' && $ms['instances'][20200]['product']['vendor'] === '<b>SMA</b>' && !isset($ms['instances'][20200]['product']['model']), 'Stückliste: Modul entfernt, Angaben aus Konfiguration');
$mt = (new ADOK_Renderer($ms))->renderTechnik();
check(strpos($mt, '<b>SMA') === false && strpos($mt . json_encode($ms), 'CANARY-parts') === false && strpos($mt . json_encode($ms), 'CANARY-serial') === false, 'Stückliste: maskiert und gefiltert');
$fx = $keep;
unset($fx, $keep);
$m->setProps(['Parts' => '[{"ObjectID":0,"Vendor":"Panasonic","Model":"Aquarea","Count":1}]']);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit Ergänzung');
check(strpos($doc('TechnikDoku'), 'Panasonic (1)') !== false, 'Instanz: Stückliste ergänzt');
// Das Löschkreuz der Konsole speichert „Kein(e)“ als 1
$m->setProps(['Parts' => '[{"ObjectID":1,"Vendor":"Vaillant","Model":"aroTHERM","Count":1}]', 'RootID' => 1]);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit geleerter Auswahl');
check(strpos($doc('TechnikDoku'), 'Vaillant (1)') !== false, 'Instanz: Zusatzzeile mit geleerter Auswahl');
$m->setProps(['RootID' => 0]);
$m->setProps(['Parts' => '[]']);

// ---- Räume
$rs = json_decode($baseline, true);
$rooms = ADOK_Rooms::fromCategory($rs, 10700);
$eq = ADOK_Rooms::equip($rs, $rooms);
check(array_map(fn ($r) => $r['floor'] . '/' . $r['name'], $eq['rooms']) === ['Erdgeschoss/Wohnzimmer', 'Erdgeschoss/Küche', 'Erdgeschoss/Hauswirtschaftsraum', 'Obergeschoss/Schlafzimmer', 'Obergeschoss/Bad'], 'Räume: Etagen und Reihenfolge');
check(array_column($eq['common'], 'label') === ['Anwesenheit'], 'Räume: überall Vorhandenes nur einmal, ohne Platzhaltername');
check(array_column($eq['rooms'][0]['items'], 'control', 'label') === ['Licht' => true, 'Temperatur' => false, 'Licht Wohnzimmer' => true], 'Räume: bedienbar, unbenannt, tote Verknüpfung');
check(array_column($eq['rooms'][1]['items'], 'label') === ['Licht', 'Temperatur', 'Kaffeemaschine'], 'Räume: ohne Diagramme und Ausgeblendetes');
$st = ['levels' => [['key' => 'og', 'label' => 'OG', 'order' => 2], ['key' => 'eg', 'label' => 'EG', 'order' => 1]], 'rooms' => [
    ['label' => 'Bad', 'level' => 'og', 'order' => 1, 'categoryID' => 10725], ['label' => 'Küche', 'level' => 'eg', 'order' => 2, 'categoryID' => 10712],
    ['label' => 'Wohnen', 'level' => 'eg', 'order' => 1, 'categoryID' => 10711], ['label' => 'Weg', 'level' => 'eg', 'order' => 3, 'categoryID' => 99999], ['label' => 'Garten', 'categoryID' => 10713]]];
check(array_column(ADOK_Rooms::fromStructures($rs, [null, [], $st]), 'name') === ['Wohnen', 'Küche', 'Bad', 'Garten'], 'Raumstruktur: Reihenfolge');
$ren = new ADOK_Renderer($rs, [], ['rooms' => $rooms, 'key' => [['id' => 20300, 'text' => 'Speichert Solarstrom'], ['id' => 99999, 'text' => 'weg']]]);
$bh = $ren->renderBetreiber();
$bt = html_entity_decode(strip_tags(str_replace('<', ' <', $bh)));
foreach (['Derzeit gestört', 'Speichert Solarstrom', 'Sensor Bad', 'In den meisten Räumen vorhanden: Anwesenheit.', 'Temperatur (Bad)', 'Licht (Bad)', 'weitere Automatiken laufen'] as $needle) {
    check(strpos($bt, $needle) !== false, "Betreiber nach Räumen enthält „{$needle}“");
}
check(strpos($bt, 'Unnamed') === false && strpos($bt, 'Leistung abfragen') === false && !preg_match('/\b\d{5}\b/', str_replace('12345', '', $bt)), 'Betreiber nach Räumen: keine Platzhalter, Abfragen, IDs');

foreach (['Wenn etwas nicht funktioniert', 'ein- und ausschalten', 'misst die Temperatur', 'Geräte mit Batterie', 'schwach', 'Weitere Geräte mit Batterie: 2, keine davon schwach. Niedrigster Stand: 40 % (Sensor Hauswirtschaftsraum).'] as $needle) {
    check(strpos($bt, $needle) !== false, "Betreiber ausführlich: enthält „{$needle}“");
}
$bat = ADOK_Guide::batteries($rs);
check(array_column($bat, 'id') === [24112, 24113, 24111] && array_column($bat, 'level') === [null, 40, 85], 'Batterien: schwache und niedrige zuerst');
$old = $rs;
$old['instances'][24112]['battery'] = ['level' => 10, 'time' => $rs['meta']['created'] - 200 * 86400];
$old['instances'][24113]['battery']['level'] = 13;
$b2 = ADOK_Guide::batteries($old);
check(array_column($b2, 'id') === [24113, 24111, 24112] && $b2[0]['low'] && $b2[2]['silent'] > 0, 'Batterien: niedriger Stand gilt als schwach, lange stumme zuletzt');
check(strpos((new ADOK_Renderer($old, [], ['rooms' => $rooms]))->renderBetreiber(), 'keine Meldung seit') !== false, 'Batterien: Hinweis bei fehlender Meldung');
check(strpos($bt, '85 %') === false && strpos($bt, 'Nicht aufgeführt sind stumme') === false, 'Batterien: volle Geräte nicht einzeln');
$plain = fn (array $s) => html_entity_decode(strip_tags(str_replace('<', ' <', (new ADOK_Renderer($s, [], ['rooms' => $rooms]))->renderBetreiber())));
$good = $rs;
$good['instances'][24112]['battery'] = ['level' => 90, 'time' => $rs['meta']['created']];
check(strpos($plain($good), 'Geräte mit Batterie: 3, keine davon schwach. Niedrigster Stand: 40 % (Sensor Hauswirtschaftsraum).') !== false && strpos($plain($good), 'Weitere Geräte mit Batterie') === false, 'Batterien: ohne schwache nur ein Satz');
// Stumme Doppelte: nur weglassen, wenn dasselbe Gerät über ein anderes Modul noch meldet
$twin = $old;
$twin['objects'][24112]['name'] = $twin['objects'][24111]['name'];
$ids = array_column(ADOK_Guide::batteries($twin, $gone), 'id');
check($ids === [24113, 24111, 24112] && $gone === 0, 'Batterien: Namensvetter desselben Moduls bleibt stehen');
$twin['instances'][24112]['moduleName'] = 'Altes Modul';
$ids = array_column(ADOK_Guide::batteries($twin, $gone), 'id');
check($ids === [24113, 24111] && $gone === 1 && strpos($plain($twin), 'noch meldet: 1.') !== false, 'Batterien: alte Einbindung entfällt und wird erwähnt');
$twin['instances'][24111]['battery']['time'] = $rs['meta']['created'] - 200 * 86400;
check(count(ADOK_Guide::batteries($twin, $gone)) === 3 && $gone === 0, 'Batterien: sind beide stumm, bleiben beide stehen');
$demo = $old;
$demo['objects'][24112]['name'] = 'Bad (Demo)';
check(array_column(ADOK_Guide::batteries($demo), 'id') === [24113, 24111], 'Batterien: stummes Demo-Gerät entfällt');
$demo['instances'][24112]['battery']['time'] = $rs['meta']['created'];
check(count(ADOK_Guide::batteries($demo)) === 3, 'Batterien: Demo-Gerät, das meldet, bleibt');
$bedeutungVon = function (array $s, string $label) use ($rooms) {
    $i = array_values(array_filter(ADOK_Rooms::equip($s, $rooms)['rooms'][0]['items'], fn ($x) => $x['label'] === $label));
    return $i ? ADOK_Guide::meaning($s, $i[0]) : null;
};
$sw = $rs;
$sw['links'][51301]['target'] = 24101;
$bedeutung = function (array $s) use ($rooms) {
    $i = array_values(array_filter(ADOK_Rooms::equip($s, $rooms)['rooms'][0]['items'], fn ($x) => $x['label'] === 'Licht'));
    return $i ? [$i[0]['control'], ADOK_Guide::meaning($s, $i[0])] : null;
};
check($bedeutung($sw) === [true, 'ein- und ausschalten'], 'Bedeutung: Schalter');
foreach ([31901 => 'Kindersicherung', 31902 => 'Position'] as $vid => $name) {
    $sw['objects'][$vid] = ['name' => $name] + $sw['objects'][31101];
    $sw['variables'][$vid] = ['type' => 1] + $sw['variables'][31101];
}
check($bedeutung($sw) === [true, 'ein- und ausschalten, einstellbar: Position'], 'Bedeutung: ohne technische Einstellungen');
$ja = $sw;
$ja['objects'][51301]['name'] = 'Jalousie';
check(strpos((new ADOK_Renderer($ja, [], ['rooms' => $rooms]))->renderBetreiber(), 'öffnen und schließen, einstellbar: Position') !== false, 'Bedeutung: Jalousie');
$ja = $sw;
$ja['objects'][31101]['name'] = 'Spannungsversorgung';
$ja['variables'][31101]['type'] = 1;
$ja['objects'][31902]['name'] = 'Status';
check($bedeutung($ja) === [true, 'ein- und ausschalten'], 'Bedeutung: Gerät schaltet selbst, Status ohne Aussage');
unset($sw['objects'][31902], $sw['variables'][31902], $sw['objects'][31101], $sw['variables'][31101]);
check($bedeutung($sw)[0] === false, 'Bedeutung: nur technische Einstellungen heißt nicht bedienbar');
$so = $rs;
$so['links'][51301]['target'] = 24101;
$so['objects'][51301]['name'] = 'Toaster';
$so['objects'][24101]['name'] = 'Toaster';
$art = function (array $s) use ($rooms) {
    $i = array_values(array_filter(ADOK_Rooms::equip($s, $rooms)['rooms'][0]['items'], fn ($x) => $x['label'] === 'Toaster'));
    return array_map(fn ($x) => $x['socket'], $i);
};
check($art($so) === [false], 'Steckdose: ohne Messung nicht erkannt');
foreach ([31903 => 'Wirkleistung Original', 31904 => 'Wirkenergie'] as $vid => $name) {
    $so['objects'][$vid] = ['name' => $name] + $rs['objects'][31111];
    $so['objects'][$vid]['parent'] = 24101;
    $so['variables'][$vid] = $rs['variables'][31111];
}
check($art($so) === [true], 'Steckdose: an eigener Messung erkannt');
$none = $rs;
unset($none['objects'][51340], $none['links'][51340]);
$nt = (new ADOK_Renderer($none, [], ['rooms' => $rooms]))->renderBetreiber();
$sh = (new ADOK_Renderer($so, [], ['rooms' => $rooms]))->renderBetreiber();
check(strpos($sh, 'schaltet nur die Stromzufuhr, nicht das Gerät selbst') !== false && strpos($sh, 'Bei „Steckdose“') !== false && strpos($nt, 'Bei „Steckdose“') === false, 'Steckdose: Beschreibung und Hinweis nur bei Bedarf');
$so['links'][51301]['target'] = 31101;
check($art($so) === [true], 'Steckdose: auch bei Verknüpfung auf den Schalter');
$same = $so;
$same['links'][51330]['target'] = 24102;
$same['objects'][51330]['name'] = 'Toaster';
check(count($art($same)) === 2, 'Steckdose: gleichnamiges Gerät bleibt daneben stehen');
$more = $so;
$more['links'][51301]['target'] = 24101;
$more['objects'][31905] = ['name' => 'Soll-Temperatur'] + $so['objects'][31101];
$more['variables'][31905] = ['type' => 2] + $so['variables'][31101];
check($art($more) === [false], 'Steckdose: Gerät mit eigenen Einstellungen ist keine');
$so['objects'][24101]['name'] = 'Licht Flur';
check($art($so) === [false], 'Steckdose: Licht mit Messung ist keine');
$ra = $rs;
$ra['objects'][51301]['name'] = 'Rauchalarm';
$ra['objects'][31101]['name'] = 'Daten (Boolean)';
$ri = array_values(array_filter(ADOK_Rooms::equip($ra, $rooms)['rooms'][0]['items'], fn ($x) => $x['label'] === 'Rauchalarm'));
check($ri && !$ri[0]['control'] && ADOK_Guide::meaning($ra, $ri[0]) === 'meldet Rauch', 'Bedeutung: Rauchmelder wird abgelesen, nicht bedient');

// Türschloss, Markise, Jalousie als Verknüpfung auf den Wert, Klartext für Fachbegriffe
$wert = function (string $label, string $device, string $name, int $type, string $profile = '', string $custom = '') use ($rs, $bedeutungVon) {
    $s = $rs;
    $s['objects'][51301]['name'] = $label;
    $s['objects'][24101]['name'] = $device;
    $s['objects'][31101]['name'] = $name;
    $s['variables'][31101] = ['type' => $type, 'profile' => $profile, 'customProfile' => $custom] + $s['variables'][31101];
    return $bedeutungVon($s, $label);
};
check($wert('Haustür', 'Haustüre', 'Modus', 1, '~DoorLockMode.ZWave') === 'auf- und zuschließen', 'Bedeutung: Türschloss am Profil');
check($wert('Haustür', 'Türschloss', 'Zustand', 0) === 'auf- und zuschließen', 'Bedeutung: Türschloss am Namen');
check($wert('Haustür', 'Eingang', 'Zustand', 1) === 'Wert oder Stufe einstellen', 'Bedeutung: Haustür allein ist kein Schloss');
check($wert('Markise', 'Aktor', 'Position', 1, '~Intensity.100', '~Shutter') === 'aus- und einfahren', 'Bedeutung: Markise');
check($wert('Fenster links', 'Aktor', 'Position', 1, '', '~Shutter') === 'öffnen und schließen', 'Bedeutung: Behang am Profil');
check($wert('Jalousie', 'Aktor', 'Drehwinkel', 1) === 'Wert oder Stufe einstellen', 'Bedeutung: Lamellenwinkel ist kein Öffnen');
$av = $rs;
$av['links'][51301]['target'] = 24101;
$av['objects'][51301]['name'] = 'Wohnzimmer';
$av['instances'][24101]['moduleName'] = 'DenonAVRTelnet';
foreach ([31906 => ['MainZone Power', 0], 31907 => ['Main Mute', 0], 31908 => ['Master Volume', 2]] as $vid => [$name, $type]) {
    $av['objects'][$vid] = ['name' => $name] + $rs['objects'][31101];
    $av['variables'][$vid] = ['type' => $type] + $rs['variables'][31101];
}
check($bedeutungVon($av, 'Wohnzimmer') === 'AV-Receiver: ein- und ausschalten, einstellbar: Stummschaltung, Lautstärke', 'Bedeutung: Verstärker im Klartext');
check(strpos($plain($av), 'Wohnzimmer – Denon AVR Telnet') !== false, 'Räume: Gerät, das nur wie der Raum heißt, bekommt eine Bezeichnung');
$mu = $rs;
$mu['objects'][51301]['name'] = '';
$mu['objects'][31101]['name'] = 'Sensor Multilevel (Lufttemperatur)';
check(strpos(json_encode(ADOK_Rooms::equip($mu, $rooms), JSON_UNESCAPED_UNICODE), ' – Lufttemperatur"') !== false && strpos($plain($mu), 'Multilevel') === false, 'Räume: Z-Wave-Messwert ohne technische Hülle');

// Raum aus dem Gerätenamen
$names = [['name' => 'Kind I'], ['name' => 'Kind II'], ['name' => 'Essen'], ['name' => 'Schlafen'], ['name' => 'HWR'], ['name' => 'WC'], ['name' => 'Gäste-WC'], ['name' => 'Flur'], ['name' => 'Flur'], ['name' => 'Küche'], ['name' => 'Zimmer 1'], ['name' => '7'], ['name' => 'Bad', 'flat' => true], ['name' => 'Wohnzimmer']];
foreach (['TRV Kinderzimmer 2' => 1, 'Thermostat Kind 1' => 0, 'Thermostat Kind' => null, 'Thermostat Esszimmer' => 2, 'Thermostat Schlafzimmer Links' => 3, 'TRV Hauswirtschaft' => 4, 'Sensor Hauswirtschaftsraum' => 4,
    'TRV WC' => 5, 'TRV Gäste WC' => 6, 'Thermostat Flur' => null, 'Licht Küche/Esszimmer' => null, 'TRV 1' => null, 'TRV Zimmer 1' => 10, 'Sensor 7' => null, 'Sensor Bad' => null, 'Living room TRV' => 13, 'Room_Thermostat_Temp' => null, '' => null] as $name => $want) {
    check(ADOK_Rooms::byName($names, (string) $name) === $want, "Raum aus dem Namen: „{$name}“");
}
$th = $rs;
$trv = function (int $id, string $name, string $module, int $status, int $daysAgo) use (&$th, $rs) {
    $th['objects'][$id] = ['name' => $name] + $rs['objects'][24101];
    $th['instances'][$id] = ['moduleName' => $module, 'status' => $status] + $rs['instances'][24101];
    $th['objects'][$id + 1] = ['name' => 'Heizungs-Sollwert', 'parent' => $id] + $rs['objects'][31101];
    $th['variables'][$id + 1] = ['type' => 2, 'updated' => $rs['meta']['created'] - $daysAgo * 86400] + $rs['variables'][31101];
};
$trv(25001, 'TRV Küche Links', 'Matter', 102, 0);
$trv(25003, 'TRV Küche Rechts', 'Matter', 102, 1);
$trv(25005, 'Thermostat Küche', 'Z-Wave', 102, 18);
$trv(25007, 'Thermostat Küche', 'WLAN', 206, 0);
$trv(25009, 'Thermostat Bad', 'WLAN', 206, 40);
$inRoom = fn (array $s, string $room) => array_values(array_filter(array_merge(...array_map(fn ($r) => $r['name'] === $room ? array_column($r['items'], 'label') : [], ADOK_Rooms::equip($s, $rooms)['rooms'])), fn ($l) => (bool) preg_match('/TRV|Thermostat/', $l)));
check($inRoom($th, 'Küche') === ['TRV Küche Links', 'TRV Küche Rechts'], 'Thermostate: im Raum ihres Namens, abgelöste entfallen');
check($inRoom($th, 'Bad') === ['Thermostat Bad'] && (bool) preg_match('/Derzeit gestört.*Thermostat Bad.*Wenn etwas nicht/s', $plain($th)), 'Thermostate: das einzige bleibt auch gestört stehen');
check(strpos($plain($th), 'einstellbar: Solltemperatur') !== false, 'Thermostate: Bedeutung im Klartext');
$cnt = fn (array $s) => ADOK_Survey::measure($s, $rooms)['counts']['heating'];
check($cnt($th) === $cnt($rs) + 3, 'Thermostate: zählen im Aufmaß, abgelöste nicht');
$th['objects'][51330]['name'] = 'Heizung';
$th['links'][51330]['target'] = 25003;
$th['objects'][51330]['parent'] = 10712;
check($inRoom($th, 'Küche') === [], 'Thermostate: eigene Auswahl im Raum geht vor');
$bw = $rs;
$bw['objects'][24112]['name'] = 'Kontakt Küche';
$bw['objects'][24112]['parent'] = 0;
check((bool) preg_match('~Kontakt Küche</td>\s*<td>Küche</td>~u', (new ADOK_Renderer($bw, [], ['rooms' => $rooms]))->renderBetreiber()), 'Batterien: Raum aus dem Gerätenamen');

// Übrig gebliebene Wochenpläne eines Moduls
$lo = $rs;
foreach ([50611 => ['', '14:00'], 50612 => ['PlanEvent', '15:00'], 50613 => ['', '16:00']] as $eid => [$ident, $at]) {
    $lo['objects'][$eid] = ['name' => 'Tagesplan', 'ident' => $ident, 'parent' => 24101] + $rs['objects'][50400];
    $lo['events'][$eid] = ['active' => true, 'schedule' => [['days' => 127, 'points' => [[$at, 'Ein']]]]] + $rs['events'][50400];
}
check(ADOK_Analyzer::supersededPlans($lo) === [50611 => 50612, 50613 => 50612], 'Wochenplan: Überbleibsel erkannt');
$lt = $plain($lo);
check(strpos($lt, '15:00 Ein') !== false && strpos($lt, '14:00 Ein') === false && strpos($lt, '16:00 Ein') === false, 'Wochenplan: nur der verwaltete steht in der Betreiber-Doku');
check(strpos((new ADOK_Renderer($lo))->renderTechnik(), 'demselben Namen am selben Objekt wie #50612') !== false, 'Wochenplan: Hinweis in der Technik-Doku');
$lo['objects'][50612]['ident'] = '';
check(ADOK_Analyzer::supersededPlans($lo) === [] && substr_count($plain($lo), 'Tagesplan') === 3, 'Wochenplan: eigene gleichnamige Pläne bleiben alle stehen');

$before = $GLOBALS['FX']['objects'];
$GLOBALS['FX']['objects'][20200]['ObjectName'] = 'WR ' . $vin . ' max@example.org';
$GLOBALS['FX']['objects'][20200]['ObjectIdent'] = 'V_' . $vin;
$all = json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect());
$GLOBALS['FX']['objects'] = $before;
check(strpos($all, $vin) === false && strpos($all, 'max@example.org') === false, 'Erfassung: Objektname und Pfad ohne Fahrgestellnummer und E-Mail-Adresse');
$GLOBALS['FX']['vanished'] = [59999];
$van = (new ADOK_Collector(new ADOK_SecretFilter()))->collect();
unset($GLOBALS['FX']['vanished']);
check(!isset($van['objects'][59999]) && isset($van['objects'][24101]), 'Erfassung: verschwundenes Objekt wird übersprungen');
$veh = $rs;
$veh['instances'][24112]['moduleName'] = 'Beispiel Vehicle';
check(count(ADOK_Guide::batteries($veh)) === 2, 'Batterien: Fahrzeug-Akku zählt nicht');
check(ADOK_Guide::schedule($rs['events'][50400]) === 'Mo–Fr: 06:30 Ein, 22:00 Aus', 'Wochenplan: Schaltzeiten sortiert und zusammengefasst');
$pts = array_map(fn ($h) => [sprintf('%02d:00', $h), $h % 2 ? 'Ein' : 'Aus'], range(0, 9));
check(ADOK_Guide::schedule(['schedule' => [['days' => 127, 'points' => $pts]]]) === 'Täglich: wechselt mehrmals am Tag', 'Wochenplan: viele Schaltpunkte gekürzt');
check(ADOK_Guide::schedule(['schedule' => [['days' => 0b1100101, 'points' => [['08:00', 'Ein']]]]]) === 'Mo, Mi, Sa, So: 08:00 Ein', 'Wochenplan: einzelne Tage');
$cen = $rs;
$cen['instances'][20200]['moduleName'] = 'InverterHub';
$cen['instances'][20200]['product']['vendor'] = 'Beispiel Solar';
$ids = array_column(ADOK_Guide::central($cen), 'id');
check($ids && $ids[0] === 20200 && in_array(21200, $ids, true), 'Zentrale Technik: erkannt, Zähler zuletzt');
$two2 = $cen;
$two2['instances'][20210]['moduleName'] = 'InverterHub';
$two2['instances'][20210]['product']['vendor'] = 'Beispiel Solar';
$two2['objects'][20210]['name'] = $two2['objects'][20200]['name'];
$two2['instances'][20200]['status'] = 201;
$ids2 = array_column(ADOK_Guide::central($two2), 'id');
check(in_array(20210, $ids2, true) && !in_array(20200, $ids2, true), 'Zentrale Technik: gleiches Gerät einmal, funktionierende Instanz');
$cen['instances'][20200]['moduleName'] = 'InverterHub Tile';
check(!in_array(20200, array_column(ADOK_Guide::central($cen), 'id'), true), 'Zentrale Technik: ohne Kacheln');
check(strpos((new ADOK_Renderer($cen, [], ['rooms' => $rooms]))->renderBetreiber(), 'anhand ihrer Bezeichnung erkannt') !== false && strpos($bt, 'anhand ihrer Bezeichnung') === false, 'Zentrale Technik: eigene Liste geht vor');

// Wärmepumpe über zwei Module und Speicher am Wechselrichter wie im Leistungsnachweis
$ct = $rs;
unset($ct['instances'][20300], $ct['objects'][20300]);
foreach ([20200 => ['InverterHub', 'GoodWe', 'WR Dach'], 21200 => ['HeishaMon', 'HeishaMon', 'Heizung'], 20210 => ['WPHub', 'Panasonic', 'Heizung Cloud']] as $id => [$module, $vendor, $name]) {
    $ct['instances'][$id]['moduleName'] = $module;
    $ct['instances'][$id]['product']['vendor'] = $vendor;
    $ct['objects'][$id]['name'] = $name;
}
$ct['instances'][20200]['storage'] = true;
$ct['instances'][20210]['status'] = 201;
$list = function (array $s) use ($rooms): array {
    preg_match('~<h2[^>]*>[^<]*Zentrale Technik.*?<table.*?</table>~s', (new ADOK_Renderer($s, [], ['rooms' => $rooms]))->renderBetreiber(), $m);
    preg_match_all('~<tr><td>(.*?)</td>~s', $m[0] ?? '', $c);
    return $c[1];
};
check($list($ct) === ['WR Dach', 'Stromspeicher (an WR Dach)', 'Heizung (auch eingebunden über Heizung Cloud)'], 'Zentrale Technik: Wärmepumpe einmal, Speicher am Wechselrichter: ' . json_encode($list($ct), JSON_UNESCAPED_UNICODE));
check((bool) preg_match('/Derzeit gestört.*Heizung Cloud.*Wenn etwas nicht/s', $plain($ct)), 'Zentrale Technik: Störung der zusammengefassten Einbindung bleibt sichtbar');
$ct['instances'][20200]['storage'] = false;
check(count($list($ct)) === 2, 'Zentrale Technik: ohne Speicher keine Zeile');

// Automatiken ohne Namen: Gerät oder Raum statt „ohne Namen“
$un = $rs;
$ev = function (int $id, int $type, int $parent) use (&$un, $rs) {
    $from = [0 => 50600, 1 => 50100, 2 => 50400][$type];
    $un['objects'][$id] = ['name' => 'Unnamed Object (ID: ' . $id . ')', 'parent' => $parent] + $rs['objects'][$from];
    $un['events'][$id] = ['active' => true] + $rs['events'][$from];
};
$un['objects'][40900] = ['name' => 'Aktionsskript', 'parent' => 31210] + $rs['objects'][40200];
$un['scripts'][40900] = $rs['scripts'][40200];
$ev(50701, 2, 31210);
$ev(50702, 1, 40900);
$ev(50703, 0, 31105);
$ut = $plain($un);
foreach (['Kaffeemaschine, Wochenplan', 'Kaffeemaschine, feste Uhrzeit', 'Status – Aktionsskript', 'Licht (Bad), automatisch', 'Nachtlicht'] as $needle) {
    check(strpos($ut, $needle) !== false, "Automatik ohne Namen: enthält „{$needle}“");
}
check(strpos($ut, 'ohne Namen') === false, 'Automatik ohne Namen: kein leerer Name');
$un['objects'][24120]['name'] = '';
check(strpos($plain($un), 'ohne Namen') !== false, 'Automatik ohne Namen: Gerät ebenfalls ohne Namen');

$dup = $rs;
foreach ([50601, 50602] as $eid) {
    $dup['objects'][$eid] = ['name' => 'Rollo bei Wert 31115 (31111)'] + $rs['objects'][50400];
    $dup['events'][$eid] = ['active' => true, 'schedule' => [], 'scheduleActions' => ['Plan A', 'Plan B', 'Plan C', 'Plan D', 'Plan E']] + $rs['events'][50400];
}
$dt = (new ADOK_Renderer($dup, [], ['rooms' => $rooms]))->renderBetreiber();
check(substr_count($dt, 'Wochenplan (Plan A / Plan B / Plan C / …)') === 1 && strpos($dt, 'Rollo bei Wert</td>') !== false, 'Automatiken: Gleiches einmal, lange Pläne gekürzt, ohne IDs');
check(strpos($dt, '3 weitere Automatiken') !== false, 'Automatiken: Zählung der übrigen');

// Eine große Anlage bleibt kurz: 40 Räume mit je 30 Werten, 600 Automatiken
$big = $rs;
$bigRooms = [];
for ($i = 0; $i < 40; $i++) {
    $cat = 60000 + $i;
    $big['objects'][$cat] = ['type' => 0, 'name' => "Raum $i", 'parent' => 0, 'position' => $i, 'hidden' => false] + $rs['objects'][10711];
    $bigRooms[] = ['floor' => 'Etage ' . intdiv($i, 10), 'name' => "Raum $i", 'id' => $cat];
    for ($j = 0; $j < 30; $j++) {
        $vid = 70000 + $i * 100 + $j;
        $big['objects'][$vid] = ['type' => 2, 'name' => "Messwert Nummer $j", 'parent' => $cat, 'position' => $j, 'hidden' => false] + $rs['objects'][31111];
        $big['variables'][$vid] = $rs['variables'][$j % 2 ? 31111 : 31101];
        if ($j < 15) {
            $big['objects'][$vid + 10000] = ['type' => 4, 'name' => "Ereignis $i/$j", 'parent' => $vid] + $rs['objects'][50600];
            $big['events'][$vid + 10000] = ['triggerVar' => $vid] + $rs['events'][50600];
        }
    }
}
for ($i = 0; $i < 300; $i++) {
    $big['objects'][90000 + $i] = ['name' => "Melder $i"] + $rs['objects'][24111];
    $big['instances'][90000 + $i] = $rs['instances'][24111];
}
$pages = preg_match_all('#/Type/Page/#', (new ADOK_Renderer($big, [], ['rooms' => $bigRooms]))->renderBetreiberPdf());
check($pages <= 10, "große Anlage: höchstens 10 Seiten (ist $pages)");
$m->setProps(['RoomsRootID' => 10700, 'KeyDevices' => '[{"ObjectID":20200,"Text":"Wandelt Solarstrom um"}]']);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit Räumen');
check(strpos($m->GetLastMessage(), 'Keine Räume') === false && strpos($doc('BetreiberDoku'), 'Wandelt Solarstrom um') !== false && strpos($doc('BetreiberDoku'), 'Hauswirtschaftsraum') !== false, 'Instanz: Räume und zentrale Technik');
$m->setProps(['RoomsRootID' => 0, 'KeyDevices' => '[]']);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() ohne Räume');
check(strpos($m->GetLastMessage(), 'Keine Räume gefunden') !== false, 'Instanz: Hinweis ohne Räume');
$objId = new ReflectionMethod($m, 'objectId');
check([$objId->invoke(null, 0), $objId->invoke(null, 1), $objId->invoke(null, 10700)] === [0, 0, 10700], 'Instanz: 0 und 1 gelten als keine Auswahl');

// ---- Abhängigkeiten
$snap = json_decode($baseline, true);
$used = ADOK_Analyzer::usedBy($snap);
$by = fn (int $id) => array_column($used[$id] ?? [], 'how', 'by');
check(($by(30211)[50200] ?? '') === 'Auslöser', 'Abhängigkeit: Auslöser');
check(isset($by(30211)[23100]), 'Abhängigkeit: Instanz-Referenz');
check(($by(30301)[50200] ?? '') === 'Bedingung', 'Abhängigkeit: Bedingung');
check(isset($by(30202)[40200]), 'Abhängigkeit: Skript');
check(isset($by(30410)[50300]), 'Abhängigkeit: Aktionsparameter');
check(isset($by(40100)[30501]), 'Abhängigkeit: Aktionsskript');
check(!isset($by(30201)[12000]), 'Archiv nicht als Abhängigkeit');
check(ADOK_Analyzer::chain($snap, 20200) === [20110, 20100], 'Verbindungskette');

// ---- Vergleich
$fx = &$GLOBALS['FX'];
$fx['objects'][20210]['ObjectName'] = 'Netzzähler neu';
$fx['config'][20200]['Poller'] = 2000;
$fx['config'][21100]['Password'] = 'CANARY-mqtt-Passw0rt-NEU';
$fx['instances'][20300]['InstanceStatus'] = 102;
$fx['scriptContent'][40100] .= "// Änderung\n";
$fx['events'][50400]['EventActive'] = true;
$fx['libraries']['{LIB-EMS}']['Version'] = '1.0';
unset($fx['objects'][51200], $fx['links'][51200]);
$fx['objects'][30999] = ['ObjectID' => 30999, 'ObjectType' => 2, 'ObjectName' => 'Neue Variable', 'ParentID' => 10600, 'ObjectInfo' => '',
    'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
$fx['variables'][30999] = ['VariableType' => 0, 'VariableProfile' => '', 'VariableCustomProfile' => '', 'VariableAction' => 0, 'VariableCustomAction' => 0, 'VariableUpdated' => 0];
unset($fx);

$quiet(fn () => $m->GenerateDiff(), true, 'Änderungsbericht erzeugt', 'GenerateDiff()');
$diffText = $pdfText($doc('AenderungsberichtPdf'));
noCanary($doc('AenderungsberichtPdf') . $diffText, 'Änderungsbericht');
check($pdfValid($doc('AenderungsberichtPdf')), 'Änderungsbericht: Aufbau gültig');
foreach (['Netzzähler neu', 'Konfiguration „Poller“', '5000', '2000', 'Neue Variable', 'Alter Zähler', 'Zeilen (geändert)', 'Beispiel EMS', 'Fehler (201)'] as $needle) {
    check(strpos($bare($diffText), $bare($needle)) !== false, "Änderungsbericht enthält „{$needle}“");
}
$new = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '', [23900]), JSON_PRESERVE_ZERO_FRACTION), true);
$same = ADOK_Differ::diff($new, $new);
check(!$same['added'] && !$same['removed'] && !$same['changed'] && !$same['libraries'], 'Vergleich mit sich selbst ist leer');

// ---- Benutzernamen anzeigen
$m->setProps(['ShowUsernames' => true]);
ob_start();
$m->Generate();
ob_end_clean();
$t2 = $doc('TechnikDoku');
check(strpos($t2, 'CANARY-mqtt-user') !== false, 'Benutzername sichtbar, wenn eingeschaltet');
noCanary($t2, 'Technik-Doku mit Benutzernamen', ['CANARY-mqtt-user']);
check(strpos($t2, 'Passw0rt') === false, 'Passwort bleibt gefiltert');

// ---- Öffentliche Adressen anzeigen, danach wieder ausblenden: Der Änderungsbericht zeigt sie nicht mehr
$m->setProps(['ShowUsernames' => false, 'ShowPublicAddresses' => true]);
ob_start();
$m->Generate();
$m->SaveBaseline();
$t4 = $doc('TechnikDoku');
$m->setProps(['ShowPublicAddresses' => false]);
$m->Generate();
$m->GenerateDiff();
ob_end_clean();
check(strpos($t4, 'api.example.org') !== false && strpos($doc('TechnikDoku'), 'api.example.org') === false && strpos($doc('TechnikDoku'), '*** öffentliche Adresse ***') !== false && strpos($doc('TechnikDoku'), '192.168.10.20') !== false, 'Schalter: öffentliche Adressen');
check(strpos($pdfText($doc('AenderungsberichtPdf')), 'example.org') === false && strpos($m->GetLastMessage(), '0 geändert') !== false, 'Änderungsbericht: alte öffentliche Adressen bleiben verborgen: ' . $m->GetLastMessage());
noCanary($t4, 'Technik-Doku mit öffentlichen Adressen');

// ---- Teilbaum
$m->setProps(['ShowUsernames' => false, 'RootID' => 10200]);
ob_start();
$m->Generate();
ob_end_clean();
$t3 = $doc('TechnikDoku');
check(strpos($t3, 'Wechselrichter 1') !== false && strpos($t3, 'Wetterprognose') === false, 'Teilbaum: nur PV-Anlage');
check(strpos($t3, 'Modbus TCP Wechselrichter') !== false, 'Teilbaum: Verbindungskette nachgezogen');
noCanary($t3, 'Technik-Doku Teilbaum');

// ---- Formular
$GLOBALS['FX'] = adok_fixture();
$GLOBALS['FX']['objects'][23900] = ['ObjectID' => 23900, 'ObjectType' => 1, 'ObjectName' => 'Anlagendoku', 'ParentID' => 10100, 'ObjectInfo' => '',
    'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
$m = new AnlagenDoku(23900);
$m->Create();
$locale = json_decode((string) file_get_contents(__DIR__ . '/../AnlagenDoku/locale.json'), true)['translations']['de'];
$form = function (string $language = 'en') use (&$m): array {
    $m->language = $language;
    return json_decode($m->GetConfigurationForm(), true);
};
$panels = fn (array $f) => array_map(fn ($p) => $p['name'] ?? $p['caption'], $f['elements']);
$panel = function (array $f, string $name): array {
    foreach ($f['elements'] as $p) {
        if (($p['name'] ?? '') === $name) {
            return $p;
        }
    }
    return [];
};
$walk = function (array $items) use (&$walk): array {
    $all = [];
    foreach ($items as $i) {
        $all[] = $i;
        $all = array_merge($all, $walk($i['items'] ?? []));
    }
    return $all;
};
$subject = ['PanelCompany', 'PanelPlant', 'PanelOrder', 'PanelOperator', 'PanelTerms', 'PanelMaintenance', 'PanelParts', 'PanelModules', 'PanelScope', 'PanelSecrets', 'PanelOutput'];
$f = $form();
check($panels($f) === array_merge(['PurposeIntroPanel', 'NewsPanel', 'DocPanel'], $subject, ['LayoutPanel', 'ForumHintPanel', '🧡  About this module']), 'Formular: Reihenfolge der Bereiche');
$url = (new ReflectionClassConstant('AnlagenDoku', 'FORUM_URL'))->getValue();
check(($panel($f, 'ForumHintPanel') !== []) === ($url !== ''), 'Formular: Feedback nur mit Forum-Thread');
check(count($panel($f, 'LayoutPanel')['items'][2]['values']) === count($subject), 'Aufbau: alle Fachbereiche in der Liste');

// Feedback-Bereich mit gesetztem Thread
if (!class_exists('AnlagenDokuForum')) {
    $code = (string) file_get_contents(__DIR__ . '/../AnlagenDoku/module.php');
    $code = (string) preg_replace("/FORUM_URL = '[^']*'/", "FORUM_URL = 'https://community.symcon.de/t/1'", $code);
    $code = str_replace(['class AnlagenDoku ', '__DIR__'], ['class AnlagenDokuForum ', var_export(realpath(__DIR__ . '/../AnlagenDoku'), true)], $code);
    eval(substr($code, strpos($code, 'class AnlagenDokuForum ')));
}
$mf = new AnlagenDokuForum(23900);
$mf->Create();
$mf->language = 'en';
$ff = json_decode($mf->GetConfigurationForm(), true);
$fp = $panel($ff, 'ForumHintPanel');
check(array_column($fp['items'] ?? [], 'type') === ['Label', 'Button', 'Button'] && array_slice($panels($ff), -3) === ['LayoutPanel', 'ForumHintPanel', '🧡  About this module'], 'Feedback: ein Satz, zwei Knöpfe, vor „Über dieses Modul“');
$mf->AckForumHint();
check($panel(json_decode($mf->GetConfigurationForm(), true), 'ForumHintPanel') === [], 'Feedback: bleibt nach „Verstanden“ weg');

$m->AckPurposeIntro();
check($panels($form())[0] === 'NewsPanel' && in_array(['PurposeIntroPanel', 'visible', false], $m->formUpdates, true), 'Formular: „Wozu“ bleibt nach „Verstanden“ weg');
check(strpos((string) json_encode($form('de'), JSON_UNESCAPED_UNICODE), 'Neu bis Version 0.4.0') !== false, 'Formular: Neuigkeiten nennen die Version');
$m->AckNews();
check($panels($form())[0] === 'DocPanel' && in_array(['NewsPanel', 'visible', false], $m->formUpdates, true), 'Formular: Neuigkeiten bleiben nach „Verstanden“ weg');
$m->ShowNews();
check($panels($form())[0] === 'NewsPanel', 'Formular: Neuigkeiten lassen sich erneut anzeigen');
$m->AckNews();

// Aufbau
$layout = [['Key' => 'PanelOutput', 'Pos' => 1, 'Opened' => true], ['Key' => 'PanelCompany', 'Pos' => 1, 'Closed' => true, 'Opened' => true], ['Key' => 'PanelScope', 'Hidden' => true, 'Closed' => true, 'Pos' => 5], ['Key' => 'Gibtsnicht'], 'kaputt'];
$m->setProps(['FormLayout' => json_encode($layout)]);
$f = $form('de');
check(array_slice($panels($f), 1, 3) === ['PanelCompany', 'PanelOutput', 'PanelPlant'], 'Aufbau: Position, bei Gleichstand Standardfolge');
check($panel($f, 'PanelCompany')['expanded'] === false && $panel($f, 'PanelOutput')['expanded'] === true, 'Aufbau: zugeklappt vor aufgeklappt');
check(($panel($f, 'PanelScope')['visible'] ?? true) === false && $panel($f, 'PanelScope')['items'] !== [], 'Aufbau: ausgeblendet, aber mit Feldern');
check($panel($f, 'LayoutPanel')['caption'] === '🪟  Formular: Aufbau (1 ausgeblendet)' && strpos($panel($f, 'LayoutPanel')['items'][0]['caption'], 'Umfang') !== false, 'Aufbau: Ausgeblendetes wird genannt');
check(strpos($m->ResetFormLayout(), '✅') === 0 && in_array(['ReloadForm'], $m->formUpdates, true), 'Aufbau: Zurücksetzen meldet Ergebnis');
check(array_slice($panels($form()), 1, count($subject)) === $subject, 'Aufbau: Standard nach Zurücksetzen');
$m->setProps(['FormLayout' => json_encode(array_slice($layout, 0, 1))]);
check($panels($form())[2] === 'PanelOutput', 'Aufbau: neue Einstellung gilt wieder');
$m->setProps(['FormLayout' => 'kein JSON']);
check(array_slice($panels($form()), 1, count($subject)) === $subject, 'Aufbau: unlesbare Einstellung schadet nicht');

// Beschriftungen, Erklärungen, Übersetzung
$f = $form();
$inputs = ['ValidationTextBox', 'SelectFile', 'SelectCategory', 'SelectObject', 'CheckBox', 'NumberSpinner', 'Select', 'List'];
foreach ($walk(array_merge($f['elements'], $f['actions'])) as $i) {
    $texts = array_merge([$i['caption'] ?? '', $i['confirm'] ?? ''], array_column($i['columns'] ?? [], 'caption'));
    foreach (array_filter($texts) as $text) {
        $dynamic = strpos($text, 'Version ') === 0 || preg_match('/^(✅|⚠️|ℹ️|🔗|✏️)/u', $text);
        check(isset($locale[$text]) || $dynamic, 'Formular: deutsche Fassung für „' . $text . '“');
    }
    if (in_array($i['type'], $inputs, true)) {
        check(mb_strlen($i['caption']) <= 40 && mb_strlen($locale[$i['caption']]) <= 40, 'Formular: Beschriftung höchstens 40 Zeichen: ' . $i['caption']);
    }
}
foreach ($f['elements'] as $p) {
    foreach ($p['items'] ?? [] as $n => $i) {
        if (substr($i['name'] ?? '', -4) === 'Hint') {
            $before = array_column(array_slice($p['items'], max(0, $n - 2), min($n, 2)), 'name');
            check(in_array(substr($i['name'], 0, -4), $before, true), 'Formular: ' . $i['name'] . ' steht beim Feld');
        }
    }
}
foreach (array_merge(glob(__DIR__ . '/../libs/*.php'), glob(__DIR__ . '/../AnlagenDoku/*.php')) as $file) {
    $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file)), fn ($t) => !is_array($t) || $t[0] !== T_WHITESPACE));
    foreach ($tokens as $n => $t) {
        if (!is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING) {
            continue;
        }
        $text = stripslashes(substr($t[1], 1, -1));
        if (is_array($tokens[$n - 2] ?? 0) && $tokens[$n - 2][1] === 't' && $tokens[$n - 1] === '(') {
            check(isset($locale[$text]), basename($file) . ':' . $t[2] . ' deutsche Fassung für „' . $text . '“');
        }
        $regex = in_array($text[0] ?? '', ['/', '#'], true) || basename($file) === 'Pdf.php' || $text === 'spannungsversorgung';
        check($regex || !preg_match('/[äöüßÄÖÜ]|\b(nicht|keine|wird|und|der|die|das)\b/u', $text) || basename($file) === 'Rooms.php' || basename($file) === 'Guide.php', basename($file) . ':' . $t[2] . ' kein deutscher Text im Code: ' . $text);
    }
}
foreach ([ADOK_Analyzer::OBJECT_TYPES ?? [], [ADOK_SecretFilter::MASK, ADOK_SecretFilter::EMPTY, ADOK_Collector::NOTE_OWN, ADOK_Collector::NOTE_FORM, ADOK_Collector::NOTE_CONFIG, ADOK_Collector::NOTE_BLOCKED]] as $set) {
    foreach ($set as $text) {
        check(isset($locale[$text]), 'deutsche Fassung für „' . $text . '“');
    }
}
foreach ($locale as $en => $de) {
    preg_match_all('/%[sd]/', $en, $a);
    preg_match_all('/%[sd]/', $de, $b);
    check($a[0] === $b[0], 'Platzhalter gleich in „' . $en . '“');
}

$captions = array_column($panel($form('de'), 'PanelOutput')['items'], 'caption');
check(!preg_match('/Ordner|Pfad/', implode(' ', $captions)), 'Ausgabe: kein Ordner für Kopien');
foreach (array_merge(glob(__DIR__ . '/../libs/*.php'), [__DIR__ . '/../AnlagenDoku/module.php']) as $file) {
    check(!preg_match('/\b(file_put_contents|fopen|fwrite|unlink|mkdir|rename|copy|tempnam|scandir|glob|readfile)\s*\(/', (string) file_get_contents($file)), basename($file) . ' greift auf keine lokalen Dateien zu');
}

// Einrichtungsassistent: Die Skripte laufen hier so, wie die Konsole sie ausführt, ohne Standardwerte für Parameter
foreach (['UIWizardOpen', 'UIWizardStore', 'UIWizardBack', 'UIWizardRooms', 'UIWizardSummary', 'UIWizardApply'] as $fn) {
    if (!function_exists('ADOK_' . $fn)) {
        eval('function ADOK_' . $fn . '(int $id, ...$args) { $GLOBALS["WIZ_CALLS"][] = ["' . $fn . '", count($args), (new ReflectionMethod($GLOBALS["WIZ"], "' . $fn . '"))->getNumberOfParameters()]; return $GLOBALS["WIZ"]->' . $fn . '(...$args); }');
    }
}
if (!function_exists('IPS_RequestAction')) {
    function IPS_RequestAction(int $id, string $ident, $value): bool { $GLOBALS['WIZ']->RequestAction($ident, $value); return true; }
}
$script = function (string $code, array $values) { // [Rückgabe, Ausgabe]
    $id = 23900;
    extract($values);
    ob_start();
    $result = eval($code);
    return [$result, ob_get_clean()];
};
$m->setProps(['FormLayout' => '[]', 'CompanyName' => 'Alt GmbH', 'RoomsRootID' => 1]);
$GLOBALS['WIZ'] = $m;
$GLOBALS['WIZ_CALLS'] = [];
check(!in_array('WizardButton', $panels($form()), true), 'Assistent: erscheint nicht vor Symcon 9.1');
foreach (['9.0' => false, '9.1' => true, '10.0' => true] as $version => $shown) {
    $GLOBALS['KERNEL_VERSION'] = (string) $version;
    check(in_array('WizardButton', $panels($form()), true) === $shown, 'Assistent: Symcon ' . $version);
}
$f = $form();
$order = $panels($f);
check(array_search('WizardButton', $order, true) === array_search('DocPanel', $order, true) + 1, 'Assistent: steht über den Fachbereichen');
$wiz = $panel($f, 'WizardButton');
$pages = $wiz['popup']['pages'];
check(array_column($pages, 'name') === ['company', 'plant', 'rooms', 'summary'], 'Assistent: vier Seiten');
check(!array_filter($pages, fn ($p) => isset($p['validate']) || isset($p['nextPage'])), 'Assistent: keine Seite sperrt „Weiter“');
$fields = array_merge(...array_map(fn ($p) => is_array($p['items']) ? $p['items'] : [], $pages));
$formNames = array_column($walk(array_merge(array_filter($f['elements'], fn ($p) => ($p['name'] ?? '') !== 'WizardButton'), $f['actions'])), 'name');
$names = array_values(array_filter(array_column($fields, 'name')));
$names[] = 'WizardRooms';
$names[] = 'WizardRoomsStatus';
check($names === array_unique($names) && !array_intersect($names, $formNames), 'Assistent: eigene, eindeutige Feldnamen');
foreach (array_merge([$wiz['caption'], $wiz['popup']['caption']], array_column($pages, 'caption'), array_column($fields, 'caption')) as $text) {
    check(isset($locale[$text]), 'Assistent: deutsche Fassung für „' . $text . '“');
}
check($fields[1]['value'] === 'Alt GmbH', 'Assistent: beginnt mit den gespeicherten Angaben');

foreach ($pages as $n => $p) {
    $own = is_array($p['items']) ? array_filter(array_column($p['items'], 'name')) : ['WizardRooms'];
    foreach (['onConfirm', 'onUndo'] as $key) {
        preg_match_all('/\$(\w+)/', $p[$key] ?? '', $used);
        check(!array_diff($used[1], $own, ['id']), 'Assistent: Seite ' . ($n + 1) . ' nutzt in ' . $key . ' nur eigene Felder');
    }
    check($n === 3 || ($p['onUndo'] ?? '') !== '', 'Assistent: „Zurück“ auf Seite ' . ($n + 1) . ' möglich');
}
$updates = fn (): array => array_column(array_filter($m->formUpdates, fn ($u) => $u[1] === 'value'), 2, 0);

// Öffnen mit ungespeicherten Eingaben im Formular
$m->language = 'de';
$m->formUpdates = [];
$name = "Neu & Söhne 'Bau' \"X\"";
$opened = ['CompanyName' => $name, 'CompanyAddress' => 'Weg 9', 'CompanyContact' => '', 'PlantName' => 'Haus', 'PlantLocation' => '', 'Operator' => '', 'RoomsRootID' => 1];
$script($wiz['onClick'], $opened);
check($updates() === ['WizardCompany' => $name, 'WizardAddress' => 'Weg 9', 'WizardContact' => '', 'WizardPlant' => 'Haus', 'WizardLocation' => '', 'WizardOperator' => ''], 'Assistent: übernimmt ungespeicherte Eingaben, ohne Auswahlfeld');

// Raumauswahl
$house = null;
foreach ($GLOBALS['FX']['objects'] as $oid => $o) {
    $kids = array_filter($GLOBALS['FX']['objects'], fn ($c) => $c['ParentID'] === $oid && $c['ObjectType'] === 0);
    if ($oid > 1 && $o['ObjectType'] === 0 && array_filter(array_keys($kids), fn ($k) => (bool) array_filter($GLOBALS['FX']['objects'], fn ($c) => $c['ParentID'] === $k && $c['ObjectType'] === 0))) {
        $house = $oid;
    }
}
check($house !== null, 'Assistent: Prüfanlage hat Geschosse');
$m->formUpdates = [];
[$roomItems, $out] = $script($pages[2]['items'], []);
check($out === '' && $roomItems[1]['type'] === 'SelectCategory' && $roomItems[1]['value'] === 1 && strpos($roomItems[0]['caption'], 'Die Betreiber-Doku') === 0, 'Assistent: Raumseite auf Deutsch');
$script($roomItems[1]['onChange'], ['WizardRooms' => $house]);
check($m->formUpdates[0][0] === 'WizardRoomsStatus' && preg_match('/^✏️ Eigene Auswahl .*: \d+ Räume\. \S.*Küche/u', (string) $m->formUpdates[0][2]) === 1, 'Assistent: nennt die gefundenen Räume: ' . $m->formUpdates[0][2]);

// Alle Seiten nacheinander, jede sieht nur die eigenen Felder
$run = function (array $in, array $opened) use ($script, $pages, $wiz, $m): array {
    $script($wiz['onClick'], $opened);
    foreach ([['WizardCompany', 'WizardAddress', 'WizardContact'], ['WizardPlant', 'WizardLocation', 'WizardOperator'], ['WizardRooms']] as $n => $own) {
        $script($pages[$n]['onConfirm'], array_intersect_key($in, array_flip($own)));
    }
    [$items, $noise] = $script($pages[3]['items'], []);
    $m->formUpdates = [];
    [, $out] = $script($pages[3]['onConfirm'], []);
    return [$noise === '' ? array_column((array) $items, 'caption') : [], $out];
};
$in = ['WizardCompany' => ' Muster GmbH ', 'WizardAddress' => 'Weg 1', 'WizardContact' => '', 'WizardPlant' => 'Haus', 'WizardLocation' => '', 'WizardOperator' => 'Familie', 'WizardRooms' => $house];
[$captions, $out] = $run($in, $opened);
check(in_array('Firma: Muster GmbH', $captions, true) && in_array('Standort: nicht angegeben', $captions, true) && count($captions) === 12, 'Assistent: Zusammenfassung');
check(!preg_match('/Company|Apply|not specified/', implode(' ', $captions)), 'Assistent: Zusammenfassung auf Deutsch');
check($updates() === ['CompanyName' => 'Muster GmbH', 'CompanyAddress' => 'Weg 1', 'CompanyContact' => '', 'PlantName' => 'Haus', 'PlantLocation' => '', 'Operator' => 'Familie', 'RoomsRootID' => $house], 'Assistent: trägt genau seine Felder ein');
check(strpos($out, '✅') === 0 && strpos($out, 'Änderungen übernehmen') !== false && (new ReflectionMethod($m, 'ReadPropertyString'))->invoke($m, 'CompanyName') === 'Alt GmbH', 'Assistent: speichert nicht selbst');
$run(['WizardRooms' => 0] + $in, $opened);
check(!array_key_exists('RoomsRootID', $updates()), 'Assistent: „Kein(e)“ und 0 gelten als gleich');
$run(['WizardRooms' => 0] + $in, ['RoomsRootID' => $house] + $opened);
check($updates()['RoomsRootID'] === 1, 'Assistent: Auswahl lässt sich aufheben');
$run([], []);
check($updates()['CompanyName'] === 'Alt GmbH' && !array_key_exists('RoomsRootID', $updates()), 'Assistent: nicht gelieferte Felder leeren keine Einstellung');

// Zurück und Abbrechen
$script($wiz['onClick'], $opened);
$script($pages[0]['onConfirm'], ['WizardCompany' => 'Zwischenstand', 'WizardAddress' => '', 'WizardContact' => '']);
$m->formUpdates = [];
$script($pages[0]['onUndo'], []);
check($updates() === ['WizardCompany' => 'Zwischenstand', 'WizardAddress' => '', 'WizardContact' => ''], 'Assistent: „Zurück“ behält die Eingaben');
$m->formUpdates = [];
$script($wiz['onClick'], $opened);
check($updates()['WizardCompany'] === $name, 'Assistent: nach „Abbrechen“ zählt wieder das Formular');
check(!array_filter($GLOBALS['WIZ_CALLS'], fn ($c) => $c[1] !== $c[2]) && count($GLOBALS['WIZ_CALLS']) >= 5, 'Assistent: alle Aufrufe mit voller Parameterzahl');
unset($GLOBALS['KERNEL_VERSION']);
$m->setProps(['CompanyName' => '', 'RoomsRootID' => 1]);

// Statuszeilen
$m->language = 'de';
$status = function (int $id) use ($m): string {
    $m->formUpdates = [];
    $m->RequestAction('RoomsStatus', $id);
    return $m->formUpdates[0][2];
};
check(strpos($status(0), 'ℹ️ Keine Kategorie gewählt') === 0, 'Statuszeile: keine Räume');
$guid = (new ReflectionClassConstant('AnlagenDoku', 'ROOMS_GUID'))->getValue();
$saved = $GLOBALS['FX'];
foreach ([23901 => ['Ruht', 104], 23902 => ['Echt', 102]] as $rid => [$rname, $rstatus]) {
    $GLOBALS['FX']['objects'][$rid] = ['ObjectID' => $rid, 'ObjectName' => $rname] + $GLOBALS['FX']['objects'][23900];
    $GLOBALS['FX']['instances'][$rid] = ['InstanceID' => $rid, 'ConnectionID' => 0, 'InstanceStatus' => $rstatus, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => $guid]];
}
$GLOBALS['FX']['modules'][$guid] ??= ['ModuleID' => $guid, 'ModuleName' => 'Raumstruktur', 'ModuleType' => 3, 'LibraryID' => ''];
check(strpos($status(0), '„Echt“ #23902') !== false && strpos($status(0), '⚠️') === false, 'Statuszeile: aktive Raumstruktur geht vor: ' . $status(0));
$GLOBALS['FX']['instances'][23902]['InstanceStatus'] = 104;
check(strpos($status(0), '⚠️') === 0, 'Statuszeile: warnt, wenn keine Raumstruktur aktiv ist: ' . $status(0));
$GLOBALS['FX'] = $saved;
check(strpos($status(99999), '⚠️ Die gewählte Kategorie gibt es nicht mehr') === 0, 'Statuszeile: Kategorie fehlt');
check(strpos($status(10100), '⚠️') === 0 || strpos($status(10100), '✏️ Eigene Auswahl') === 0, 'Statuszeile: eigene Auswahl');
$GLOBALS['FX']['instances'][23900] = ['InstanceID' => 23900, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}']];
$m->setProps(['FormLayout' => '[]']);
$m->ApplyChanges();
$m->formUpdates = [];
ob_start();
$ok = $m->Generate();
ob_end_clean();
$progress = array_values(array_filter($m->formUpdates, fn ($u) => $u[0] === 'RunProgress'));
check(strpos($form('de')['actions'][4]['caption'], 'ℹ️ Noch kein Übergabestand') === 0, 'Statuszeile: kein Übergabestand');
ob_start();
$m->SaveBaseline();
ob_end_clean();
check(strpos($form('de')['actions'][4]['caption'], '✅ Übergabestand vom') === 0, 'Statuszeile: Übergabestand');
$write = new ReflectionMethod($m, 'WriteAttributeString');
$write->invoke($m, 'BaselineSchema', '');
check(strpos($form('de')['actions'][4]['caption'], '⚠️ Der Übergabestand') === 0, 'Statuszeile: Übergabestand aus älterer Fassung');
check($ok && $progress === [['RunProgress', 'visible', true], ['RunProgress', 'visible', false]], 'Fortschritt: erscheint und verschwindet');
check(strpos($form('de')['actions'][0]['caption'], '✅ Doku zuletzt erzeugt am') === 0, 'Statuszeile: letzter Lauf');

// Englische Ausgabe
$m->setProps(['ExtraSecretKeywords' => 'fernwartung']);
$m->language = 'en';
ob_start();
$m->Generate();
ob_end_clean();
check(strpos($m->GetLastMessage(), '✅ Documentation created') === 0, 'Englisch: Meldung');
$html = $doc('BetreiberDoku');
check(strpos($doc('BetreiberPdf'), '/Lang(en)') !== false && strpos($html, 'Your system at a glance') !== false && strpos($html, 'Ihre Anlage') === false, 'Englisch: Betreiber-Doku');
noCanary($html . $doc('TechnikDoku'), 'Englische Dokumente');

// ---- Leistungsnachweis
ADOK_Text::use('adok_german');
$GLOBALS['FX'] = adok_fixture();
$snap = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, ''), JSON_PRESERVE_ZERO_FRACTION), true);
$roomList = ADOK_Rooms::fromCategory($snap, 10700);
$sv = ADOK_Survey::measure($snap, $roomList, [['id' => 20200, 'text' => ''], ['id' => 20200, 'text' => 'doppelt'], ['id' => 1, 'text' => 'fehlt']]);
check($sv['counts']['light'] === 5 && $sv['counts']['socket'] === 1, 'Aufmaß: Lampen und Steckdose');
check($sv['counts']['inverter'] === 1 && $sv['central']['inverter'] === ['Wechselrichter 1'], 'Aufmaß: von Hand genannte zentrale Technik zählt einmal');
$sum = [];
foreach ($sv['rooms'] as $r) {
    foreach ($r['kinds'] as $k => $labels) {
        $sum[$k] = ($sum[$k] ?? 0) + count($labels);
    }
}
$isRoom = fn ($k) => ADOK_Survey::CATALOG[$k][1] === 'room';
$total = array_filter($sv['counts'], fn ($n, $k) => $n > 0 && $isRoom($k), ARRAY_FILTER_USE_BOTH);
ksort($sum);
ksort($total);
check($sum === $total, 'Aufmaß: Räume ergeben die Summe');
check(ADOK_Survey::measure($snap, array_merge($roomList, $roomList))['counts'] === ADOK_Survey::measure($snap, $roomList)['counts'], 'Aufmaß: doppelt verknüpft zählt einmal');

// Kleine Anlage mit Sonderfällen
$o = fn (int $type, string $name, int $parent) => ['type' => $type, 'name' => $name, 'parent' => $parent, 'position' => 0, 'hidden' => false];
$v = fn (int $type, int $action = 0) => ['type' => $type, 'action' => $action, 'customAction' => 0];
$mini = ['objects' => [0 => $o(0, '', 0), 1 => $o(0, 'Bad', 0), 2 => $o(0, 'Flur', 0), 10 => $o(1, 'Deckenleuchte', 1), 11 => $o(2, 'Status', 10), 12 => $o(2, 'Helligkeit', 10),
    20 => $o(1, 'Aktor 2-fach', 0), 21 => $o(2, 'Licht Spiegel', 20), 22 => $o(2, 'Licht Dusche', 20), 23 => $o(6, 'Licht Spiegel', 1), 24 => $o(6, 'Licht Dusche', 1), 25 => $o(6, 'Licht Spiegel', 2),
    30 => $o(1, 'Rollladen', 1), 31 => $o(2, 'Status', 30), 40 => $o(1, 'Heizung', 1), 41 => $o(2, 'Solltemperatur', 40), 50 => $o(1, 'Bad', 1), 51 => $o(2, 'Temperatur', 50), 60 => $o(3, 'Alles aus', 1),
    70 => $o(6, 'Lampe an', 1), 71 => $o(6, 'Lampe hell', 2)],
    'instances' => [], 'links' => [23 => ['target' => 21], 24 => ['target' => 22], 25 => ['target' => 21], 70 => ['target' => 11], 71 => ['target' => 12]],
    'variables' => [11 => $v(0, 10010), 12 => $v(1, 10010), 21 => $v(0, 10020), 22 => $v(0, 10020), 31 => $v(0, 10030), 41 => $v(2, 10040), 51 => $v(2)],
    'events' => [80 => ['active' => true, 'type' => 2, 'timeType' => 0], 81 => ['active' => false, 'type' => 2, 'timeType' => 0], 82 => ['active' => true, 'type' => 1, 'timeType' => 2]], 'archive' => ['variables' => []]];
foreach ([10, 20, 30, 40, 50] as $id) {
    $mini['instances'][$id] = ['moduleType' => 3, 'moduleName' => 'Gerät', 'status' => 102, 'connectionId' => 0];
}
$got = array_filter(ADOK_Survey::measure($mini, [['floor' => '', 'name' => 'Bad', 'id' => 1], ['floor' => '', 'name' => 'Flur', 'id' => 2]])['counts']);
check($got === ['light' => 2, 'dim' => 1, 'blinds' => 1, 'heating' => 1, 'climate' => 1, 'sequence' => 1, 'schedule' => 1], 'Aufmaß: Kanäle einzeln, Gerät mit mehreren Werten einmal, Dimmen vor Schalten: ' . json_encode($got));

// Gateways: mehrere möglich, Instanzen übereinander zählen einmal, Netzwerkdienste nicht
$net = $mini;
$gw = function (int $id, string $name, int $type, string $module, int $conn) use (&$net, $o) {
    $net['objects'][$id] = $o(1, $name, 0);
    $net['instances'][$id] = ['moduleType' => $type, 'moduleName' => $module, 'status' => 102, 'connectionId' => $conn];
};
foreach ($net['instances'] as $id => $x) {
    $net['instances'][$id]['connectionId'] = 0;
}
$gw(200, 'Stick', 1, 'Serial Port', 0);
$gw(201, 'Z-Wave Stick', 2, 'Z-Wave Gateway', 200);
$gw(202, 'Z-Wave Lan', 2, 'Z-Wave Gateway', 0);
$gw(203, 'KNX Schnittstelle', 1, 'KNX IP Interface', 0);
$gw(204, 'KNX', 2, 'KNX Gateway', 203);
$gw(205, 'MQTT', 2, 'MQTT Server', 0);
$gw(206, 'Wechselrichter', 2, 'ModBus Gateway', 0);
foreach ([210 => 201, 211 => 201, 212 => 204, 213 => 205, 214 => 206] as $id => $conn) {
    $gw($id, 'Gerät ' . $id, 3, $conn === 205 ? 'Zigbee2MQTT Device' : 'Gerät', $conn);
}
$found = ADOK_Survey::measure($net, []);
check(array_column($found['gateways'], 'devices', 'name') === ['Z-Wave Stick' => 2, 'KNX Schnittstelle' => 1, 'Zigbee2MQTT' => 1, 'Z-Wave Lan' => 0] && $found['counts']['gateway'] === 4, 'Aufmaß: Gateways: ' . json_encode($found['gateways']));

// Ein Gerät, mehrere Anzeigen; Kachel; Name, der nur den Raum nennt; Melder mit Nebenfunktion
$add = function (int $id, string $name, int $parent, int $type = 1, string $module = 'Z-Wave Module') use (&$mini, $o) {
    $mini['objects'][$id] = $o($type, $name, $parent);
    if ($type === 1) {
        $mini['instances'][$id] = ['moduleType' => 3, 'moduleName' => $module, 'status' => 102, 'connectionId' => 0];
    }
};
$add(100, 'Sensor Diele', 0);
$add(101, 'Bewegungssensor', 100, 2);
$add(102, 'Beleuchtung', 100, 2);
$add(103, 'Helligkeit', 2, 6);
$add(104, 'Bewegung', 2, 6);
$add(105, 'Empfindlichkeit', 100, 2);
$add(106, 'Empfindlichkeit', 2, 6);
$add(110, 'Anwesenheit', 2, 1, 'Residency tile');
$add(120, 'Wohnzimmer', 2, 1, 'SonosPlayerDevice');
$add(121, 'Lautstärke', 120, 2);
$mini['links'] += [103 => ['target' => 102], 104 => ['target' => 101], 106 => ['target' => 105]];
$mini['variables'] += [101 => $v(0), 102 => $v(2), 105 => $v(1, 10100), 121 => $v(1, 10120)];
$two = ADOK_Survey::measure($mini, [['floor' => '', 'name' => 'Diele', 'id' => 2]]);
$diele = $two['rooms'][0]['kinds'];
check($two['counts']['motion'] === 1 && $two['counts']['climate'] === 0 && ($diele['motion'] ?? []) === ['Bewegung'], 'Aufmaß: Melder mit Helligkeit zählt einmal als Melder: ' . json_encode($diele));
check(($diele['other'] ?? []) === ['Wohnzimmer – Sonos Player'], 'Aufmaß: unklarer Name mit Gerät: ' . json_encode($diele));

// Wärmepumpen: ein Gerät über zwei Module, Speicher am Wechselrichter
$pump = function (array $devices) use ($o): array {
    $s = ['objects' => [0 => $o(0, '', 0)], 'instances' => [], 'links' => [], 'variables' => [], 'events' => [], 'archive' => ['variables' => []]];
    foreach ($devices as $n => [$name, $module, $vendor, $storage]) {
        $s['objects'][500 + $n] = $o(1, $name, 0);
        $s['instances'][500 + $n] = ['moduleType' => 3, 'moduleName' => $module, 'status' => 102, 'connectionId' => 0, 'product' => ['vendor' => $vendor, 'moduleVendor' => '']] + ($storage ? ['storage' => true] : []);
    }
    return ADOK_Survey::measure($s, []);
};
$one = $pump([['Heizung', 'HeishaMon', 'HeishaMon', false], ['Heizung Cloud', 'WPHub', 'panasonic', false]]);
check($one['counts']['heatpump'] === 1 && $one['central']['heatpump'] === ['Heizung (auch eingebunden über Heizung Cloud)'], 'Aufmaß: Wärmepumpe über zwei Module einmal: ' . json_encode($one['central'], JSON_UNESCAPED_UNICODE));
check($pump([['WP 1', 'HeishaMon', 'HeishaMon', false], ['WP 2', 'HeishaMon', 'HeishaMon', false]])['counts']['heatpump'] === 2, 'Aufmaß: zwei Instanzen desselben Moduls bleiben zwei');
$three = $pump([['Cloud', 'WPHub', 'Panasonic', false], ['WP 1', 'HeishaMon', 'HeishaMon', false], ['WP 2', 'HeishaMon', 'HeishaMon', false]]);
check($three['counts']['heatpump'] === 2 && $three['central']['heatpump'] === ['WP 1 (auch eingebunden über Cloud)', 'WP 2'], 'Aufmaß: Kaskade und Cloud: ' . json_encode($three['central'], JSON_UNESCAPED_UNICODE));
check($pump([['WP 1', 'WPHub', 'Vaillant', false], ['WP 2', 'HeishaMon', 'HeishaMon', false]])['counts']['heatpump'] === 2, 'Aufmaß: verschiedene Hersteller bleiben zwei');
$hybrid = $pump([['WR Dach', 'InverterHub', 'GoodWe', true], ['WR Garage', 'InverterHub', 'GoodWe', false]]);
check($hybrid['counts']['inverter'] === 2 && $hybrid['central']['battery'] === ['an WR Dach'], 'Aufmaß: Speicher am Wechselrichter: ' . json_encode($hybrid['central'], JSON_UNESCAPED_UNICODE));
check($pump([['WR', 'InverterHub', 'GoodWe', true], ['Batteriespeicher', 'Modul', 'Beispiel', false]])['central']['battery'] === ['Batteriespeicher'], 'Aufmaß: eigener Speicher zählt nicht doppelt');
check(!isset($pump([['Roboter', 'RoboHub', 'Beispiel', true]])['central']['battery']), 'Aufmaß: Akku anderer Geräte ist kein Stromspeicher');
foreach ([['bat1_soc', 'x', 2, 54, true], ['soc', 'x', 1, 54, true], ['bat_soh', 'x', 1, 98, true], ['', 'Bat.1 SOC', 1, 54, true], ['', 'Batterie-Ladezustand', 1, 54, true], ['soc', 'x', 1, 0, false], ['ctl_soc_min', 'SOC Min. Entladung', 1, 10, false], ['ctl_fastcharge_soc', 'Schnellladung bis SOC (%)', 1, 50, false], ['society', 'x', 1, 5, false], ['soc', 'x', 3, '54', false]] as [$ident, $name, $type, $value, $want]) {
    $GLOBALS['FX'] = adok_fixture();
    $GLOBALS['FX']['objects'][30202]['ObjectIdent'] = $ident;
    $GLOBALS['FX']['objects'][30202]['ObjectName'] = $name;
    $GLOBALS['FX']['variables'][30202]['VariableType'] = $type;
    $GLOBALS['FX']['variables'][30202]['VariableUpdated'] = 1;
    $GLOBALS['FX']['values'][30202] = $value;
    check(!empty((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['instances'][20200]['storage']) === $want, 'Speicherwert „' . $ident . '“/„' . $name . '“ = ' . $value);
}
$GLOBALS['FX'] = adok_fixture();

// Abgleich
$line = fn (string $key, int $count, string $state = '', bool $ordered = true) => ['key' => $key, 'ordered' => $ordered, 'count' => $count, 'state' => $state, 'note' => ''];
$cmp = ADOK_Survey::compare(['light' => 14, 'blinds' => 2, 'socket' => 3, 'camera' => 0, 'wallbox' => 1, 'dim' => 5] , [$line('light', 12), $line('blinds', 8), $line('socket', 0), $line('camera', 1), $line('scenes', 0), $line('voice', 0, 'open'), $line('dim', 2, 'dropped'), $line('wallbox', 0, 'existing', false), $line('alarm', 0, 'done', false)],
    [['text' => 'Klingel', 'count' => 1, 'ordered' => true, 'state' => '', 'note' => ''], ['text' => 'WLAN', 'count' => 0, 'ordered' => false, 'state' => 'done', 'note' => '']]);
check(array_column($cmp['ordered'], 'state') === ['done', 'dropped', 'less', 'done', 'missing', 'confirm', 'open', 'confirm'], 'Abgleich: Stand je bestellter Leistung');
check(array_column($cmp['ordered'], 'more') === [2, 0, 0, 0, 0, 0, 0, 0], 'Abgleich: Mehrmenge nur bei fester, nicht entfallener Bestellung');
check(array_column($cmp['additional'], 'state') === ['existing', 'done', 'done'], 'Abgleich: zusätzliche Leistungen');

// Über das Modul
$GLOBALS['FX']['objects'][23900] = ['ObjectID' => 23900, 'ObjectType' => 1, 'ObjectName' => 'Anlagendoku', 'ParentID' => 10100, 'ObjectInfo' => '', 'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
$GLOBALS['FX']['instances'][23900] = ['InstanceID' => 23900, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}']];
$m = new AnlagenDoku(23900);
$m->Create();
$m->language = 'de';
$m->setProps(['RoomsRootID' => 10700, 'ExtraSecretKeywords' => 'fernwartung']);
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis ohne Vergleich', 'GenerateServiceRecord() ohne Bestellung');
check(strpos($doc('Leistungsnachweis'), 'Ein bestellter Umfang ist nicht eingetragen') !== false && strpos($doc('Leistungsnachweis'), 'Zusätzlich zum Auftrag') === false, 'Leistungsnachweis ohne Bestellung: nur Aufmaß');
$m->setProps(['OrderRef' => 'A-1 <b>', 'Orders' => json_encode([['Key' => 'light', 'Ordered' => true, 'Count' => 4, 'State' => '', 'Note' => 'Notiz <i>'], ['Key' => 'gibtsnicht', 'Ordered' => true], ['Key' => 'voice', 'Ordered' => true, 'State' => 'unsinn'], 'kaputt']),
    'OrderExtras' => json_encode([['Text' => 'Klingel', 'Ordered' => true, 'Count' => 1, 'State' => 'done'], ['Text' => ' ', 'Ordered' => true]])]);
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis erzeugt: 3 bestellte Leistungen, 2 umgesetzt, 0 teilweise oder offen, 1 zu bestätigen.', 'GenerateServiceRecord()');
$html = $doc('Leistungsnachweis');
check(strpos($html, '1× Licht · 1× Steckdose (Kaffeemaschine)') !== false && preg_match_all('/<td>Küche<\/td>/', $html) === 1, 'Leistungsnachweis: eine Zeile je Raum');
check(strpos($html, 'Variablen: 1000, Visualisierungen: unbegrenzt, Subskription bis 08.12.2029') !== false && strpos($html, 'Ubuntu (Beispiel)') !== false, 'Leistungsnachweis: Rechner und Lizenz');
check(strpos($html, 'A-1 &lt;b&gt;') !== false && strpos($html, 'Notiz &lt;i&gt;') !== false && strpos($html, 'umgesetzt, 1 zusätzlich') !== false, 'Leistungsnachweis: Auftrag, Bemerkung und Mehrmenge');
check(strpos($html, '20210') === false && !preg_match('/#\d{5}/', $html), 'Leistungsnachweis: keine Objekt-IDs');
check(strncmp($doc('LeistungsnachweisPdf'), '%PDF', 4) === 0, 'Leistungsnachweis: PDF');
noCanary($html, 'Leistungsnachweis');
$rows = array_column($panel($form('de'), 'PanelOrder')['items'][2]['values'], null, 'Key');
check(count($rows) === count(ADOK_Survey::CATALOG) && $rows['light']['Ordered'] === true && $rows['light']['Count'] === 4 && $rows['light']['Found'] === '5' && $rows['voice']['Found'] === 'von Hand' && $rows['voice']['State'] === '', 'Katalog: Bestellung und gefundene Menge');
check($panel($form('de'), 'PanelOrder')['items'][2]['rowCount'] === count(ADOK_Survey::CATALOG), 'Katalog: alle Zeilen sichtbar');
check(strpos(end($panel($form('de'), 'PanelOrder')['items'])['caption'], '✅ Gefundene Mengen vom') === 0, 'Katalog: Statuszeile');
foreach (ADOK_Survey::CATALOG as [$text]) {
    check(isset($locale[$text]), 'Katalog: deutsche Fassung für „' . $text . '“');
}

// ---- Lizenzen und Laufzeiten
$noon = mktime(12, 0, 0, 12, 25, 2026);
$day = fn (int $m, int $d, int $y) => mktime(0, 0, 0, $m, $d, $y);
$states = array_map(fn ($t) => ADOK_Terms::state($t, $noon), [0, $day(12, 24, 2026), $day(12, 25, 2026), $day(3, 25, 2027), $day(3, 26, 2027)]);
check($states === ['', 'expired', 'soon', 'soon', ''], 'Laufzeiten: letzter Tag zählt, 90 Tage Vorlauf: ' . json_encode($states));
check(ADOK_Terms::rows([], []) === [] && ADOK_Terms::read('kein JSON') === [], 'Laufzeiten: leer');
$read = ADOK_Terms::read(json_encode([['Key' => 'symcon', 'Name' => 'egal', 'Holder' => 'operator', 'Renewal' => 'installer', 'Expires' => ADOK_Terms::date($day(1, 1, 2020))],
    ['Key' => 'ipsview', 'Edition' => 'Professional', 'Expires' => ADOK_Terms::date($day(2, 1, 2027)), 'After' => 'eigener Text'],
    ['Name' => 'Klima-Cloud', 'Provider' => 'Hersteller', 'Holder' => 'unsinn', 'Expires' => ['year' => 2027, 'month' => 2, 'day' => 31], 'Renewal' => 'auto'], ['Name' => ' '], 'kaputt']));
$rows = ADOK_Terms::rows(['subscription' => $day(12, 8, 2029), 'ipsview' => 0], $read);
check(array_column($rows, 'key') === ['symcon', 'ipsview', ''] && $rows[0]['expires'] === $day(12, 8, 2029) && $rows[0]['holder'] === 'operator' && $rows[0]['name'] === 'Symcon-Subskription', 'Laufzeiten: erkanntes Datum vor gespeichertem, übrige Angaben bleiben');
check($rows[1]['expires'] === $day(2, 1, 2027) && $rows[1]['edition'] === 'Professional' && $rows[1]['after'] === 'eigener Text', 'Laufzeiten: nicht lesbares Datum kommt aus dem Formular');
check($rows[2]['holder'] === '' && $rows[2]['expires'] === 0 && $rows[2]['renewal'] === 'auto', 'Laufzeiten: Unbekanntes wird leer');
check(count(ADOK_Terms::rows(['subscription' => 0], $read)) === 2, 'Laufzeiten: IPSView nur, wenn installiert');
check(ADOK_Terms::rows(['demo' => $day(1, 5, 2027), 'subscription' => 0], [])[0]['name'] === 'Symcon-Testversion', 'Laufzeiten: Testversion');
foreach (array_merge(ADOK_Terms::HOLDERS, ADOK_Terms::RENEWALS) as $text) {
    check($text === '–' || isset($locale[$text]), 'Laufzeiten: deutsche Fassung für „' . $text . '“');
}

$GLOBALS['FX'] = adok_fixture();
$snap = (new ADOK_Collector(new ADOK_SecretFilter(false, ['fernwartung'])))->collect(0, '');
check($snap['system']['license']['ipsview'] === strtotime('today +60 days'), 'IPSView: Ablauf gelesen');
noCanary(json_encode($snap, JSON_UNESCAPED_UNICODE), 'Snapshot mit IPSView-Lizenz');
$sv = ADOK_Survey::measure($snap, []);
check($sv['visuals'] === ['tilevisu' => ['Visualisierung Familie'], 'ipsview' => ['Tablet Flur']] && $sv['counts']['tilevisu'] === 1 && $sv['counts']['ipsview'] === 1, 'Aufmaß: Visualisierungen, Sicherungen zählen nicht');
$off = ADOK_Survey::measure($snap, [], [], [52200, 25100]);
check($off['visuals'] === [] && $off['counts']['tilevisu'] === 0 && $off['counts']['ipsview'] === 0, 'Aufmaß: abgewählte Ansichten zählen nicht');
$GLOBALS['FX']['viewLicense'] = '';
check((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['system']['license']['ipsview'] === 0, 'IPSView: ohne Lizenz kein Datum');
unset($GLOBALS['FX']['modules']['{62BF2392-753F-444F-B4B4-C6F657A22CD4}'], $GLOBALS['FX']['instances'][25200], $GLOBALS['FX']['objects'][25200]);
check(!isset((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['system']['license']['ipsview']), 'IPSView: nicht installiert');

$GLOBALS['FX'] = adok_fixture();
$GLOBALS['FX']['objects'][23900] = ['ObjectID' => 23900, 'ObjectType' => 1, 'ObjectName' => 'Anlagendoku', 'ParentID' => 10100, 'ObjectInfo' => '', 'ObjectIdent' => '', 'ObjectPosition' => 0, 'ObjectIsHidden' => false, 'ObjectIsDisabled' => false];
$GLOBALS['FX']['instances'][23900] = ['InstanceID' => 23900, 'ConnectionID' => 0, 'InstanceStatus' => 102, 'InstanceChanged' => 0, 'ModuleInfo' => ['ModuleID' => '{5BC93252-CA15-4BEA-B3C4-9490AF90BAB5}']];
$m = new AnlagenDoku(23900);
$m->Create();
$m->language = 'de';
// Lizenzen und Kosten der installierten Module
$lib = fn (string $id, string $url = '', string $author = 'X') => ['id' => $id, 'name' => 'Bib <i>', 'author' => $author, 'version' => '1.0', 'build' => 1, 'date' => 0, 'url' => $url, 'modules' => []];
$one = fn (array $l, array $saved = []) => ADOK_Licenses::rows([$l], $saved)[0];
$nrg = '{90286A25-';
$ems = current(array_filter(array_keys(ADOK_LicenseCatalog::LIBRARIES), fn ($k) => strpos($k, $nrg) === 0));
$row = $one($lib(strtolower((string) $ems)));
check($row['use'] === 'ask' && $row['private'] === 'free' && $row['license'] === 'PolyForm Noncommercial 1.0.0' && $row['mail'] === 'dietmar@gureth.eu', 'Lizenzen: Zuordnung über die Kennung, Schreibweise egal');
check($one($lib('{X}', 'https://github.com/dg65/NRGEMS.git'))['use'] === 'ask' && $one($lib('{X}', 'https://github.com/DG65/NRGEMS/tree/beta'))['use'] === 'ask', 'Lizenzen: Zuordnung über das Repo');
check($one($lib('{X}', 'https://github.com/DG65/NRGEMSX'))['use'] === '' && $one($lib('{X}', 'https://github.com/DG65'))['use'] === '' && $one($lib('{X}'))['mail'] === '', 'Lizenzen: Unbekanntes bleibt unbekannt');
check($one($lib('{0945206A-47AA-4FDD-9093-99051E410E82}'))['use'] === 'core', 'Lizenzen: Kern gehört zu Symcon');
$view = '{7F3CC70B-6215-48A8-B870-16683B98AA0B}';
check($one($lib($view))['use'] === 'paid' && $one($lib($view))['private'] === 'paid' && strpos($one($lib($view))['listPrice'], '79,90 €') !== false, 'Lizenzen: IPSView kostenpflichtig mit Listenpreis');
$bad = array_filter(ADOK_LicenseCatalog::LIBRARIES, fn ($l, $k) => !preg_match('/^\{[0-9A-F]{8}(-[0-9A-F]{4}){3}-[0-9A-F]{12}\}$/', $k) || count($l) !== 4 || $l[2] === '' || !isset(ADOK_Licenses::USES[$l[2]]) || ($l[3] !== '' && !filter_var($l[3], FILTER_VALIDATE_EMAIL)), ARRAY_FILTER_USE_BOTH);
check(count(ADOK_LicenseCatalog::LIBRARIES) > 500 && !$bad, 'Lizenzkatalog: Aufbau ' . implode(', ', array_keys($bad)));
foreach (ADOK_Licenses::USES as $text) {
    check(isset($locale[$text]), 'Lizenzen: Übersetzung für ' . $text);
}
$saved = ADOK_Licenses::read(json_encode([['Key' => strtolower($view), 'Price' => ' 100 € <b> ', 'Note' => 'bestellt'], ['Key' => '', 'Price' => '5'], 'kaputt', ['Key' => ['x']]]));
check(count($saved) === 1 && $saved[0]['price'] === '100 € <b>' && ADOK_Licenses::read('kaputt') === [], 'Lizenzen: Formularzeilen lesen');
$ls = json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')), true);
$ls['libraries'] = [$view => $lib($view, '', 'Andreas Brauneis'), $ems => $lib((string) $ems), '{X}' => $lib('{X}')];
$chapter = function (array $costs) use ($ls): string {
    $h = (new ADOK_Renderer($ls, [], ['costs' => $costs]))->renderTechnik();
    $from = strpos($h, '<p>Gewerbliche Nutzung: ');
    return $from === false ? '' : substr($h, $from, strpos($h, '</section>', $from) - $from);
};
$h = $chapter([]);
check(strpos($h, '0 kostenfrei, 1 nur mit Zustimmung des Autors, 1 kostenpflichtig, 1 ohne bekannte Lizenz') !== false && strpos($h, 'info@brownson.at') !== false && strpos($h, 'Listenpreis</td>') !== false && strpos($h, '<td></td></tr>') !== false, 'Lizenztabelle: Summen, E-Mail, Listenpreis, leeres Preisfeld');
check(strpos($h, 'Bib &lt;i&gt;') !== false && strpos($h, '27.12.2026') !== false, 'Lizenztabelle: maskiert, mit Stand');
$h = $chapter($saved);
check(strpos($h, "100 € &lt;b&gt;<br />\nbestellt") !== false && strpos($h, 'Listenpreis</td>') === false, 'Lizenztabelle: eigener Preis geht vor');
$url = $GLOBALS['FX']['libraries']['{LIB-EMS}']['URL'];
$GLOBALS['FX']['libraries']['{LIB-EMS}']['URL'] = 'https://nutzer:CANARY-lib-pass@github.com/demel42/IPSymconSwitchtimeDetermination.git?key=CANARY-lib-key#x';
$seen = (new ADOK_Collector(new ADOK_SecretFilter()))->collect(0, '')['libraries']['{LIB-EMS}'];
check($seen['url'] === 'https://github.com/demel42/IPSymconSwitchtimeDetermination.git' && $one($seen)['use'] === 'ask', 'Bibliothek: Adresse des Autors lesbar und zugeordnet, ohne Zugangsdaten');
$GLOBALS['FX']['libraries']['{LIB-EMS}']['URL'] = $url;
$costs = $panel($form('de'), 'PanelModules')['items'][0];
check(count($costs['values']) === count($GLOBALS['FX']['libraries']) && $costs['values'][0]['Price'] === '' && array_column($costs['values'], 'Use', 'Key')['{LIB-EMS}'] === 'unbekannt' && array_column($costs['values'], 'Use', 'Key')['{LIB-CORE}'] === 'nicht angegeben', 'Formular: installierte Module');
$m->setProps(['RoomsRootID' => 10700, 'ModuleCosts' => json_encode([['Key' => '{LIB-EMS}', 'Price' => '4711 €', 'Note' => 'Angebot']])]);
$costs = array_column($panel($form('de'), 'PanelModules')['items'][0]['values'], null, 'Key');
check($costs['{LIB-EMS}']['Price'] === '4711 €' && $costs['{LIB-EMS}']['Note'] === 'Angebot', 'Formular: Preis bleibt erhalten');
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit Modulpreisen');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() mit Modulpreisen');
$m->SaveBaseline();
$quiet(fn () => $m->GenerateDiff(), true, 'Änderungsbericht', 'GenerateDiff() mit Modulpreisen');
foreach (['TechnikPdf', 'BetreiberPdf', 'LeistungsnachweisPdf', 'AenderungsberichtPdf'] as $ident) {
    $tx = $pdfText($doc($ident));
    check($pdfValid($doc($ident)) && strpos($tx, '4711 €') !== false && strpos($tx, 'Gewerbliche') !== false && strpos($bare($tx), 'BeispielEMS') !== false, $ident . ': Module mit Lizenz und Preis');
}
$idle = json_decode($baseline, true);
foreach ($idle['libraries']['{LIB-EMS}']['modules'] as &$mod) {
    $mod['instances'] = 0;
}
unset($mod);
check(strpos((new ADOK_Renderer($idle))->renderBetreiber(), 'Beispiel EMS') === false && strpos((new ADOK_Renderer($idle))->renderTechnik(), 'Beispiel EMS') !== false, 'Module ohne Instanz nur in der Technik-Doku');
$m = new AnlagenDoku(23900);
$m->Create();
$m->language = 'de';

$list = fn () => $panel($form('de'), 'PanelTerms')['items'][0];
check(array_column($list()['values'], 'Key') === ['symcon', 'ipsview'] && $list()['values'][0]['Expires'] === '{"year":2029,"month":12,"day":8}' && $list()['values'][1]['Expires'] === '{"year":0,"month":0,"day":0}', 'Formular: erkannte Laufzeiten, IPSView erst nach einem Lauf');
$m->setProps(['RoomsRootID' => 10700, 'ExtraSecretKeywords' => 'fernwartung', 'Terms' => json_encode([['Key' => 'ipsview', 'Edition' => 'Standard <b>', 'Holder' => 'operator', 'Renewal' => 'installer'], ['Name' => 'Alarm-SIM', 'Provider' => 'Mobilfunk', 'Expires' => '{"year":2020,"month":1,"day":2}', 'Renewal' => 'auto']])]);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit Laufzeiten');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() mit Laufzeiten');
$soon = date('d.m.Y', strtotime('+60 days'));
foreach (['BetreiberDoku', 'Leistungsnachweis'] as $ident) {
    $html = $doc($ident);
    check(strpos($html, 'Lizenzen und Laufzeiten') !== false && strpos($html, 'IPSView-Subskription (Standard &lt;b&gt;) läuft am ' . $soon . ' ab.') !== false && strpos($html, 'Alarm-SIM ist am 02.01.2020 abgelaufen.') !== false, $ident . ': Laufzeiten mit Hinweis');
    check(strpos($html, '08.12.2029') !== false && strpos($html, 'verlängert sich selbst') !== false && strpos($html, '€') === false, $ident . ': Symcon-Datum, Verlängerung, keine Preise');
    noCanary($html, $ident . ' mit Laufzeiten');
}
foreach (['BetreiberPdf', 'LeistungsnachweisPdf'] as $ident) {
    $lines = explode("\n", $pdfText($doc($ident)));
    check(!array_diff(['Lizenz oder Dienst', 'Anbieter', 'Lizenznehmer', 'Gültig bis', 'Nach Ablauf', 'IPSView-Subskription', '08.12.2029'], $lines), $ident . ': Lizenztabelle ohne getrennte Wörter');
}
check(strpos($doc('Leistungsnachweis'), 'Tablet Flur</td>') !== false, 'Leistungsnachweis: Ansichten mit Namen');
$rows = $list()['values'];
check($rows[1]['Expires'] === ADOK_Terms::date(strtotime('+60 days')) && array_column($rows, 'deletable') === [false, false, true] && $rows[2]['Name'] === 'Alarm-SIM', 'Formular: IPSView-Datum nach dem Lauf, erkannte Zeilen fest');
foreach ($list()['columns'] as $c) {
    if (($c['edit']['type'] ?? '') === 'Select') {
        check(count($c['edit']['options']) === count($c['name'] === 'Holder' ? ADOK_Terms::HOLDERS : ADOK_Terms::RENEWALS) && $c['edit']['options'][0]['value'] === '', 'Formular: Auswahl ' . $c['name']);
    }
}

// ---- Wartungsplan
$read = ADOK_Maintenance::read(json_encode([['Key' => 'backup', 'Interval' => 6, 'Last' => ADOK_Terms::date($day(8, 31, 2026)), 'Who' => 'installer'], ['Key' => 'update', 'Interval' => 0], ['Key' => 'gibtesnicht', 'Name' => 'weg'],
    ['Name' => 'Filter <b>', 'Interval' => 1, 'Last' => ADOK_Terms::date($day(11, 20, 2026)), 'Who' => 'unsinn', 'Note' => 'im Keller'], ['Name' => 'Rauchmelder', 'Interval' => 999], ['Name' => ' '], 'kaputt']));
$tasks = ADOK_Maintenance::rows($read);
check(ADOK_Maintenance::read('kein JSON') === [] && array_column(ADOK_Maintenance::rows([]), 'months') === [12, 12, 12], 'Wartung: Vorgaben ohne Eintrag');
check(array_column($tasks, 'key') === ['backup', 'update', 'firmware', '', ''] && $tasks[3]['who'] === '' && $tasks[4]['months'] === 120 && $tasks[0]['note'] !== '', 'Wartung: Vorgaben zuerst, Unbekanntes leer');
$ws = json_decode($baseline, true);
$ws['meta']['created'] = $noon;
foreach ($ws['instances'] as &$wi) {
    unset($wi['battery']);
}
unset($wi);
$terms = ADOK_Terms::rows(['subscription' => $day(1, 20, 2027)], ADOK_Terms::read(json_encode([['Name' => 'Selbstläufer', 'Expires' => ADOK_Terms::date($day(1, 5, 2027)), 'Renewal' => 'auto'], ['Name' => 'Unnötig', 'Expires' => ADOK_Terms::date($day(1, 5, 2027)), 'Renewal' => 'none'], ['Name' => 'Ohne Datum']])));
$wp = ADOK_Maintenance::plan($ws, $tasks, $terms);
check(array_column($wp, 'name') === ['Filter <b>', 'Verlängern: Symcon-Subskription', 'Datensicherung prüfen', 'Firmware der Geräte prüfen', 'Rauchmelder'], 'Wartung: Reihenfolge nach Termin, abgewählte und selbst verlängernde fehlen: ' . json_encode(array_column($wp, 'name'), JSON_UNESCAPED_UNICODE));
check(array_column($wp, 'due') === [$day(12, 20, 2026), $day(1, 20, 2027), $day(2, 28, 2027), 0, 0] && array_column($wp, 'state') === ['expired', 'soon', '', 'open', 'open'], 'Wartung: Termine, Monatsende und Stand: ' . json_encode(array_column($wp, 'state')));
check(array_column($wp, 'repeat') === ['monatlich', 'bei Ablauf', 'alle 6 Monate', 'jährlich', 'alle 120 Monate'], 'Wartung: Wiederholung in Worten');
$due = fn (int $last, int $months) => ADOK_Maintenance::plan($ws, [['name' => 'x', 'months' => $months, 'last' => $last, 'who' => '', 'note' => '']], [])[0];
check($due($day(12, 25, 2025), 12)['state'] === 'soon' && $due($day(1, 24, 2026), 12)['state'] === 'soon' && $due($day(1, 25, 2026), 12)['state'] === '' && $due($day(2, 29, 2024), 36)['due'] === $day(2, 28, 2027), 'Wartung: 30 Tage Vorlauf, Schaltjahr');
$wb = json_decode($baseline, true);
$wb['instances'][24113]['battery']['time'] = $wb['meta']['created'] - 100 * 86400;
$wp = ADOK_Maintenance::plan($wb, [], []);
check(array_column($wp, 'name') === ['Batterien wechseln', 'Stumme Geräte prüfen'] && array_unique(array_column($wp, 'state')) === ['now'] && $wp[1]['note'] === ADOK_Rooms::clean($wb['objects'][24113]['name']), 'Wartung: schwache und stumme Geräte getrennt, sofort');
$many = $wb;
for ($n = 0; $n < 8; $n++) {
    $many['instances'][90000 + $n] = $wb['instances'][24112];
    $many['objects'][90000 + $n] = ['name' => 'Fühler ' . $n] + $wb['objects'][24112];
}
$note = ADOK_Maintenance::plan($many, [], [])[0]['note'];
check(substr_count($note, ',') === 5 && preg_match('/und 3 weitere$/u', $note) === 1, 'Wartung: lange Namensliste gekürzt: ' . $note);
check(strpos((new ADOK_Renderer($ws))->renderBetreiber(), 'Wartungsplan') === false, 'Wartung: ohne Einträge kein Kapitel');
$html = (new ADOK_Renderer($ws, [], ['care' => $tasks, 'terms' => $terms]))->renderBetreiber();
check(strpos($html, 'Filter &lt;b&gt;') !== false && strpos($html, 'überfällig') !== false && strpos($html, '20.12.2026') !== false && strpos($html, 'heißt: Es ist noch nicht eingetragen') !== false, 'Wartung: Kapitel in der Betreiber-Doku');
check(array_column($panel($form('de'), 'PanelMaintenance')['items'][0]['values'], 'deletable') === [false, false, false], 'Formular: Vorgaben des Wartungsplans fest');
$m->setProps(['Maintenance' => json_encode([['Key' => 'backup', 'Interval' => 6, 'Last' => ADOK_Terms::date(strtotime('-1 month')), 'Who' => 'installer'], ['Name' => 'Filter reinigen', 'Interval' => 3, 'Last' => '{"year":2020,"month":1,"day":2}', 'Who' => 'operator']])]);
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() mit Wartungsplan');
check(strpos($doc('BetreiberDoku'), 'Filter reinigen') !== false && strpos($doc('BetreiberDoku'), '02.04.2020') !== false && strpos($doc('BetreiberDoku'), 'Verlängern: IPSView-Subskription') !== false, 'Generate(): Wartungsplan');
noCanary($doc('BetreiberDoku'), 'Betreiber-Doku mit Wartungsplan');
$lines = explode("\n", $pdfText($doc('BetreiberPdf')));
check(!array_diff(['Arbeit', 'Fällig', 'Wiederholung', 'Zuständig', 'Hinweis', 'Filter reinigen', 'überfällig'], $lines), 'PDF: Wartungsplan ohne getrennte Wörter');
$pm = $panel($form('de'), 'PanelMaintenance')['items'][0];
check($pm['values'][0]['Interval'] === 6 && $pm['values'][3]['Name'] === 'Filter reinigen' && $pm['values'][3]['deletable'] === true && count($pm['columns'][4]['edit']['options']) === 3, 'Formular: gespeicherte Arbeiten');
check(strpos($panel($form('de'), 'PanelParts')['items'][0]['caption'], '⚠️ Einträge ohne auslesbaren Hersteller im letzten Lauf: ') === 0, 'Formular: Lücken der Stückliste');
foreach (ADOK_Maintenance::PRESETS as [$name, $text]) {
    check(isset($locale[$name], $locale[$text]), 'Wartung: deutsche Fassung für „' . $name . '“');
}

// Ansichten abwählen
$views = fn () => array_values(array_filter($panel($form('de'), 'PanelOrder')['items'], fn ($i) => ($i['name'] ?? '') === 'Views'))[0]['values'];
check(array_column($views(), 'Counted', 'Name') === ['Visualisierung Familie' => true, 'Tablet Flur' => true] && array_column($views(), 'Kind') === ['Symcon-Visualisierung', 'IPSView-Ansicht'], 'Formular: Ansichten ohne Sicherungen, alle gezählt: ' . json_encode($views(), JSON_UNESCAPED_UNICODE));
$m->setProps(['Views' => json_encode([['ObjectID' => 52200, 'Counted' => false], ['ObjectID' => 99999, 'Counted' => false], 'kaputt', ['ObjectID' => 25100]])]);
check(array_column($views(), 'Counted', 'Name') === ['Visualisierung Familie' => true, 'Tablet Flur' => false], 'Formular: abgewählte Ansicht bleibt abgewählt');
$quiet(fn () => $m->GenerateServiceRecord(), true, 'Leistungsnachweis', 'GenerateServiceRecord() mit abgewählter Ansicht');
check(strpos($doc('Leistungsnachweis'), 'Tablet Flur</td>') === false && strpos($doc('Leistungsnachweis'), 'Visualisierung Familie') !== false, 'Leistungsnachweis: abgewählte Ansicht fehlt');
check(array_values(array_filter($panel($form('de'), 'PanelOrder')['items'], fn ($i) => ($i['name'] ?? '') === 'Views'))[0]['rowCount'] === 3, 'Formular: Liste der Ansichten wächst mit');
$m->setProps(['Views' => 'kein JSON']);
check(count($views()) === 2, 'Formular: Ansichten bei unlesbarer Einstellung');

echo $fail === 0 ? "OK: $checks Prüfungen bestanden\n" : "$fail von $checks Prüfungen fehlgeschlagen\n";
exit($fail === 0 ? 0 : 1);
