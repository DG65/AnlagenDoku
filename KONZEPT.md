# KONZEPT – Anlagendoku-Generator für Symcon

Stand: 2026-12-24 · Abschnitt: DG65-Toolkit · Arbeitstitel: **AnlagenDoku** (Präfix `ADOK`)

## 1. Ziel

Auf Knopfdruck eine Übergabedokumentation einer Symcon-Installation erzeugen – in zwei Lesarten aus einem Lauf:

- **Technik-Doku**: vollständig, mit Objekt-IDs, Modul-GUIDs, gefilterter Konfiguration, Abhängigkeiten.
- **Betreiber-Doku**: verständlich, ohne IDs, ohne Konfiguration.

Zielgruppe: Installateure (Übergabe an Betreiber, eigene Projektakte).

## 2. Vorhandenes und Abgrenzung

### SymDoc (thorstenMueller/SymDoc)

Geprüft am Quellcode (Klon vom 2026-12-24):

- Letzter Commit 2022-04-10, README-Kopf: „Dieses Modul wird nicht mehr aktiv gepflegt!“. `library.json`: Version 1.1, Kompatibilität ab 5.0.
- Ausgabe: Markdown. Eine Übersichtsseite plus eine Detailseite je Objekt (`details/<ID>.md`) in einem Datumsordner unterhalb eines konfigurierten Ausgabeverzeichnisses. Zum Lesen braucht man einen Markdown-Betrachter.
- Gruppierung über `#Hashtags` in der Objekt-Info. Ohne gepflegte Tags landet alles unter „untagged“.
- Datenquellen: `IPS_Get*List`, `IPS_GetObject/Instance/Event/Media/Script`, `UC_FindReferences` je Objekt, `AC_GetLoggingStatus/AggregationType`, `IPS_GetSnapshot` für erweiterte Einstellungen.
- Skriptinhalt kann vollständig in die Doku geschrieben werden (Option).
- Kommerzielle Nutzung laut README nur nach Rücksprache mit dem Autor.

Lücken gegenüber unserem Ziel:

| Thema | SymDoc | AnlagenDoku |
|---|---|---|
| Ausgabeformat | Markdown, viele Dateien | eine HTML-Datei je Lesart, druckfertig (PDF über Browser) |
| Zielgruppe | Eigentümer/Bastler | Installateur + Betreiber, zwei Lesarten |
| Instanz-Konfiguration | nicht enthalten | enthalten, mit Geheimnis-Filter |
| Geheimnis-Filter | keiner; Skriptinhalte ungefiltert | Muss-Kriterium, siehe Abschnitt 6 |
| Gateways/Schnittstellen | nur als Instanzliste | Verbindungskette Gerät → Splitter → I/O mit Adresse |
| Module mit Version | nein | ja (Bibliotheken mit Version/Build/Datum) |
| Abhängigkeiten | `UC_FindReferences` je Objekt (langsam, steht bei SymDoc selbst als TODO) | eigener Index in einem Durchlauf |
| Archiv | geloggt ja/nein, Zähler ja/nein | je Variable Aggregationstyp, Zeitraum, Datensätze |
| Vergleich zweier Stände | nein | ja (Übergabestand ↔ aktuell) |
| Firmenkopf/Logo | nein | ja |
| PDF | steht als TODO | über Druck-CSS, siehe Abschnitt 5 |
| Pflege | eingestellt | – |

Übernommen wird kein Code. Die Tag-Idee ist brauchbar, aber für eine Übergabedoku keine Voraussetzung (siehe offene Fragen).

### Module Store

Geprüft über die Liste „Module A–Z“ auf symcon.de (A bis W gelesen, Rest X–Z nicht einsehbar). Im Beta-Kanal gibt es „Symdoc“ mit PDF-Ausgabe, es steht nicht in der Webliste. Thematisch benachbart:

