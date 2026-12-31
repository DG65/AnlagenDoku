# Änderungen

## 0.5.0 (31.12.2026)

- Neuer Einrichtungsassistent für den Einstieg, ab Symcon 9.1: Firmenkopf, Anlage, Räume und Zusammenfassung auf vier Seiten. Er trägt die Angaben nur ins Formular ein, gespeichert wird wie gewohnt. Alle Angaben sind freiwillig. Unter älteren Versionen ändert sich nichts.
- Behoben: Bei mehreren Raumstruktur-Instanzen warnte die Zeile unter „Kategorie mit den Räumen“ vor einer inaktiven, obwohl eine andere aktiv war. Die Dokumente waren davon nicht betroffen.

## 0.4.0 (27.12.2026)

- Alle Dokumente entstehen als PDF, auch Technik-Doku und Änderungsbericht. HTML-Dateien gibt es nicht mehr: Vorhandene werden beim nächsten Lauf durch das PDF ersetzt, eingefrorene erst mit dem nächsten Übergabestand. Der Schalter für die PDF-Ausgabe entfällt. Links auf die bisherigen HTML-Dateien bitte neu setzen.
- Technik-Doku und Änderungsbericht mit Deckblatt und Inhaltsverzeichnis. Kurze Einstellungen stehen nebeneinander, Werte über 600 Zeichen sind gekürzt, Variablen stehen nicht mehr doppelt im Objektbaum.
- Die Tabelle der Module mit Hersteller, Lizenz, Nutzung und Preis steht jetzt in allen vier Dokumenten. Im Formular eingetragene Preise erscheinen damit auch in den Dokumenten für den Betreiber.
- Datum, Beträge und Einheiten werden in Tabellen nicht mehr getrennt.

## 0.3.1 (27.12.2026)

- „Dokumente prüfen“ zeigt die Prüfsummen vollständig und in denselben Blöcken wie der Leistungsnachweis. Bisher waren sie im Meldungsfenster rechts abgeschnitten.

## 0.3.0 (27.12.2026)

- „Übergabestand festschreiben“ friert jetzt auch Technik-Doku und Betreiber-Doku ein. Der Leistungsnachweis nennt ihre Prüfsummen (SHA-256) direkt über den Unterschriften. Wird eine Datei später geändert, passt sie nicht mehr zum unterschriebenen Papier. Neue Schaltfläche „Dokumente prüfen“ und neue Funktion `ADOK_CheckDocuments`.
- Technik-Doku: neue Tabelle „Lizenzen und Kosten der Module“ mit allen installierten Modulen, Hersteller mit E-Mail-Adresse, Lizenz, privater und gewerblicher Nutzung und Preis. Preise und Bemerkungen lassen sich im Formular eintragen, leere Felder bleiben als offen sichtbar. Bei bekannten Kauflizenzen steht der Listenpreis. Betreiber-Doku und Leistungsnachweis bleiben ohne Preise.
- Technik-Doku: Die Adressen der Modulautoren unter „Installierte Module“ sind wieder lesbar. Bisher hat der Schutzfilter viele davon unkenntlich gemacht.

## 0.2.1 (26.12.2026)

- Das Formular zeigt einen Hinweis auf den Forum-Thread für Rückmeldungen. Er lässt sich mit „Verstanden“ ausblenden.

## 0.2.0 (26.12.2026)

Erste veröffentlichte Fassung (Beta).

