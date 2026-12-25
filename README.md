# AnlagenDoku – Anlagendokumentation für Symcon

Erzeugt auf Knopfdruck eine Übergabedokumentation der Symcon-Installation:

- **Technik-Doku** – vollständig, mit IDs, Verbindungsketten, gefilterter Konfiguration, Stückliste nach Hersteller, Abhängigkeiten, Archiv, Modulversionen.
- **Betreiber-Doku** – verständlich, nach Räumen geordnet, mit Erklärungen, Schaltzeiten, Batterieliste und Hilfe bei Störungen, ohne IDs, ohne Konfiguration.
- **Änderungsbericht** – Vergleich „Übergabestand“ gegen den aktuellen Stand.

Ausgabe als eigenständige HTML-Dateien mit Druck-CSS. Die Betreiber-Doku entsteht zusätzlich als fertiges PDF (abschaltbar), die übrigen Dokumente lassen sich im Browser über „Drucken → Als PDF speichern“ ausgeben.
Passwörter, Tokens und Schlüssel werden beim Auslesen entfernt (siehe `KONZEPT.md`, Abschnitt 6).

Stand: v0.1, getestet mit synthetischen Daten und einem Probelauf an einer echten Installation (24.12.2026, 7.633 Objekte).

## Installation

1. Repo in den Modulordner von Symcon bringen: Module Control → Repository-URL hinzufügen, oder den Ordner nach `modules/` kopieren und Symcon neu starten.
2. Instanz „AnlagenDoku“ anlegen.
3. Firmenkopf und Anlage eintragen, unter „Betreiber-Doku“ die Kategorie mit den Räumen wählen (entfällt mit dem Modul Raumstruktur), „Doku erzeugen“ klicken.
4. Die Dokumente liegen als Medienobjekte unter der Instanz, optional zusätzlich im Exportverzeichnis.

## Funktionen

```php
ADOK_Generate(int $InstanzID);      // Technik- und Betreiber-Doku
ADOK_SaveBaseline(int $InstanzID);  // Übergabestand festschreiben
ADOK_GenerateDiff(int $InstanzID);  // Änderungsbericht
ADOK_GetLastMessage(int $InstanzID); // Meldung des letzten Laufs
```

## Entwicklung ohne Symcon

```
php tests/run.php            # Testlauf mit Beispielanlage, inkl. Geheimnis-Prüfung
php tools/build_sample.php   # Beispieldokumente nach docs/beispiel/
```

`tests/stubs.php` bildet die benötigten `IPS_*`-Funktionen nach, `tests/fixture.php` enthält eine erfundene PV-Anlage mit absichtlich eingebauten Test-Geheimnissen. Der Test schlägt fehl, wenn eines davon in einer Ausgabe landet.

## Vor dem ersten echten Einsatz prüfen

- Ablage als Medienobjekt Typ Dokument mit `.html`/`.json` (`store()` in `module.php`).
- Rückgabefelder von `AC_GetAggregationVariables`.
- Laufzeit bei großer Installation.
- Konfigurationsblöcke in der Technik-Doku auf durchgerutschte Zugangsdaten durchsehen; fehlende Feldnamen unter „Zusätzlich filtern“ eintragen.