- **Homematic Inventory Module** (bumaas): HTML-Übersicht, aber nur Homematic-Geräte einer CCU.
- **Symcon Integrity-Check** (Ch. Damsky): findet Inkonsistenzen (fehlende Objekte/Skripte), keine Dokumentation.
- **Config VersionControl** (Ch. Damsky): sichert die Konfiguration in ein Git-Repo. Deckt „was hat sich geändert“ technisch ab, aber nicht lesbar für Betreiber und ohne Geheimnis-Filter als Doku.
- **Report Modul** (Symcon GmbH): PDF-Berichte über Archivwerte, keine Anlagenbeschreibung.
- **Webhook Library** (A. Fischer): Landingpage der Webhooks.

Einschränkung: Store-Suche in der Konsole selbst wurde nicht geprüft, nur die Webliste.

## 3. Inhalt und Gliederung der Doku

### Technik-Doku

1. Deckblatt: Firmenkopf/Logo, Anlage, Standort, Betreiber, Erstellungsdatum, Symcon-Version.
2. System: Kernel-Version, Plattform, Objektzahlen.
3. Auffälligkeiten: Instanzen mit Status ≥ 200 samt Klartext aus dem Formular des Moduls (`IPS_Translate`), defekte Skripte, Links/Ereignisse ohne Ziel, inaktive Ereignisse.
4. Schnittstellen und Gateways: I/O- und Splitter-Instanzen mit Adresse, Status, angeschlossenen Geräten.
5. Geräte: Instanzen Typ „Gerät“ mit ID, Ort, Modul, Verbindungskette, Adresse, Status, gefilterter Konfiguration.
   Danach die **Stückliste nach Hersteller**: Modell, Anzahl, Seriennummer, Firmware. Quelle sind Konfiguration, Variablen der Instanz, bei Z-Wave `ZW_GetInformation` (gespeicherte Angaben, ohne Funkabfrage), bei Matter das Formular des Konfigurators und die Herstellerangabe des Moduls (`IPS_GetModule`, `Vendor`). Nennt das Modul nur einen Übertragungsweg (MQTT, Z-Wave …), steht das Gerät unter „Hersteller nicht auslesbar“. Ergänzungen von Hand gehen vor, die Spalte „Angaben“ trennt erkannt und eingetragen. Am Anfang steht die Zahl der Einträge ohne Hersteller. MQTT-Einträge werden nach Thema und Verbindung zusammengefasst, Zusatzfunktionen ohne eigenes Gerät ausgesondert.
6. Weitere Instanzen: Konfiguratoren, Discovery, Kern, Visualisierung.
7. Variablen: Typ, Profil, Aktion, Archiv, „verwendet von“.
8. Ereignisse: Typ, Auslöser in Klartext, Ziel, aktiv, letzter/nächster Lauf.
9. Skripte: Datei, Zeilen, Status, letzter Lauf, referenzierte Objekte. Inhalt wird nicht ausgegeben.
10. Abhängigkeiten: je Objekt „wird verwendet von“ mit Art der Verwendung.
11. Archiv: geloggte Variablen mit Aggregationstyp, Zeitraum, Datensätzen.
12. Installierte Module: Bibliotheken mit Autor, Version, Build, Datum, URL, enthaltenen Modulen und Instanzzahl.
13. Lizenzen und Kosten der Module (`ADOK_Licenses`): Lizenz, Nutzung und Kontakt aus dem mitgelieferten Katalog (`ADOK_LicenseCatalog`, Zuordnung über Bibliotheks-GUID, sonst Repo), Preis und Bemerkung aus dem Formular. Preise nur hier, nie in Betreiber-Doku oder Leistungsnachweis.
14. Objektbaum.
15. Filterprotokoll: Anzahl gefilterter Felder je Regel (ohne Werte).

### Betreiber-Doku

