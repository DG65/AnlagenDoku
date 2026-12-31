# DG65-Toolkit Anlagendoku

[![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Modul Version](https://img.shields.io/badge/Modul%20Version-0.4.0-blue.svg)](https://github.com/DG65/AnlagenDoku)
[![Symcon Version](https://img.shields.io/badge/Symcon%20Version-7.0%2B-blue.svg)](https://www.symcon.de/de/service/dokumentation/installation/)
[![License](https://img.shields.io/badge/License-PolyForm%20Noncommercial%201.0.0-green.svg)](LICENSE)
[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C.svg)](https://paypal.me/DietmarGureth)

🇬🇧 [English version](README.en.md)

Teil des **DG65-Toolkit** — Werkzeuge ohne Energiebezug, für jede Symcon-Installation.

Erzeugt auf Knopfdruck eine Übergabedokumentation der Symcon-Installation:

- **Technik-Doku**: vollständig, mit Objekt-IDs, Verbindungsketten, gefilterter Konfiguration, Stückliste nach Hersteller, Abhängigkeiten, Archiv, Modulversionen sowie Lizenzen und Kosten der Module. Für Installateure und Fachleute.
- **Betreiber-Doku**: verständlich, nach Räumen geordnet, mit Erklärungen, Schaltzeiten, schwachen Batterien und Hilfe bei Störungen. Ohne IDs und ohne Konfiguration, zum Übergeben an die Bewohner.
- **Leistungsnachweis**: stellt den bestellten Umfang dem gegenüber, was in der Anlage gefunden wird, mit Aufmaß je Raum und einer Seite für die Unterschriften. Ohne Preise für die Leistungen.
- **Änderungsbericht**: vergleicht den festgeschriebenen Übergabestand mit dem aktuellen Stand.

Alle vier Dokumente entstehen als PDF. Jedes enthält eine Tabelle der verwendeten Module mit Hersteller, Lizenz, privater und gewerblicher Nutzung und Preis. Die Technik-Doku einer großen Anlage hat mehrere Hundert Seiten, ein Inhaltsverzeichnis und Lesezeichen helfen beim Finden. Konfigurationswerte über 600 Zeichen sind darin gekürzt und so gekennzeichnet. Formular und Dokumente erscheinen in der Sprache der Symcon-Konsole, Deutsch oder Englisch.

Stand: v0.4.0, siehe [CHANGELOG.md](CHANGELOG.md). Hintergrund und offene Fragen: [KONZEPT.md](KONZEPT.md).

**Beta:** Im Module Store nach dem genauen Namen „DG65-Toolkit Anlagendoku“ suchen, nur dann wird die Beta angezeigt. Erprobt ist das Modul bisher unter Symcon 10.0. Fragen und Rückmeldungen: [Thread im Symcon-Forum](https://community.symcon.de/t/beta-modul-dg65-toolkit-anlagendoku-uebergabedokumentation-auf-knopfdruck/145344).

## Erste Schritte

1. Instanz „DG65-Toolkit Anlagendoku“ anlegen.
2. Firmenkopf und Anlage ausfüllen. Ab Symcon 9.1 führt „🧭 Einrichtungsassistent“ oben im Formular in vier Seiten durch die Schritte 2 und 3. Er trägt die Angaben nur ein, gespeichert wird erst mit „Übernehmen“.
3. Unter „Betreiber-Doku“ die Kategorie mit den Räumen wählen. Mit dem Modul Raumstruktur entfällt das. Die Zeile darunter zeigt, woher die Räume kommen.
4. „Übernehmen“, danach „Doku erzeugen“ klicken. Ein Lauf dauert je nach Größe und Auslastung der Anlage wenige Sekunden bis etwa zwei Minuten.
5. Die Dokumente liegen als Medienobjekte unter der Instanz. Das Modul schreibt keine Dateien in andere Ordner des Symcon-Servers.

Für den Änderungsbericht bei der Übergabe „Übergabestand festschreiben“ klicken, später „Änderungsbericht erzeugen“.

## Leistungsnachweis

1. Unter „Bestellter Umfang“ ankreuzen, was bestellt war. Die Anzahl nur eintragen, wenn sie vereinbart war. Sonderwünsche kommen in „Weitere Leistungen“.
2. „Übernehmen“, danach „Leistungsnachweis erzeugen“. Beim nächsten Öffnen des Formulars stehen die gefundenen Mengen neben der Bestellung.
3. Den Stand prüfen. „Automatisch“ schlägt ihn aus der Menge vor. Leistungen mit „von Hand“, etwa Szenen oder Sprachsteuerung, erkennt das Modul nicht, dort den Stand selbst wählen.
4. Noch einmal erzeugen und bei der Übergabe unterschreiben lassen.

Gezählt werden Funktionen, keine Leitungen, keine Montage und keine Arbeitszeit. Jedes Gerät zählt einmal, im ersten Raum, der es enthält, und mit seiner wichtigsten Funktion: Ein Bewegungsmelder, der auch die Helligkeit misst, ist ein Bewegungsmelder. Zur Infrastruktur nennt der Nachweis Betriebssystem, Symcon-Version, Lizenzumfang und jedes Gateway mit seiner Gerätezahl. Wer Rechner und Lizenzen geliefert hat, wählst du von Hand. Geräte ohne Raum fehlen, ausgenommen die zentrale Technik und Thermostate, deren Name den Raum nennt („Thermostat Bad“). Der Nachweis ersetzt kein Aufmaß nach Bauvertragsrecht.

## Wartungsplan

Die Betreiber-Doku enthält eine Tabelle, was wann zu tun ist, das Nächste zuerst. Überfälliges und bald Fälliges ist hervorgehoben.

- Automatisch hinein kommen schwache Batterien, Geräte, die lange nichts gemeldet haben, und endende Lizenzen aus „Lizenzen und Laufzeiten“. Was sich selbst verlängert, fehlt.
- Vorgegeben sind drei Arbeiten: Datensicherung prüfen, Symcon und Module aktualisieren, Firmware der Geräte prüfen. Abstand 0 nimmt eine davon aus dem Plan.
- Eigene Arbeiten im Formular unter „Wartungsplan“ ergänzen. Der nächste Termin ergibt sich aus „Zuletzt erledigt“ und dem Abstand in Monaten. Ohne Datum steht dort „Termin festlegen“.

Das Modul erinnert nicht von selbst und prüft weder Sicherungen noch Firmwarestände. Nach einer Wartung das neue Datum eintragen und die Doku neu erzeugen.

## Stückliste

Die Technik-Doku ordnet die Geräte nach Hersteller. Fehlt bei Einträgen der Hersteller, steht die Zahl am Anfang der Stückliste und nach einem Lauf auch im Formular. Nachtragen lässt er sich unter „Stückliste“. Die Spalte „Angaben“ unterscheidet, was das Modul erkannt hat, was von Hand eingetragen ist und wo der Hersteller fehlt.

MQTT-Einträge mit demselben Thema (`Wallbox/strom`, `Wallbox/status`) zählen als ein Gerät. Trägst du bei einem davon den Hersteller ein, gilt er für alle. Zusatzfunktionen ohne eigenes Gerät stehen am Ende unter „Ohne Herstellerangabe“. Erkannt werden sie daran, dass der angegebene Hersteller der Autor des Moduls ist, oder dass ein anderes Modul derselben Bibliothek das eigentliche Gerät einbindet. Stimmt das im Einzelfall nicht, hilft ein Eintrag von Hand.

Bei Funkgeräten kommt der Hersteller vom Gerät selbst:

- **Z-Wave**: Hersteller, Firmware und Seriennummer aus den Angaben, die Symcon zum Gerät gespeichert hat. Statt des Modells steht die Kennung aus Produkttyp und Produktnummer, etwa `0203:1000`. Mehrere Instanzen desselben Geräts zählen einmal. Ist der Hersteller dem Modul nicht bekannt, steht seine Nummer mit in der Kennung.
- **Matter**: Hersteller und Modell aus der Geräteliste des Matter-Konfigurators. Ohne ihn fehlen die Angaben.

## Änderungen nachweisen

Verhindern lässt sich eine nachträgliche Änderung an einer Datei nicht, aber sie fällt auf:

1. „Übergabestand festschreiben“ klicken. Das Modul friert Technik-Doku und Betreiber-Doku in dieser Fassung als eigene Dateien ein. Neue Läufe ändern sie nicht.
2. „Leistungsnachweis erzeugen“ klicken. Über den Unterschriften stehen die Prüfsummen (SHA-256) der eingefrorenen Dateien.
3. Den Leistungsnachweis ausdrucken und unterschreiben lassen, jede Seite behält ein Exemplar. Die eingefrorenen Dateien dem Betreiber mitgeben und selbst sichern.

„Dokumente prüfen“ vergleicht die Dateien in Symcon mit den gespeicherten Prüfsummen. Maßgeblich bleibt das unterschriebene Papier, denn wer vollen Zugriff auf das System hat, könnte Datei und gespeicherte Prüfsumme ändern. Eine Kopie prüfst du unter Windows mit `Get-FileHash Datei` (PowerShell), unter macOS mit `shasum -a 256 Datei` und unter Linux mit `sha256sum Datei`. Leerzeichen und Groß- und Kleinschreibung zählen nicht.

Ein neuer Übergabestand überschreibt den alten samt seinen Dokumenten. Eine digitale Signatur ist das nicht. Wer eine braucht, signiert das PDF am eigenen Rechner.

## Lizenzen und Kosten der Module

Jedes Dokument listet die verwendeten Module mit Hersteller, E-Mail-Adresse, Lizenz, privater und gewerblicher Nutzung und Preis. So siehst du vor einem gewerblichen Einsatz, bei welchem Autor du anfragen musst. Den genannten Preis trägst du im Formular unter „Lizenzen und Kosten der Module“ ein. Ohne Eintrag bleibt das Feld leer, bei bekannten Kauflizenzen steht dort der Listenpreis. Preis und Hinweis erscheinen damit auch in den Dokumenten für den Betreiber. Installierte Module ohne Instanz stehen nur in der Technik-Doku.

Lizenz, Nutzung und E-Mail-Adresse stammen aus einer mitgelieferten Liste, deren Stand unter der Tabelle steht. Sie wurde aus den öffentlichen Angaben der Autoren gelesen und ist ohne Gewähr, es gilt der Lizenztext des Autors. „Nicht angegeben“ heißt nicht kostenfrei.

## Lizenzen und Laufzeiten

Unter „Lizenzen und Laufzeiten“ steht, was befristet ist: Anbieter, Lizenznehmer, Ablaufdatum, wer verlängert und was danach fehlt. Die Tabelle erscheint in der Betreiber-Doku und im Leistungsnachweis. Was in den nächsten 90 Tagen endet, ist dort hervorgehoben. Preise kommen nicht vor.

- Symcon und IPSView trägt das Modul selbst ein und liest das Ende der Subskription aus. Das ausgelesene Datum gilt immer, auch wenn im Formular ein anderes steht. Aus der IPSView-Lizenz verwendet es nur dieses Datum, nicht Name, E-Mail oder Schlüssel.
- Die Ausgabe von IPSView (Standard oder Professional) bitte eintragen, sie ist nicht sicher erkennbar.
- Andere Dienste, etwa Hersteller-Clouds, bitte von Hand ergänzen.

Im Aufmaß zählen Symcon-Visualisierungen und IPSView-Ansichten. Ansichten mit „Sicherung“, „Backup“, „Kopie“ oder „Copy“ im Namen zählen nicht. Weitere lassen sich unter „Bestellter Umfang“ in der Liste „Visualisierungen und Ansichten“ abwählen.

Eine Wärmepumpe, die über zwei Module desselben Herstellers eingebunden ist (zum Beispiel HeishaMon und die Panasonic-Cloud), zählt einmal, der zweite Weg steht in Klammern dahinter. Zwei Instanzen desselben Moduls zählen als zwei Geräte. Ein Stromspeicher ohne eigenes Gerät zählt, sobald der Wechselrichter einen Ladezustand über 0 meldet.

## Zugangsdaten

Passwörter, Tokens, Schlüssel, Hook-Adressen, Funkcodes, Fahrgestellnummern, Kennzeichen und Koordinaten werden beim Auslesen entfernt, E-Mail-Adressen und Logins ebenfalls, solange du sie nicht ausdrücklich anzeigen lässt. Ein Kennzeichen erkennt das Modul nur am Feldnamen, nicht in einem Objektnamen. Erkannt werden sie am Feldtyp im Formular, am Feldnamen und am Aussehen des Wertes. Ein kurzes Geheimnis in einem unauffällig benannten Feld kann durchrutschen: Die Technik-Doku vor der Weitergabe bitte einmal durchsehen und fehlende Feldnamen unter „Weitere Filterwörter“ eintragen. Zufällige Zeichenketten erkennt das Modul am Aussehen erst ab 32 Zeichen, kürzere sehen aus wie Seriennummern.

**Adressen:** IP-Adressen und Rechnernamen im Heimnetz stehen in der Technik-Doku, denn wer die Anlage betreut, braucht sie. Öffentliche Adressen, auch die von DynDNS, Fernzugriff und Cloud-Diensten, ersetzt das Modul durch „*** öffentliche Adresse ***“, solange „Öffentliche Adressen anzeigen“ aus ist. Einen Rechnernamen erkennt es in Internetadressen (`https://…`), in Feldern wie „Host“ und bei bekannten DynDNS-Diensten auch in freiem Text. Die Quellen von Modulen, etwa GitHub und symcon.de, bleiben sichtbar. Eine eigene Domain mitten in einem Text kann stehen bleiben. Eine vierteilige Versionsnummer kann umgekehrt wie eine Adresse aussehen und wird dann entfernt.

**Formulare fremder Module:** Welche Felder ein Passwort enthalten, steht nur im Konfigurationsformular des jeweiligen Moduls. Deshalb liest das Modul bei Bedarf auch diese Formulare, dazu für Fehlertexte und die Matter-Geräteliste. Es drückt dort keine Schaltflächen und ändert nichts. Der Aufbau eines Formulars führt aber Code des fremden Moduls aus und kann dauern. Nach zwei Antworten über 15 Sekunden fragt das Modul keine weiteren Instanzen mehr. Lässt sich ein Formular nicht lesen, fehlt die Konfiguration dieser Instanz, statt ungeprüft zu erscheinen.

## Grenzen

- Das Modul liest nur. Es ändert nichts an der Installation.
- Steckdosen erkennt es an der eigenen Messung von Leistung und Energie oder am Namen. Heißt eine Steckdose ohne Messung nur „Lampe“, erscheint sie wie eine Lampe.
- Lampen, Jalousien, Heizungsregler und Melder erkennt der Leistungsnachweis am Namen. Was er nicht zuordnen kann, zählt als „Weitere bedienbare Geräte“.
- Der Inhalt von Skripten wird nicht ausgegeben, auch der Änderungsbericht zeigt nur, dass sich ein Skript geändert hat.
- Geänderte Passwörter sind nicht erkennbar, weil sie nicht gespeichert werden.

## Funktionen

```php
ADOK_Generate(int $InstanzID): bool;         // Technik- und Betreiber-Doku erzeugen
ADOK_GenerateServiceRecord(int $InstanzID): bool; // Leistungsnachweis erzeugen
ADOK_SaveBaseline(int $InstanzID): bool;     // Übergabestand festschreiben, Dokumente einfrieren
ADOK_CheckDocuments(int $InstanzID): bool;   // eingefrorene Dokumente mit ihren Prüfsummen vergleichen
ADOK_GenerateDiff(int $InstanzID): bool;     // Änderungsbericht erzeugen
ADOK_GetLastMessage(int $InstanzID): string; // Meldung des letzten Laufs
```

## Entwicklung ohne Symcon

```
php tests/run.php                          # Prüfungen mit Beispielanlage, auch auf durchgerutschte Zugangsdaten
php .tools/build_sample.php                 # Beispieldokumente nach docs/beispiel/
php .tools/build_sample.php <Ordner> en     # dieselben auf Englisch
```

`tests/fixture.php` enthält eine erfundene Anlage mit absichtlich eingebauten Test-Geheimnissen. Landet eines davon in einer Ausgabe, schlagen die Prüfungen fehl.

## Lizenz

[PolyForm Noncommercial 1.0.0](LICENSE): privat und nicht-kommerziell frei nutzbar. Für gewerbliche Nutzung, auch durch Installationsbetriebe, ist eine Lizenz nötig: dietmar@gureth.eu.
