<?php

declare(strict_types=1);

/**
 * Erzeugt Beispieldokumente aus der synthetischen Anlage:  php .tools/build_sample.php [Zielordner]
 */
require __DIR__ . '/../tests/stubs.php';
require __DIR__ . '/../tests/fixture.php';
require __DIR__ . '/../libs/Text.php';
require __DIR__ . '/../libs/SecretFilter.php';
require __DIR__ . '/../libs/ZWave.php';
require __DIR__ . '/../libs/Collector.php';
require __DIR__ . '/../libs/Analyzer.php';
require __DIR__ . '/../libs/Rooms.php';
require __DIR__ . '/../libs/Parts.php';
require __DIR__ . '/../libs/Guide.php';
require __DIR__ . '/../libs/Survey.php';
require __DIR__ . '/../libs/Terms.php';
require __DIR__ . '/../libs/LicenseCatalog.php';
require __DIR__ . '/../libs/Licenses.php';
require __DIR__ . '/../libs/Maintenance.php';
require __DIR__ . '/../libs/Pdf.php';
require __DIR__ . '/../libs/Renderer.php';
require __DIR__ . '/../libs/Differ.php';

$out = $argv[1] ?? __DIR__ . '/../docs/beispiel';
@mkdir($out, 0777, true);

// Zweiter Parameter „en“ erzeugt die englische Fassung
ADOK_Text::use(($argv[2] ?? 'de') === 'de' ? 'adok_german' : null);
$GLOBALS['FX'] = adok_fixture();
$branding = [
    'company' => 'Muster Solartechnik GmbH', 'address' => "Beispielweg 1\n12345 Musterstadt", 'contact' => "Tel. 01234 567890\ninfo@example.org",
    'plant' => 'PV-Anlage Musterhof', 'location' => 'Musterhof 3, 12345 Musterstadt', 'operator' => 'Familie Beispiel',
    'notes' => "Bei Störung zuerst die Sicherung F3 im Zählerschrank prüfen.\nWartung jährlich im März.",
];
$collect = fn () => json_decode(json_encode((new ADOK_Collector(new ADOK_SecretFilter(false, ['fernwartung'])))->collect(0, '0.1'), JSON_PRESERVE_ZERO_FRACTION), true);

$old = $collect();
$terms = ADOK_Terms::rows($old['system']['license'], ADOK_Terms::read((string) json_encode([
    ['Key' => 'symcon', 'Holder' => 'operator', 'Renewal' => 'operator'], ['Key' => 'ipsview', 'Edition' => 'Professional', 'Holder' => 'operator', 'Renewal' => 'installer'],
    ['Name' => 'Wetterdienst', 'Provider' => 'Beispiel Wetter', 'Holder' => 'installer', 'Expires' => ADOK_Terms::date(mktime(0, 0, 0, 6, 30, 2028)), 'Renewal' => 'auto', 'After' => 'Die Prognose für den nächsten Tag fehlt.'],
])));
$care = ADOK_Maintenance::rows(ADOK_Maintenance::read((string) json_encode([
    ['Key' => 'backup', 'Interval' => 6, 'Last' => ADOK_Terms::date(mktime(0, 0, 0, 10, 15, 2026)), 'Who' => 'installer'], ['Key' => 'update', 'Interval' => 12, 'Last' => ADOK_Terms::date(mktime(0, 0, 0, 10, 15, 2026)), 'Who' => 'installer'],
    ['Name' => 'Luftfilter der Wärmepumpe reinigen', 'Interval' => 3, 'Last' => ADOK_Terms::date(mktime(0, 0, 0, 8, 20, 2026)), 'Who' => 'operator'],
])));
$costs = [['id' => '{LIB-EMS}', 'price' => '49 € je Anlage', 'note' => 'Angebot vom 02.12.2026']];
$layout = ['costs' => $costs, 'care' => $care, 'terms' => $terms, 'rooms' => ADOK_Rooms::fromCategory($old, 10700), 'key' => [
    ['id' => 20200, 'text' => 'Wandelt den Solarstrom für das Haus um'],
    ['id' => 20300, 'text' => 'Speichert überschüssigen Solarstrom für den Abend'],
    ['id' => 21200, 'text' => 'Misst den Stromverbrauch der Wärmepumpe'],
], 'parts' => [['id' => 20200, 'vendor' => 'Beispiel Solar AG', 'model' => 'WR 10', 'count' => 1]]];
$r = new ADOK_Renderer($old, $branding, $layout);
file_put_contents("$out/technik-doku.html", $r->renderTechnik());
file_put_contents("$out/betreiber-doku.html", $r->renderBetreiber());
file_put_contents("$out/betreiber-doku.pdf", $r->renderBetreiberPdf());

$files = [];
foreach (['Technik-Doku (Übergabestand), HTML' => 'technik-doku.html', 'Betreiber-Doku (Übergabestand), HTML' => 'betreiber-doku.html', 'Betreiber-Doku (Übergabestand), PDF' => 'betreiber-doku.pdf'] as $name => $file) {
    $files[] = ['name' => $name, 'hash' => hash_file('sha256', "$out/$file")];
}
$files[] = ['name' => 'Übergabestand, JSON', 'hash' => hash('sha256', (string) json_encode($old))];
$r = new ADOK_Renderer($old, $branding, $layout + ['frozen' => ['time' => $old['meta']['created'], 'files' => $files]]);

$survey = ADOK_Survey::measure($old, $layout['rooms'], $layout['key']);
$order = fn (string $key, int $count, string $state = '', string $note = '') => ['key' => $key, 'ordered' => true, 'count' => $count, 'state' => $state, 'note' => $note];
$compare = ADOK_Survey::compare($survey['counts'], [$order('host', 1, 'done', 'SymBox'), $order('license', 1, 'done'), $order('ipslicense', 1, 'done', 'Professional'), $order('ipsview', 1), $order('light', 4), $order('socket', 1), $order('blinds', 3), $order('climate', 7), $order('inverter', 1), $order('presence', 0), $order('visual', 0, 'done', 'Tablet im Flur')],
    [['text' => 'Klingel mit Durchsage', 'count' => 1, 'ordered' => true, 'state' => 'partly', 'note' => 'Lautsprecher folgt'], ['text' => 'WLAN im Keller', 'count' => 1, 'ordered' => false, 'state' => 'done', 'note' => '']]);
file_put_contents("$out/leistungsnachweis.html", $r->renderService($survey, $compare, 'A-1024 vom 12.10.2026'));
file_put_contents("$out/leistungsnachweis.pdf", $r->renderServicePdf($survey, $compare, 'A-1024 vom 12.10.2026'));

// Änderungen nach der Übergabe simulieren
$fx = &$GLOBALS['FX'];
$fx['objects'][20210]['ObjectName'] = 'Netzzähler (getauscht)';
$fx['config'][20200]['Poller'] = 2000;
$fx['instances'][20300]['InstanceStatus'] = 102;
$fx['scriptContent'][40100] .= "// nachträglich geändert\n";
$fx['events'][50400]['EventActive'] = true;
$fx['libraries']['{LIB-EMS}']['Version'] = '1.0';
unset($fx['objects'][51200], $fx['links'][51200]);
unset($fx);
$new = $collect();
$new['meta']['created'] += 90 * 86400;
file_put_contents("$out/aenderungsbericht.html", (new ADOK_Renderer($new, $branding))->renderDiff(ADOK_Differ::diff($old, $new)));
echo "Beispiele in $out\n";