1. Deckblatt mit Ansprechpartner (Firmenkopf).
2. Ihre Anlage in Kürze: Anzahl Geräte, Automatiken, aufgezeichnete Werte.
3. Ansprechpartner und Hinweise des Installateurs, gestörte Geräte.
4. Erste Hilfe: Was der Betreiber selbst prüfen kann.
5. Zentrale Technik ohne Raum (Liste in der Instanz, mit Kurzbeschreibung). Ist die Liste leer, werden Wärmepumpe, Wechselrichter, Wallbox, Zähler usw. am Namen erkannt.
6. Räume je Etage: je Raum eine Tabelle mit Art (Bedienen/Steckdose/Ablesen) und Bedeutung. Schalter mit eigener Strommessung und ohne weitere Einstellungen gelten als Steckdose: Sie schalten nur den Strom, nicht das Gerät. Ab 200 Einträgen stattdessen eine Zeile je Raum. Verknüpfungen zählen wie Geräte.
7. Automatiken: feste Uhrzeiten, Wochenpläne mit Schaltzeiten und alles, was in den Räumen auslöst oder schaltet, höchstens 25. Der Rest wird nur gezählt.
8. Geräte mit Batterie: Raum und Stand zum Erstellungszeitpunkt, schwache zuerst, seit 90 Tagen stumme zuletzt, höchstens 80.
9. Wartungsplan (`ADOK_Maintenance`): Batterien und Lizenzenden aus der Anlage, wiederkehrende Arbeiten aus dem Formular. Kein Erinnern, kein Prüfen von Sicherungen oder Firmwareständen.
10. Lizenzen und Laufzeiten.

Ziel sind 5 bis 10 Seiten. Die Räume kommen aus der gewählten Kategorie, sonst vom Modul Raumstruktur (`RAUM_GetStructure`), sonst aus dem Objektbaum. Die vollständigen Listen stehen in der Technik-Doku.

Keine IDs, keine GUIDs, keine Konfigurationswerte, keine IP-Adressen.

### Änderungsbericht

Vergleich „Übergabestand“ ↔ „aktuell“: neue/entfernte Objekte, umbenannt/verschoben, geänderte Konfiguration, Statuswechsel, geänderte Skripte (über Hash), geänderte Ereignisse, geänderte Modulversionen, geänderte Archiv-Einstellungen.

### Leistungsnachweis

Bestellter Umfang (Katalog zum Ankreuzen, freie Zeilen) ↔ Aufmaß aus der Anlage. `ADOK_Survey` zählt Funktionen je Raum, zentrale Technik, Zeitpläne und aufgezeichnete Werte. Vorgeschlagener Stand: umgesetzt, weniger gefunden, nicht gefunden, zu bestätigen; der Installateur kann ihn überschreiben. Bewusst ohne Preise und ohne Bezug auf eine Abrechnungsnorm: Montage, Leitungen und Arbeitszeit kennt Symcon nicht.

## 4. Datenquellen

Alle Funktionen gegen die aktuelle Befehlsreferenz geprüft, soweit nicht anders vermerkt.

| Inhalt | Funktion | Anmerkung |
|---|---|---|
| Objektliste, Baum | `IPS_GetObjectList`, `IPS_GetObject`, `IPS_GetLocation` | |
| Instanzen | `IPS_GetInstance` | liefert `ConnectionID`, `InstanceStatus`, `InstanceChanged`, `ModuleInfo{ModuleID,ModuleName,ModuleType}`; ModuleType 0 Kern, 1 I/O, 2 Splitter, 3 Gerät, 4 Konfigurator, 5 Discovery, 6 Visualisierung |
| Konfiguration | `IPS_GetConfiguration` | JSON-String, geht vollständig durch den Filter |
| Passwortfelder | `IPS_GetConfigurationForm` | Felder vom Typ `PasswordTextBox` werden als geheim erkannt. Der Aufruf kostet die Instanz Zeit, deshalb nur, wenn die Konfiguration offenen Text in Feldern enthält, deren Typ noch von keiner Instanz desselben Moduls bekannt ist |
| Referenzen der Instanz | `IPS_GetReferenceList` | Archive Control referenziert alle geloggten Variablen, wird deshalb aus den Abhängigkeiten herausgenommen |
| Variablen | `IPS_GetVariable` | Profile; neue Darstellungen (`IPS_GetVariablePresentation`) noch nicht ausgewertet |
| Ereignisse | `IPS_GetEvent` | Typ 0 Auslöser, 1 zyklisch, 2 Wochenplan; Aktion über `EventActionID`/`EventActionParameters`, `EventScript` nur noch aus Kompatibilität |
| Skripte | `IPS_GetScript`, `IPS_GetScriptContent` | Inhalt nur zum Zählen, Hashen und für die ID-Suche gelesen, nie ausgegeben |
| Links, Medien | `IPS_GetLink`, `IPS_GetMedia` | |
| Module | `IPS_GetLibraryList`, `IPS_GetLibrary`, `IPS_GetLibraryModules`, `IPS_GetModule` | `IPS_GetLibrary` liefert Author, Build, Date, Name, URL, Version |
| Archiv | `AC_GetAggregationVariables` | Rückgabefelder nicht aus der Doku bestätigt (Seite nicht abrufbar). Code fragt Felder defensiv ab. **Am echten System prüfen** |
| System | `IPS_GetKernelVersion`, `IPS_GetKernelPlatform`, `IPS_GetKernelDate` | Lizenznehmer (E-Mail) wird bewusst nicht ausgegeben |