- Neuer Leistungsnachweis: Unter „Bestellter Umfang“ ankreuzen, was bestellt war. Das Modul zählt je Raum, was es in der Anlage findet, und stellt beides gegenüber: umgesetzt, weniger gefunden, nicht gefunden, zusätzlich. Dazu eine Seite für Einweisung, Restarbeiten und Unterschriften. Je Raum eine Zeile, jedes Gerät zählt einmal mit seiner wichtigsten Funktion.
- Der Katalog beginnt mit der Infrastruktur: Rechner, Einrichtung auf vorhandenem Rechner, Lizenzen, Gateways, Netzwerk, Datensicherung. Betriebssystem, Symcon-Version, Lizenzumfang und die Gateways mit ihrer Gerätezahl stehen im Aufmaß.
- Lizenzen und Laufzeiten: eine Tabelle mit Anbieter, Lizenznehmer, Ablaufdatum, Verlängerung und den Folgen, in Betreiber-Doku und Leistungsnachweis. Das Ende der Subskription von Symcon und IPSView liest das Modul aus. Was in den nächsten 90 Tagen endet, ist hervorgehoben.
- Wartungsplan in der Betreiber-Doku: Schwache Batterien, stumme Geräte und endende Lizenzen kommen automatisch hinein. Datensicherung, Updates und Firmware sind vorgegeben, eigene Arbeiten kommen im Formular dazu. Der nächste Termin ergibt sich aus „Zuletzt erledigt“ und dem Abstand, Fälliges ist hervorgehoben.
- Stückliste: Am Anfang steht, wie viele Einträge keinen auslesbaren Hersteller haben. Die Spalte „Angaben“ zeigt, was erkannt und was von Hand eingetragen ist. Das Formular nennt die Zahl des letzten Laufs.
- Stückliste: MQTT-Einträge mit demselben Thema zählen als ein Gerät. Nutzt ein bekanntes Gerät das Thema, gehören sie zu ihm. Zusatzfunktionen wie Raumgruppen, Sprachausgabe oder Abrechnungen stehen nicht mehr als Gerät eines Herstellers in der Liste.
- Stückliste: Hersteller bei Z-Wave (mit Kennung, Firmware und Seriennummer) und Matter (mit Modell). Mehrere Z-Wave-Instanzen desselben Geräts zählen einmal.
- Technik-Doku: Bei Instanzen mit Fehler steht der Klartext des Moduls neben der Statusnummer.
- War das System während eines Laufs ausgelastet und fehlen deshalb Konfigurationen, sagt das die Abschlussmeldung.
- Der Schutzfilter hält lange MQTT-Themen aus lesbaren Wörtern nicht mehr für einen Schlüssel.
- Der Katalog zählt Symcon-Visualisierungen und IPSView-Ansichten und kennt die IPSView-Lizenz als eigene Position. Entwürfe und Tests lassen sich unter „Visualisierungen und Ansichten“ abwählen.
- Eine Wärmepumpe, die über zwei Module eingebunden ist, zählt einmal. Ein Stromspeicher zählt auch dann, wenn nur der Wechselrichter seine Werte liefert.
- Der Schalter „Zusätzlich PDF-Dateien erzeugen“ gilt für Betreiber-Doku und Leistungsnachweis.
- Betreiber-Doku: Die zentrale Technik nennt eine Wärmepumpe über zwei Module einmal und den Speicher am Wechselrichter, wie im Leistungsnachweis.
- Betreiber-Doku: Einzeln stehen nur noch Geräte mit schwacher Batterie und solche, die lange nichts gemeldet haben. Die übrigen fasst ein Satz zusammen. Alte Einbindungen, deren gleichnamiges Gerät über ein anderes Modul noch meldet, und stumme Demo-Geräte entfallen.
- Betreiber-Doku: Automatiken ohne Namen heißen nach dem, was sie schalten, zum Beispiel „Kaffeemaschine, Wochenplan“.
- Betreiber-Doku: Türschlösser heißen „auf- und zuschließen“, Markisen „aus- und einfahren“, Jalousien „öffnen und schließen“, auch wenn im Raum nur der einzelne Wert verknüpft ist. Fachbegriffe wie „Master Volume“ oder „Sensor Multilevel“ stehen im Klartext. Heißt ein Gerät nur wie der Raum, kommt der Hersteller dazu.
- Betreiber-Doku und Leistungsnachweis: Thermostate, die in keinem Raum liegen, kommen nach ihrem Namen in den passenden Raum („TRV Kinderzimmer 2“ zu „Kind II“). Sind im selben Raum Thermostate mehrerer Module angelegt, zählen die, die funktionieren und zuletzt gemeldet haben. Die Batterieliste nennt den Raum ebenso.
- Betreiber-Doku: Übrig gebliebene Wochenpläne, die neben dem vom Modul verwalteten Plan noch aktiv sind, stehen nicht mehr doppelt in der Tabelle. Die Technik-Doku nennt sie unter den Auffälligkeiten.
- PDF: Kurze Tabellen bleiben mit ihrer Überschrift auf einer Seite, die letzte Zeile einer langen Tabelle steht nicht mehr allein.
- Name „DG65-Toolkit Anlagendoku“, Lizenz PolyForm Noncommercial 1.0.0.
- Formular nach der gemeinsamen Regel der DG65-Module: Wozu, Dokumentation & Hilfe, wählbarer Aufbau, Über dieses Modul. Kurze Beschriftungen, die Erklärung steht darunter.
- Statuszeilen zeigen, woher die Räume kommen, wann zuletzt eine Doku erzeugt wurde und ob ein Übergabestand gespeichert ist. Während eines Laufs erscheint eine Fortschrittsanzeige.
- Der Ordner für Kopien ist entfallen. Die Dokumente liegen als Medienobjekte unter der Instanz, das Modul schreibt keine anderen Dateien.
- Neuer Schalter „Öffentliche Adressen anzeigen“, ab Werk aus: IP-Adressen und Rechnernamen im Internet erscheinen nur auf Wunsch, Adressen im Heimnetz immer. Der Änderungsbericht richtet sich auch bei einem älteren Übergabestand danach.
- Formular, Meldungen und Dokumente auf Deutsch und Englisch.
- Steckdosen heißen in der Betreiber-Doku „Steckdose“, denn geschaltet wird nur der Strom, nicht das Gerät.
- Der Schutzfilter entfernt zusätzlich Hook-Adressen, Schlüssel in Adressen mit `?k=`, Funkcodes, NRG-Stack-Lizenzschlüssel, Fahrgestellnummern, Kennzeichen und Koordinaten. E-Mail-Adressen fallen in jedem Feld weg, solange „Logins und E-Mail-Adressen anzeigen“ aus ist. Auch Objektnamen werden geprüft.
- Ein vor dieser Fassung gespeicherter Übergabestand ist nicht mehr lesbar und muss neu festgeschrieben werden.

## 0.1 (24.12.2026)

- Erste Fassung: Technik-Doku, Betreiber-Doku als HTML und PDF, Stückliste, Änderungsbericht, Schutz der Zugangsdaten.
