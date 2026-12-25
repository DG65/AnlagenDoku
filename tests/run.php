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

$fail = 0;
$n = 0;
function check(bool $ok, string $what): void
{
    global $fail, $n;
    $n++;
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
    'Extra' => 'UseAuthentication: true', 'Medium' => 'https://example.org/@name/x', 'CountryCode' => 'DE', 'Topic' => 'shelly/wp/power',
];
check((new ADOK_SecretFilter())->filterConfig($harmless)[0] === $harmless, 'harmlose Werte bleiben unverändert');
$t = (new ADOK_SecretFilter())->filterConfig($leaks['Befehlszeile'])[0]['Cmd'];
check(strpos($t, '--host 10.0.0.1') !== false, 'Rest der Befehlszeile bleibt lesbar');
check(strpos((new ADOK_SecretFilter())->filterText('{"Password":"GEHEIM1"}'), 'GEHEIM') === false, 'JSON in freiem Text');
check(strpos((new ADOK_SecretFilter())->filterText("pass\xE4 password=GEHEIM1"), 'GEHEIM') === false, 'ungültiges UTF-8 fällt nicht durch');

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
$quiet = function (callable $call, bool $expect, string $message, string $what) use ($m) {
    ob_start();
    $r = $call();
    $out = ob_get_clean();
    check($r === $expect && $out === '', $what . ': Rückgabewert ohne Ausgabe');
    check(strpos($m->GetLastMessage(), $message) === 0, $what . ': Meldung');
};
$quiet(fn () => @$m->GenerateDiff(), false, 'Kein Übergabestand', 'GenerateDiff() ohne Übergabestand');
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate()');
$quiet(fn () => $m->SaveBaseline(), true, 'Übergabestand vom', 'SaveBaseline()');

$doc = function (string $ident): string {
    $id = IPS_GetObjectIDByIdent($ident, 23900);
    return (string) base64_decode(IPS_GetMediaContent($id));
};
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
check(substr_count($technik, '<style>') === 1 && substr_count($technik, '</style>') === 1, 'kein Ausbruch aus <style>');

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
$m->setProps(['CreatePdf' => false]);
$GLOBALS['FX']['mediaContent'][IPS_GetObjectIDByIdent('BetreiberPdf', 23900)] = 'alt';
$quiet(fn () => $m->Generate(), true, 'Doku erzeugt', 'Generate() ohne PDF');
check($GLOBALS['FX']['mediaContent'][IPS_GetObjectIDByIdent('BetreiberPdf', 23900)] === 'alt', 'PDF abschaltbar');
$m->setProps(['CreatePdf' => true]);

// ---- Stückliste
$rs = json_decode($baseline, true);
$pt = ADOK_Parts::build($rs);
check(array_keys($pt['vendors']) === ['Beispiel Wetterdienst', 'Shelly'], 'Stückliste: Hersteller, Übertragungswege zählen nicht');
check($pt['vendors']['Shelly'][0]['label'] === 'Pro 3EM' && $pt['vendors']['Shelly'][0]['devices'][0]['serial'] === 'SH3-0815-4711', 'Stückliste: Modell und Seriennummer aus Variablen');
check(count($pt['unknown']) === 1 && $pt['unknown'][0]['via'] === 'ModBus' && $pt['unknown'][0]['count'] === 3, 'Stückliste: Hersteller nicht auslesbar');
check(($pt['plain']['Beispiel Aktor'] ?? 0) === 11, 'Stückliste: ohne Angabe nur gezählt');
$man = [['id' => 20200, 'vendor' => 'SMA', 'model' => 'Tripower', 'count' => 1], ['id' => 0, 'vendor' => 'sma', 'model' => 'Home Manager', 'count' => 2],
    ['id' => 22100, 'vendor' => '', 'model' => '', 'count' => 0], ['id' => 30301, 'vendor' => 'BYD', 'model' => '', 'count' => 1], ['id' => 99999, 'vendor' => 'Weg', 'model' => '', 'count' => 1]];
$pm = ADOK_Parts::build($rs, $man);
check(array_keys($pm['vendors']) === ['BYD', 'Shelly', 'SMA'], 'Stückliste: von Hand ergänzt, berichtigt, weggelassen');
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
check(array_column($eq['rooms'][1]['items'], 'label') === ['Licht', 'Temperatur'], 'Räume: ohne Diagramme und Ausgeblendetes');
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

foreach (['Wenn etwas nicht funktioniert', 'ein- und ausschalten', 'misst die Temperatur', 'Geräte mit Batterie', '85 %', 'schwach'] as $needle) {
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
unset($sw['objects'][31902], $sw['variables'][31902], $sw['objects'][31101], $sw['variables'][31101]);
check($bedeutung($sw)[0] === false, 'Bedeutung: nur technische Einstellungen heißt nicht bedienbar');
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
$diffHtml = $doc('Aenderungsbericht');
noCanary($diffHtml, 'Änderungsbericht');
foreach (['Netzzähler neu', 'Konfiguration „Poller“', '5000', '2000', 'Neue Variable', 'Alter Zähler', 'Zeilen (geändert)', 'Beispiel EMS', 'Fehler (201)'] as $needle) {
    check(strpos($diffHtml, $needle) !== false, "Änderungsbericht enthält „{$needle}“");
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

// ---- Teilbaum
$m->setProps(['ShowUsernames' => false, 'RootID' => 10200]);
ob_start();
$m->Generate();
ob_end_clean();
$t3 = $doc('TechnikDoku');
check(strpos($t3, 'Wechselrichter 1') !== false && strpos($t3, 'Wetterprognose') === false, 'Teilbaum: nur PV-Anlage');
check(strpos($t3, 'Modbus TCP Wechselrichter') !== false, 'Teilbaum: Verbindungskette nachgezogen');
noCanary($t3, 'Technik-Doku Teilbaum');

echo $fail === 0 ? "OK: $n Prüfungen bestanden\n" : "$fail von $n Prüfungen fehlgeschlagen\n";
exit($fail === 0 ? 0 : 1);