**Abhängigkeiten** („wer nutzt welche Variable“): eigener Index statt `UC_FindReferences`. Grund: `UC_FindReferences` sucht je Aufruf das ganze System ab und liest alle Skriptdateien; bei einigen tausend Objekten ist das zu langsam. Der eigene Index entsteht in einem Durchlauf aus:

- Ereignis → Auslöser-Variable, Bedingungs-Variablen, Ziel (Elternobjekt, Aktionsparameter)
- Skript → fünfstellige Zahlen im Quelltext, die als Objekt-ID existieren (Textsuche)
- Link → Ziel
- Instanz → `IPS_GetReferenceList`, `ConnectionID`
- Variable → eigenes Aktionsskript

Grenzen wie bei `UC_FindReferences`: Textsuche in Skripten kann Fehltreffer liefern (eine Zahl, die zufällig eine ID ist), und zur Laufzeit berechnete IDs (`IPS_GetObjectIDByIdent`) werden nicht gefunden. Das steht so in der Doku unter den Abhängigkeiten.

## 5. Ausgabeformate

### Bewertung PDF

| Variante | Abhängigkeit | Layoutqualität | Aufwand | Urteil |
|---|---|---|---|---|
| A: HTML mit Druck-CSS, PDF über „Drucken → Als PDF speichern“ | keine | hoch (Browser-Engine, Tabellenköpfe wiederholen, Seitenzahlen) | gering | **v1** |
| B: PDF-Bibliothek im Modul (TCPDF, mPDF, Dompdf) | mehrere MB PHP-Code plus Fonts im Repo, Lizenz LGPL/GPL beachten | mittel (nur HTML/CSS-Teilmenge, breite Tabellen heikel) | mittel bis hoch | später, optional |
| C: externes Programm (wkhtmltopdf, Chromium headless) | Installation auf dem Host, auf SymBox nicht möglich | hoch | gering | verworfen |
| D: eigener PDF-Schreiber | keine | niedrig ohne großen Aufwand (Umbruch, Tabellen, Fonts) | hoch | nur für die Betreiber-Doku, siehe unten |

**Entscheidung vom 27.12.2026: Alle Dokumente entstehen nur noch als PDF, mit Variante D.** Die beiden folgenden Absätze beschreiben den Stand davor. Für die Technik-Doku zerlegt der Renderer sein eigenes HTML in Blöcke (`blocks()`), HTML wird nicht mehr ausgegeben.

Entscheidung vom 24.12.2026: Die Betreiber-Doku gibt es zusätzlich als fertiges PDF, die Technik-Doku bleibt HTML. Umgesetzt ist das mit **Variante D** (`libs/Pdf.php`): Die Betreiber-Doku besteht nur aus Überschriften, Absätzen und einfachen Tabellen, dafür reicht ein kleiner eigener Schreiber ohne Bibliothek und ohne Lizenzfragen. HTML und PDF entstehen aus demselben Inhalt (`betreiberSections()`). Grenzen: Schrift Helvetica, nicht eingebettet; Zeichenvorrat Windows-1252, andere Schriftzeichen erscheinen als „?“, Emojis entfallen; PNG- und GIF-Logos brauchen die PHP-Erweiterung GD, JPEG nicht. Abschaltbar in der Instanz.

Für Technik-Doku und Änderungsbericht gilt weiter **Variante A**. Eine eigenständige HTML-Datei je Lesart (CSS und Logo eingebettet, kein Nachladen), mit `@page`-Regeln für A4, wiederholten Tabellenköpfen und Seitenzahlen. Ein Klick im Browser macht daraus das PDF. Das Report-Modul von Symcon erzeugt PDFs im Modul; ob dort TCPDF mitgeliefert wird, habe ich nicht am Quellcode geprüft.

### Ablage

- Medienobjekte (Typ Dokument) unter der Instanz: `Technik-Doku`, `Betreiber-Doku`, `Betreiber-Doku (PDF)`, `Änderungsbericht`, `Übergabestand` (JSON), dazu die beim Festschreiben eingefrorenen Fassungen (`TechnikDokuFest`, `BetreiberDokuFest`, `BetreiberPdfFest`). Ihre SHA-256-Prüfsummen stehen im Attribut `Frozen` und im Leistungsnachweis über den Unterschriften. Keine digitale Signatur im Modul: Der geheime Schlüssel läge auf der Anlage des Betreibers. Damit im Symcon-Backup enthalten und aus Konsole/Visualisierung ladbar.
- Keine Dateien außerhalb der Instanz: Der Store erlaubt Zugriff auf lokale Dateien nur mit Genehmigung.

**Am echten System prüfen:** ob Medien vom Typ Dokument mit Endung `.pdf`/`.json` so angelegt werden können wie im Code (`IPS_CreateMedia(5)`, `IPS_SetMediaFile`, `IPS_SetMediaContent`).

## 6. Geheimnis-Filter (Muss-Kriterium)

Grundsatz: gefiltert wird **beim Einsammeln**, nicht beim Rendern. Was der Filter entfernt, steht weder in HTML noch im gespeicherten Übergabestand.

Regeln, in dieser Reihenfolge:

1. **Formularregel**: Feld ist im Konfigurationsformular der Instanz ein `PasswordTextBox` (auch in Panels, Zeilen und als Listenspalte) → immer maskiert. Ist das Formular nicht lesbar, wird die ganze Konfiguration der Instanz weggelassen und das unter „Auffälligkeiten“ gemeldet. Instanzen ohne Einstellungen (z. B. Dummy-Module) werden nicht gemeldet.
2. **Namensregel**: Schlüssel enthält `pass`, `pwd`, `kennwort`, `secret`, `token`, `apikey`/`…key`, `credential`, `auth`, `bearer`, `cookie`, `session`, `pin`, `psk`, `private`, `cert`, `signature`, `salt`, `hash`, `schlüssel`/`schluessel`, `pw`, `code` (allein) oder `alarmcode`, `türcode` u. ä. → maskiert.
3. **Identitätsregel**: Schlüssel enthält `user`, `login`, `benutzer`, `account`, `mail`, `clientid` → maskiert, außer „Logins und E-Mail-Adressen anzeigen“ ist eingeschaltet (Standard: aus). Gilt auch für E-Mail-Adressen in anders benannten Feldern.
   **Private Angaben**: Fahrgestellnummer, Kennzeichen, Koordinaten, Geofences → immer maskiert, ohne Schalter.
4. **Wertregeln**, unabhängig vom Namen: Zugangsdaten in URLs (`//user:pass@`), geheime Query-Parameter, JWT, PEM-Blöcke, `Bearer …`/`Basic …`, lange Zufallszeichenketten (≥ 32 Zeichen, Buchstaben und Ziffern gemischt, keine GUID), Hook-Adressen (`/hook/…` samt Parametern), NRG-Stack-Lizenzschlüssel, Funkcodes, Fahrgestellnummern bekannter Hersteller, Koordinatenpaare, Zuweisungen im Text (`X-API-Key: …`, `password=…`, `--token …`).
5. **Verschachtelung**: JSON in Eigenschaftswerten (Listen) wird rekursiv mit denselben Regeln gefiltert.
6. **Name/Wert-Paare**: In Einträgen wie `{"Name":"Password","Value":"…"}` entscheidet der Name über den Wert.
7. **Ereigniswerte**: Auslösewert und geschalteter Wert werden nach dem Namen der betroffenen Variable und nach den Wertregeln gefiltert.
8. **Eigene Muster**: zusätzliche Schlüsselwörter in der Instanz konfigurierbar.

Weitere Festlegungen:

- Skriptinhalte werden nie ausgegeben (Skripte enthalten oft Zugangsdaten im Klartext). Ausgegeben werden nur Metadaten und ein Hash für den Vergleich.
- Boolesche Werte werden nie maskiert (`UseAuth: true` bleibt lesbar).
- Leere geheime Felder erscheinen als „(leer)“. Das zeigt, dass kein Passwort gesetzt ist – für die Technik-Doku gewollt.
- Betreiber-Doku enthält gar keine Konfiguration.
- Lizenznehmer-Adresse wird nicht ausgelesen. Die IPSView-Lizenz (`IVD_GetLicense`) enthält Name und E-Mail; der Collector löst nur das Ablaufdatum heraus und behält nichts anderes. Ob Standard oder Professional, ist dort nicht eindeutig erkennbar und wird von Hand eingetragen.
- Objektnamen, Idents und Pfade: nur Lizenzschlüssel, Fahrgestellnummern, Koordinaten, Funkcodes und E-Mail-Adressen. Kennzeichen sind im freien Text nicht sicher erkennbar.
- Objekt-Info (Beschreibungsfeld) und Aktionsparameter von Ereignissen laufen durch die Wertregeln.
- Test: Die Beispieldaten enthalten markierte Geheimnisse („Canary“). Der Testlauf schlägt fehl, wenn eines davon in irgendeiner Ausgabe oder im Übergabestand auftaucht.

Restrisiko: Ein Geheimnis in einem Feld mit unverdächtigem Namen und kurzem, unauffälligem Wert (z. B. `Zusatz: 1234`) erkennt keine Regel. Dafür gibt es die eigenen Muster und den Hinweis im Filterprotokoll, die Doku vor Weitergabe zu prüfen.

## 7. Bedienung

Instanz „AnlagenDoku“ anlegen, im Formular:

- **Firmenkopf**: Firma, Anschrift, Kontakt, Logo (PNG/JPEG/GIF, wird eingebettet).
- **Anlage**: Bezeichnung, Standort, Betreiber, Hinweise für den Betreiber (Freitext).
- **Umfang**: Startobjekt (0 = alles), Variablenliste ja/nein, Konfiguration ja/nein.
- **Filter**: Benutzernamen anzeigen, öffentliche Adressen anzeigen, eigene Muster.
- Schaltflächen: „Doku erzeugen“, „Übergabestand festschreiben“, „Dokumente prüfen“, „Änderungsbericht erzeugen“.

PHP: `ADOK_Generate($id)`, `ADOK_SaveBaseline($id)`, `ADOK_GenerateDiff($id)`.

## 8. Aufbau des Codes

```
library.json
AnlagenDoku/        module.json, module.php, form.json
libs/               SecretFilter.php  Collector.php  ZWave.php  Analyzer.php  Renderer.php  Pdf.php  Differ.php
tests/              IPS-Stubs, synthetische Anlage, Testlauf
.tools/             build_sample.php (erzeugt docs/beispiel/*.pdf)
```

Nur `Collector.php` und `module.php` rufen Symcon-Funktionen auf. Filter, Auswertung, Rendering und Vergleich sind reines PHP und laufen ohne Symcon – deshalb Entwicklung mit synthetischen Daten möglich.

## 9. Offene Fragen

1. **Symcon-Version**: Mindestversion? Angenommen ist 7.0. Ab 8.x gibt es Variablen-Darstellungen statt Profile, die sind noch nicht ausgewertet.
2. **Bibliothek**: eigenes Repo (jetzt so) oder als Modul in eine bestehende DG65-Toolkit-Bibliothek? Entschieden: eigenes Repo, GUIDs und Präfix `ADOK` sind fest.
3. **Benutzernamen**: Standard „maskiert“ richtig, oder sollen sie in der Technik-Doku sichtbar sein?
4. **IP-Adressen in der Technik-Doku**: entschieden. Adressen im Heimnetz sichtbar, öffentliche nur mit „Öffentliche Adressen anzeigen“. In der Betreiber-Doku keine.
5. **Skriptinhalt**: ganz weglassen (jetzt so) oder optional mit Zeilenmaskierung?
6. **Tags wie bei SymDoc** (`#Wohnzimmer` in der Objekt-Info) für die Gruppierung in der Betreiber-Doku – gewünscht? Jetzt wird nach Räumen gruppiert (siehe Abschnitt Betreiber-Doku).
7. **Automatisches PDF**: für die Betreiber-Doku umgesetzt, für die Technik-Doku nicht vorgesehen.
8. **Abruf im Browser**: Webhook zum direkten Öffnen der Doku wäre bequem, braucht aber Zugriffsschutz. Jetzt nicht enthalten.
9. **Lizenz**: entschieden, PolyForm Noncommercial 1.0.0 wie alle DG65-Module.
10. **Änderungen an Geheimnissen** sind im Vergleich nicht sichtbar, weil sie nicht gespeichert werden. Ein Hash wäre bei kurzen Passwörtern erratbar – deshalb bewusst weggelassen. So lassen?
11. **Blockierte Instanzen**: Instanzen von AnlagenDoku werden nie abgefragt (auch keine zweite, die gerade selbst sammelt). Nach zwei Abfragen mit mindestens 15 s Wartezeit werden keine weiteren Konfigurationen gelesen, der Rest der Doku entsteht trotzdem. Konfiguratoren und Discovery kommen zuletzt, weil ihre Formulare normal bis etwa 5 s brauchen (gemessen am 24.12.2026 an 639 Instanzen: alle Formulare zusammen rund 30 s). Eine einzelne belegte Instanz kann den Lauf weiterhin verzögern. Am echten System prüfen.
12. **Laufzeit**: Gemessen an 7.704 Objekten: 7 s bei ruhigem System, 107 bis 121 s unter Last (26.12.2026). Eine Zeitgrenze für den ganzen Lauf gibt es nicht.

## 10. Aufwand

| Paket | Stand | Rest |
|---|---|---|
| Gerüst, Filter, Collector, Renderer, Vergleich, Tests mit Beispieldaten | v0.1 in diesem Repo | – |
| Test an echter Installation (Medien-Ablage, Archivfelder, Laufzeit, Formulare fremder Module) | an einer Anlage mit rund 7.700 Objekten erprobt | weitere, kleinere Anlagen |
| Formular nach DG65-Konvention, Deutsch und Englisch | umgesetzt (0.2.0) | – |
| Variablen-Darstellungen (8.x), Wochenplan im Detail | offen | 1–2 Tage |
| PDF der Betreiber-Doku | umgesetzt | Lauf an echter Installation |
| Store-Einreichung | Beta 0.2.0 (26.12.2026) | Rückmeldungen, danach Stable |

## Quellen

- SymDoc: https://github.com/thorstenMueller/SymDoc
- Module Store A–Z: https://symcon.de/en/module-store/modules
- Befehlsreferenz: https://www.symcon.de/en/service/documentation/command-reference
- IPS_GetInstance: https://www.symcon.de/en/service/documentation/command-reference/management-instances/ips-getinstance/
- IPS_GetEvent: https://www.symcon.de/en/service/documentation/command-reference/management-events/ips-getevent/
- IPS_GetLibrary: https://www.symcon.de/en/service/documentation/command-reference/management-modules/ips-getlibrary/
- IPS_GetConfigurationForm: https://www.symcon.de/en/service/documentation/command-reference/management-instances/configuration/ips-getconfigurationform/
- IPS_GetReferenceList: https://symcon.de/en/service/documentation/command-reference/management-instances/references/ips-getreferencelist
- UC_FindReferences: https://www.symcon.de/en/service/documentation/module-reference/core-instances/util-control/uc-findreferences
- Archive Control: https://www.symcon.de/en/service/documentation/module-reference/core-instances
- Report Modul: https://symcon.de/en/module-store/de-symcon-report
