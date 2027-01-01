# Changelog

*Nachgetragen 15.09.2026 (Dietmars Fund: "Ich habe gerade gesehen, Du schreibst
dir da nichts auf!?") — zwischen `0.9.5-beta.3` (Build 71, 11.09.2026) und
`0.9.5-beta.3` (Build 135, 14.09.2026) wurden 64 Commits gepusht, ohne die
Versionsnummer je zu erhöhen oder ein Änderungsprotokoll zu führen. Diese
Datei fasst die Lücke rückwirkend zusammen (nach Tag gruppiert, nicht 1:1 pro
Commit — an einem Tag allein liefen z. B. 13 aufeinanderfolgende
Pixel-Korrekturen an einem einzigen Badge, die als EIN Punkt zusammengefasst
sind) und wird ab jetzt bei jedem Push gepflegt, `version` in `library.json`
inklusive.*

## 0.19.3 (2027-01-01)

- Anlagenschema: Die Temperatur des Heizkreises steht jetzt auf dessen Vorlauf hinter Mischer und Pumpe, vorher auf dem Rücklauf. Der zweite, doppelte Wärmepumpen-Vorlauf hinter dem Puffer entfällt
- „Mischer“ und „Pumpe (kein Status)“ überlappen nicht mehr

## 0.19.2 (2026-12-30)

- Anlagenschema, kompakte Monoblock-Ansicht: Geräte mit einem Lüfter werden mit niedrigem Gehäuse gezeichnet, mit zweitem Lüfter wie bisher hoch. Die Simulation zeigt das Einlüfter-Gerät. Die Drehzahl der Umwälzpumpe steht jetzt in der unteren Leiste neben den Lüftern.

## 0.19.1 (2026-12-29)

- Anlagenschema: inaktive Wärmepumpen-Instanzen werden nicht mehr gezeichnet. Instanzen mit Störung bleiben sichtbar.

## 0.19.0 (2026-12-29)

- Anlagenschema: neue kompakte Ansicht für Monoblock-Wärmepumpen mit externem Warmwasserspeicher, Wärmetauscher und Umwälzpumpe im Gerät, Kennwerten oben und Zuständen unten. Schalter „Monoblock: kompakte Anlagenansicht" hinter dem Doppelpfeil, ab Werk aus. Filter, Ausdehnungsgefäß, Überströmventil und Zirkulationspumpe sind einzeln zuschaltbar. Bei zweitem Heizkreis, Kombispeicher oder Frischwasserstation bleibt die bisherige Zeichnung.

## 0.18.3 (2026-12-29)

- PV-Monitor, eigenständige Webseite (IPSView/Browser): Reiter, Ansicht und gewählter Tag werden gemerkt und nach einem Neuöffnen wiederhergestellt (bis 30 Minuten nach der letzten Bedienung). Unsichtbare Seiten rufen keine Daten mehr ab.

## 0.18.2 (2026-12-27)

- PV-Monitor, eigenständige Webseite (IPSView/Browser): wird nicht mehr zwischengespeichert. Zur Fehlersuche (Rücksprung auf den ersten Reiter) meldet die Seite Reiter, Seitenalter und Auslöser eines Reiterwechsels ins Debug-Fenster der Instanz.

## 0.18.1 (2026-12-24)

- PV-Monitor, eigenständige Webseite (IPSView/Browser): bei dunklem Hintergrund helle Schrift, auch ohne die Option für dunkle Darstellung; Angabe zur Bildschirmbreite (viewport), damit sie auf dem Handy nicht als verkleinerte Desktopansicht erscheint.
- Rückblick: auf schmalen Anzeigen werden die Tages-Knöpfe nicht mehr abgeschnitten.

## 0.18.0 (2026-12-24)

- PV-Monitor: neuer Reiter „Rückblick“ (nur mit EMS, Daten ab EMS 0.120.0). Je aufgezeichnetem Tag: was das EMS bei jeder Planung wusste, was es entschieden hat und was dann gemessen wurde. Aufzeichnung im EMS unter „📅 Planung“ einschalten.

## 0.17.21 (2026-12-23)

- Messung: Aufbauzeit jedes Pakets (Energiefluss, Prognose) als Debug-Meldung "Aufbau" und in der Paketstatistik (Art `build`, Summe in Millisekunden). Dabei gefunden: ein Paket kostete auf Privat rund 1,2 s, davon ~0,8 s die Preiskurve am Netzknoten und ~0,2 s die Fahrzeug-/Grid-Rewards-Abfrage an Partnermodulen. Diese drei Abfragen werden jetzt kurz zwischengespeichert (Preiskurve 120 s, Fahrzeuge/Grid Rewards 20 s). Weniger CPU je Paket, damit konnte der Takt schneller werden: Energiefluss-Kachel Standard-Mindestabstand 2 s statt 5 s, Prognose-Kachel 30 s statt 5 s (ihre Werte ändern sich kaum). Gilt für neue Instanzen; gespeicherte Werte bleiben.

## 0.17.20 (2026-12-20)

- Fehlersuche: Energiefluss-Kachel und PV-Monitor vermerken jeden Abruf ihrer eigenständigen Seite im Debug der Instanz
  (Meldung „Hook“): ganzer Seitenaufruf (SEITE), Datenabruf (Daten) oder Aktion, dazu Adresse und Browserkennung des
  Aufrufers. So lässt sich erkennen, ob ein Fremdsystem wie IPSView die Seite regelmäßig komplett neu lädt.

## 0.17.19 (2026-12-17)

- Energiefluss-Kachel: Bei jeder Aktualisierung wurden alle Symbole, die Diagnoseliste und das Haus-Symbol in der Mitte
  neu gezeichnet (rund 80 Elemente), auf der eigenständigen Seite (IPSView/Browser) alle 30 Sekunden sichtbar. Jetzt
  werden Symbole nur noch bei Änderung von Symbol oder Ladestand gezeichnet, die Diagnoseliste ersetzt nur geänderte
  Zeilen; sonst ändern sich nur die Zahlenwerte.
- Monitoring: Kommen neue Werte von selbst (Abruf der eigenständigen Seite, Push), setzt sich das Diagramm ohne
  Einblendanimation neu, statt sich jedes Mal von neuem aufzubauen. Gilt für Highcharts und ECharts. Beim Wechsel von
  Reiter oder Tag bleibt die Animation wie bisher.

## 0.17.18 (2026-12-10)

- Monitoring: Der Strompreis im Tagesplan wechselt jetzt genau am Slot-Beginn (zuvor 5 Minuten zu früh, wenn
  feinere Messlinien im Diagramm lagen). Beim Auffüllen auf das feine Raster galt der nächstgelegene statt
  des laufenden Slots.

## 0.17.17 (2026-12-06)

- Monitoring: Die „Last“-Linie im Tagesplan zeigt in Netzlade-Fenstern nicht mehr die Ladeleistung der
  Batterie mit (zuvor z. B. ~24 kW statt der echten Last). Die Aufteilung folgt jetzt wie in der
  Bilanzkurve: PV lädt zuerst die Batterie, der Rest der Ladung ist Netzladung und zählt nicht zur Last;
  Einspeisung über die PV hinaus kommt aus der Batterie.

## 0.17.16 (2026-12-06)

- Kacheln: feste Texte erscheinen auch dann deutsch, wenn Symcons `Translate()` im
  jeweiligen Aufruf (WebHook-Seite, z. B. IPS-View-WebView, oder Kachel in fremder
  Sitzung) Englisch liefert. Das HTML enthält zusätzlich die deutsche Tabelle aus der
  `locale.json`; `tr()` nimmt sie, wenn der Server nichts übersetzt hat und die
  Browsersprache Deutsch ist. Gilt für alle acht Kachel-Module.

## 0.17.15 (2026-12-06)

- **Monitoring: neue Option âHost ist dunkel und gibt der Kachel keine Textfarbe vorâ (Forum 144394, Christoph).** In einem WebView-Element von IPS View erbt die Kachel keine helle Schrift, Legende, Datumsleiste und MenÃ¼s waren schwarz auf dunklem Grund. Mit der Option bekommt die Kachel eine helle Textfarbe. Sie gilt nicht, wenn âSymcon-OberflÃ¤che ist auf Hell gestelltâ gewÃ¤hlt ist, der Hintergrund bleibt transparent.

## 0.17.14 (2026-12-06)

- **Energieprognose: Die automatische Einheiten-Erkennung kippt bei Schnee oder dunklen Wochen nicht mehr von W auf kW (Forum 144394, Stefan).** Bei nur 18 W Leistung wurden daraus 18 kW, die Ist-Linie lief aus dem Bild und âPV Istâ zeigte 168 statt 0,17 kWh. Der Suffix wird jetzt auch aus der Darstellung der Variablen gelesen (in Symcon 9 steht er dort), die GrÃ¶Ãenordnung aus den letzten 365 statt 7 Tagen, und eine einmal erkannte Einheit W wird je Variable gemerkt.

## 0.17.13 (2026-12-03)

- **Monitoring: Das Formular zeigt jetzt, welche MPPT-Stränge gefunden wurden (Forum 144915).** Neue Statuszeile unter „Datenquelle“. Der veraltete Hinweis, ohne InverterHubMonitor müssten die Stränge von Hand gewählt werden, ist korrigiert, ebenso der Text im leeren MPPT-Reiter. Die vier MPPT-Felder gelten nur, wenn automatisch nichts gefunden wird.
- **Energieprognose: nur noch ein Alias** in der Instanzauswahl („NRG-Stack Energieprognose“), der Eintrag „PV-/Lastprognose“ entfällt.

## 0.17.12 (2026-11-29)

- **Autarkie/Eigenverbrauch: ein Wechselrichter-Netzfeld ohne eigenen Zähler verdeckt keinen manuell eingetragenen Netzzähler mehr (Forum, InverterHub-Thread).** Gibt es mehrere Netz-Knoten, hat die Tabelle bisher nur den ersten ausgewertet, und das war ein Netzfeld des Wechselrichters, das im Archiv nur Nullen liefert (0,0 kWh, 100 %). Jetzt werden die sichtbaren Netz-Knoten der Reihe nach geprüft, und der erste mit Energie im Archiv zählt.

## 0.17.11 (2026-11-29)

- **Autarkie/Eigenverbrauch rechnet nicht mehr über die Ersatzquelle, nur weil der Hauptwert gerade veraltet ist (Forum, InverterHub-Thread).** Die Tabelle übernahm den Live-Zustand „Ersatzquelle aktiv“ (Hauptwert seit über 60 Sekunden nicht aktualisiert) in die Archivauswertung. Aktualisiert sich der Netzzähler seltener, wurde je nach Moment des Öffnens die Ersatzvariable mit anderem Vorzeichen (und leerem Archiv) ausgewertet: 0,0 kWh und 100 %. Die Archivauswertung nimmt jetzt immer die Hauptvariable, wenn sie archiviert ist, sonst die Ersatzvariable – jeweils mit ihrem eigenen Vorzeichen. Gilt für Netz, PV, Batterie und Haus.

## 0.17.10 (2026-11-29)

- **Autarkie/Eigenverbrauch: Archivzeilen mit unmöglichem Mittelwert werden verworfen (Forum, InverterHub-Thread).** Liegt der Mittelwert (Avg) einer Archivzeile außerhalb von Min/Max, ist die Zeile defekt (z. B. falscher Aggregationstyp „Zähler“ oder beschädigter Datensatz) und fließt nicht mehr in die kWh-Summe ein.
- **Diagnose:** Die Quoten-Tabelle schreibt ins Debug der Kachel-Instanz, welche Variable, welches Vorzeichen, wie viele Archivzeilen (und wie viele verworfen) sie verwendet hat und was dabei herauskam. Für die Fehlersuche bei Anzeigen mit 0,0 kWh.

## 0.17.9 (2026-11-28)

- **Prognose: keine Archiv-Warnungen mehr im Meldungs-Log (Forum, somm).** Bei einem defekten Archivdatensatz („Aggregation von Datensatz aus der Zukunft fehlgeschlagen“) schrieb die Prognose alle 15–30 Minuten eine Warnung ins Log; der Rückfall auf die Rohwerte lief bereits, nur die Warnung blieb. Sie wird jetzt abgefangen wie bei den Stundenwerten.
- **Autarkie/Eigenverbrauch: nicht archivierte Netzvariable zeigt „–“ statt 0,0 kWh und 100 % (Forum, InverterHub-Thread).** Wird die Netz-Variable nicht im Archiv protokolliert, ist die Auswertung nicht möglich; bisher kam daraus „Bezug 0,0 / Einspeisung 0,0“ und 100 %.

## 0.17.8 (2026-11-28)

- **Weniger Log-Rauschen (Forum, hbraun).** Die Meldung „NRG Dashboard: N Geräte, M Diagnose-Einträge gefunden“ stand bisher alle 5 Minuten im Meldungs-Log. Sie erscheint jetzt nur noch beim ersten Lauf und wenn sich die Zahlen ändern.

## 0.17.7 (2026-11-28)

- **Netz invertieren wirkt jetzt auch auf Import/Einspeisung in der Tabelle (Forum, InverterHub-Thread).** Bei manuell eingetragenem Netzzähler drehte „Netz invertieren“ nur die Live-Anzeige; Eigenverbrauch/Autarkie und die Spalte Netz rechneten mit dem ungedrehten Archivwert, Einspeisung und Netzbezug waren vertauscht. Das Vorzeichen gilt nun überall gleich.

## 0.17.6 (2026-11-26)

- **PV-Monitor: schneller Start (Forum, Raspberry Pi).** Beim Öffnen werden nur noch gestern, heute und morgen vorab geladen (bisher acht Tage); jeder weitere Tag wird beim Blättern einzeln nachgeladen, wie es für Tage ab dem neunten ohnehin schon galt. Auf einem Raspberry Pi sinkt der erste Aufbau damit von rund 5 auf rund 1,5 Sekunden, das Blättern zu älteren Tagen braucht dafür bis zu etwa 1 Sekunde je Tag.

## 0.17.5 (2026-11-25)

- **PV-Monitor: Aufbau nur noch einmal und weniger Archivzugriffe (Forum, Raspberry Pi).** Beim Öffnen der Kachel liefen mehrere Aufbauten gleichzeitig (im Debug stand jeder Tag doppelt). Jetzt baut nur einer, die anderen warten und übernehmen das Ergebnis (20 Sekunden gültig; bei Konfigurationsänderung und Nachforderung wird neu gebaut). Außerdem werden der Netzbezug in 15-Minuten-Balken und die Tages-/Monats-/Jahres-Bezugsenergie abgeschlossener Tage 1 Stunde zwischengespeichert.

## 0.17.4 (2026-11-25)

- **PV-Monitor: schnellerer Aufbau (Forum, Raspberry Pi).** Die Zeitmessung zeigte rund 3 s je Tag, davon 1,5 s für die Monatsspitze des Netzbezugs (je Monat identisch, trotzdem je Tag neu aus dem Archiv gelesen) und 0,9 s für den Energiefluss abgeschlossener Tage. Die Monatsspitze wird jetzt 10 Minuten, der Energiefluss abgeschlossener Tage 1 Stunde zwischengespeichert. Die Einstrahlungs-Variable war nicht die Ursache.

## 0.17.3 (2026-11-25)

- **PV-Monitor: Zeitmessung je Tag und Teilschritt.** Die Debug-Meldung „Timing“ nennt jetzt je Tag die Zeit für Archivreihen, Erwartungskurve, Preis, Spot, Energiefluss, Netzbezug, Monatsspitze und übrige Felder. Anlass: Der Tageskurven-Aufbau braucht auf einem Raspberry Pi rund 2 s je Tag (Forum). Keine Verhaltensänderung.

## 0.17.2 (2026-11-25)

- **PV-Monitor: Zeitmessung im Debug.** Der Kachelaufbau meldet in der Debug-Ausgabe der Instanz (Meldung „Timing“), wie lange Tageskurven, Energie-Auswertung der Einstrahlung, PV/Akku und die übrigen Felder brauchen. Damit lässt sich bei langsamem Aufbau (Forum, Raspberry Pi) der teure Schritt finden. Keine Verhaltensänderung.

## 0.17.1 (2026-11-25)

- **Schneller Aufbau des PV-Monitors (Forum, Raspberry Pi).** Mit gesetzter Einstrahlungs-Variable dauerte der Kachelaufbau auf kleinen Systemen 10–15 Sekunden, weil die mehrjährige Tagesaggregat-Abfrage je Render mehrfach lief. Das Ergebnis wird jetzt je Variable 10 Minuten zwischengespeichert; spätere Aufbauten laufen ohne erneute Archivabfrage. Der erste Aufbau nach dem Hinzufügen bleibt unverändert.

## 0.17.0 (2026-11-24)

- **Neu: Ladefenster je Wallbox im Tagesplan (PV-Monitoring).** Über dem Preisverlauf zeigt der Tagesplan je Wallbox einen Balken: **türkis die geplanten Ladefenster** (Vertragsfeld `planWindows`, charger 1.15: Liste `{from, to [, powerW]}` in Unixzeit, nur nicht beendete Fenster; ChargerHub 0.17.0, vom EMS ab 0.114.0 gefüllt) und **grün das bereits tatsächlich Geladene** aus dem Archiv der Leistungsvariable (Rückgriff aufs Archiv, weil `planWindows` beendete Fenster nicht mehr enthält; Laden = zusammenhängend über 100 W, Lücken bis 15 Minuten gehören dazu). Im Rückblick (vergangene Tage) nur das Geladene. Quellen: ChargerHub, OCPPHub, ChargerEEBUSHub und Wallboxen anderer Autoren über die allgemeine Fremdsuche; Doppel (gleiche Leistungsvariable oder `deviceSerial`) erscheinen einmal, Wallboxen ohne Plan und ohne Laden an dem Tag bekommen keinen Streifen. Im Tooltip steht das Fenster unter der Maus (geplant mit Leistung, geladen, „kalibriert gerade“ bei `calibrating`). Beide Diagramm-Engines (ECharts, Highcharts); die Streifen sind eigene Legendeneinträge („WB 1 (geplant)“, „WB 1 (geladen)“) und lassen sich ausblenden. Prüfstand `tests/ladefenster.test.php` (22 Prüfungen, PHP und die Kachel-Hilfen mit node).

## 0.16.0 (2026-11-22)

- **Neu: Gruppen über den Gruppennamen (Ladepark, Garage).** Geräte mit demselben Gruppennamen werden im Energiefluss zu **einem** Knoten mit berechneter Summe, der wie jeder Sammelzähler eine Ebene tiefer aufklappt (Auftrag Dietmar/EMS 22.11.2026). Zwei Fälle: (1) mehrere Wallboxen als „Ladepark“: Der Name kommt aus dem Vertrag (`groupName`, ChargerHub charger 1.14, auch Fremdmodule; OCPPHub und ChargerEEBUSHub liefern es noch nicht); (2) eine Wallbox mit Licht und Werkstatt als „Garage“: In der Geräteliste der Kachel („Automatisch gefundene Geräte“) gibt es neue Spalten **„Gruppe (leer = Vorgabe)“** und **„Vorgabe-Gruppe“**; dort kann jedes Gerät einer Gruppe zugeordnet werden, der Name aus dem Vertrag ist die Vorgabe, „-“ nimmt ein Gerät aus der Gruppe seines Moduls heraus. Gleiche Namen gelten ohne Groß-/Kleinschreibung, höchstens 60 Zeichen, eine Gruppe braucht mindestens zwei Geräte. Nicht aufgenommen werden Kernrollen (Solar, Batterie, Netz, Haus), ausgeblendete Geräte, Geräte ohne Leistungsvariable und Geräte, die schon Mitglied eines Sammelzählers (MeterHub) sind: Diese Zuordnung gilt vor dem Gruppennamen, damit die Leistung nicht doppelt zählt. Eine Gruppe nur aus Wallboxen trägt das Wallbox-Symbol, eine gemischte das allgemeine. Der Knotenwert ist die Summe der Mitglieder (neu: Knoten ohne eigene Messung, `sumPowerIDs`); die Detailansicht der Gruppe zeigt Leistung und Energie je Tag aus der Summe der Mitglieder, dazu „Summe/Einzeln/Gestapelt“ aus 0.14.0. Mitglieder, die in einer Gruppe stecken, bleiben in der Geräteliste sichtbar (Spalte „Gruppe“), damit man sie wieder herausnehmen kann. Prüfstand `tests/gruppen.test.php` (23 Prüfungen) und Szenarien „Gruppenknoten Ladepark“.

## 0.15.0 (2026-11-22)

- **Neu: Modul „Lüftung“ (`NRGDashboardVentilation`).** Eigene Kachel für Lüftungs- und RLT-Anlagen (Auftrag Dietmar/EMS 22.11.2026, Feldregister SUITE.md „Kanonisches Feldregister: `Type=>'ventilation'`-Vertrag“ 1.0 und 1.1). Jede Anlage, deren Modul `<PRÄFIX>_GetFunctions` mit `contractType` (sonst `Type`) `ventilation` und Hauptversion 1 liefert (RLTHub, WPISM8 u. a.), erscheint als Karte: Temperaturen (Außen-, Zu-, Abluft), CO₂, Wirkungsgrad der Wärmerückgewinnung, Filterlaufzeit, Ventilator-Volumenstrom (Einheit aus `fanFlowUnit`: `m3/h` oder `%`, leer = wie vom Profil), Filterwarnung und Sammelstörung. Felder mit ID 0 oder leer bleiben ausgeblendet („nicht geliefert“), ein Eintrag mit `lastSeenAt` älter als 10 Minuten oder `reachable` false trägt den Hinweis „Daten möglicherweise veraltet“. Gefunden über die allgemeine Fremdsuche (`libs/ForeignDiscovery.php`, je Eintrag gefiltert, eine Liste mit `heatpump` und `ventilation` liefert jeder Kachel nur ihren Typ); die eigenen RLT-Präfixe sind nicht ausgenommen. Nur Anzeige. Optional nur eine Instanz anzeigen, Standalone-Seite für Browser/IPSView, wählbarer Formular-Aufbau, Zweisprachigkeit. Warum eine eigene Kachel: eine Lüftung hat keine Leistungsvariable und passt nicht als Knoten in den Energiefluss. Prüfstand `tests/lueftung.test.php` und `.tools/szenarien-ventilation.php`.

## 0.14.2 (2026-11-22)

- **Neu: Wärmepumpen anderer Autoren (z. B. WPISM8, Wolf ISM8) per allgemeiner Vertragssuche.** Energiefluss (Tile), Wärmepumpen-Monitor und Heizungsschema fanden Wärmepumpen nur über eine feste Liste von Modulen (HeishaMon, WPHub, WPModbusHub, WPModbusGateway, SamsungEhs, WPBsbLan, WPEEBUSHub). Jetzt gilt für alle drei dieselbe Suche wie bei den Wallboxen (0.14.1): `IPS_GetModuleList`, Gerätemodule, `<PRÄFIX>_GetFunctions`; je **Eintrag** wird nach `contractType` (sonst `Type`, sonst `function`) `heatpump` und Vertrags-Hauptversion 1 gefiltert, nie die ganze Liste. Eine Liste mit mehreren Gerätearten (WPISM8: `heatpump` und `ventilation`) liefert so nur die Wärmepumpen; Lüftung gehört nicht dazu. Die Präfixe der festen Liste sind ausgenommen, eine schon bekannte Leistungsvariable erscheint nie doppelt, deaktivierte Instanzen und falsche Funktionssignaturen werden übersprungen, Zeitbudget 3 s. Nur Anzeige, Quelle `ext:<PRÄFIX>`. Die Suche steht einmal in `libs/ForeignDiscovery.php` (Trait `NRGDashForeignDiscovery`) und dient auch der Wallbox-Suche. Prüfstand `tests/fremdsuche.test.php` (ersetzt `tests/fremdwallbox.test.php`).

## 0.14.1 (2026-11-21)

- **Neu: Wallboxen anderer Autoren im Energiefluss (Fremdanbindung).** Die Kachel fand Wallboxen bisher nur über ChargerHub, OCPPHub und ChargerEEBUSHub. Jetzt sucht sie zusätzlich allgemein: über `IPS_GetModuleList` das Präfix jedes Gerätemoduls, dann `<PRÄFIX>_GetFunctions`; angenommen werden Einträge mit `contractType` (sonst `function`) `charger` und Vertrags-Hauptversion 1 (SUITE.md „Fremdanbindung“). Eigene Module sind ausgenommen, Doppel erkennt sie über `deviceSerial` und `duplicateOf`, die Quelle heißt `ext:<PRÄFIX>`. Nur Lesesicht: Leistung und Status, keine Steuerung. Jeder Aufruf ist gekapselt (falsche Signatur oder Fehler: übersprungen), Zeitbudget 3 s im bestehenden 5-Minuten-Takt der Gerätesuche. Prüfstand `tests/fremdwallbox.test.php`.
- **Fix: Zählersprung im Archiv verfälschte „Energie je Tag“ der Detailansicht.** Springt ein Energiezähler kurz auf einen viel zu hohen Wert und zurück (Fund 20.11.2026: 12 Minuten auf 54,6 kWh bei einem Licht-Zähler), zählte das Archiv den Sprung als Tagesverbrauch (54,8 kWh für „Außen“ statt etwa 0,2 kWh). Die Detailansicht prüft Tage über 5 kWh gegen die aus der Leistung integrierte Energie: liegt der Zählerwert über dem Dreifachen plus 2 kWh, wird der Tag aus der Leistung berechnet, und ein Hinweis unter dem Diagramm nennt die korrigierten Tage. Betrifft die Summenansicht ebenso wie „Einzeln“ und „Gestapelt“. Prüfstand `tests/zaehlersprung.test.php`.

## 0.14.0 (2026-11-20)

- **Neu: Detailansicht von Gruppenzählern mit „Summe“, „Einzeln“ und „Gestapelt“.** Bei einem Gruppenzähler (Verschachtelung, z. B. „Haus ohne Wallboxen“) zeigte die Detailseite bisher nur die Summe als einen Verbraucher. Jetzt schaltet ein Umschalter über dem Leistungsdiagramm: „Summe“ (wie bisher), „Einzeln“ (eine Linie je Mitglied, die Summe als punktierte Linie) und „Gestapelt“ (Flächen übereinander, abgezogene Mitglieder unter der Nulllinie, gestrichelt). Das Diagramm „Energie je Tag“ schaltet mit (Balken je Mitglied, einzeln oder gestapelt; nur Mitglieder mit Energiezähler). Die Wahl bleibt im Browser erhalten. Unter dem Umschalter öffnet ein Klick auf ein Mitglied dessen eigene Detailansicht, beliebig tief; „‹“ führt eine Ebene zurück. Höchstens 16 Mitglieder je Ansicht, weitere werden als „Nicht angezeigt: n weitere Mitglieder“ gemeldet. Prüfstand `tests/gruppenverlauf.test.php`.
- Für PV-Quellen: Eine Aufteilung nach MPPT-Strings folgt in einem späteren Schritt.

## 0.13.1 (2026-11-20)

- **Neu: Schätzzähler (MeterHubEstimate) in der Kachel.** Die Kachel findet die neuen Schätzzähler des MeterHub (Vertrag `MHUBE_GetFunctions`) und zeigt sie als Verbraucher an. Ihre Werte sind geschätzt: Sie werden nur angezeigt (`measured`/`energyMeasured` = false), nie als Solar, Batterie, Netz oder Haus übernommen und nie als Ersatzquelle für einen gemessenen Zähler verwendet (SUITE.md Fremdanbindung, Regel 7). Prüfstand `tests/schaetzzaehler.test.php`.

## 0.13.0 (2026-11-19)

- **Umbau ohne Verhaltensänderung: gemeinsamer Modulrahmen als Trait (`libs/ModuleBase.php`).** Der WebHook-Eintrag (Anlegen, Entfernen, Aufräumen beim Löschen), der Lizenzhinweis und das Bestätigen von „Was ist neu“, „Wozu dieses Modul?“ und Review-Hinweis (samt geteiltem Ausblenden über Geschwister-Instanzen) standen siebenfach in den sieben Modulen. Sie stehen jetzt einmal im Trait; die Module liefern nur Hook-Pfad (`HOOK_PATH`) und Funktionspräfix (`FN_PREFIX`). Aus den Modulen entfallen 1.359 Zeilen. Die Funktionen wurden wörtlich verschoben (je Modul zeilengenau in beide Richtungen geprüft, Werkzeug `.tools/rahmen-trait.php`); Szenario-Ausgaben auf Deutsch und Englisch und die Liste der öffentlichen Funktionen sind in allen sieben Modulen unverändert (`.tools/rahmen-vergleich.sh`).
- Abweichende Varianten bleiben vorerst im Modul (eine Klassenmethode ersetzt die Trait-Methode): `propagateDismiss` in der Tile (Meldungstext „Propagation“), `DismissReviewHintApply` in PV-Monitoring und Prognose, `newsBanner`, `PurposeIntro`, `injectVersionIntoDocPanel`.

## 0.12.1 (2026-11-18)

- **Fix:** PV-Monitoring legt die Delta-Basis komprimiert im Instanz-Buffer ab. In 0.12.0 war der Buffer `PvBase` größer als 256 kB, und Symcon schrieb dadurch bei jeder Aktualisierung eine Warnung „Buffer 'PvBase' is over 256kB“ ins Log.

## 0.12.0 (2026-11-17)

- **PV-Monitoring: alle Linien eines Diagramms haben dieselbe (feinste) Auflösung.** Gröbere Kurven (Preis, Börse, stündliche Prognose, Tagesplan) werden im Browser auf das feinste Raster gebracht: Stufenkurven halten ihren Wert, andere Kurven werden linear aufgefüllt, Balken bleiben. Dadurch bleiben keine Kurven mehr ausgegraut und verschwinden nicht mehr aus dem Tooltip.

**Verhaltensänderung: weniger Datenverkehr der Kacheln (Auftrag EMS 17.11.2026, Symcon-Connect-Limit bei Paul).** Jeder offene Client bekam bisher bei jeder Änderung einer beobachteten Variablen das komplette Datenpaket, das PV-Monitoring alle 5 Minuten. Über Symcon Connect zählt das gegen das Limit.

- Neu: **Energiefluss und Prognose** senden höchstens ein Paket je Mindestabstand (Standard 5 Sekunden, einstellbar im Formular, 0 = jede Änderung sofort wie bisher). Das erste Ereignis geht sofort, weitere lösen ein nachlaufendes Paket aus, damit der letzte Stand sicher ankommt. Gesendet wird nur, wenn sich das Paket gegenüber dem zuletzt gesendeten geändert hat; sonst nur alle 30 Sekunden ein winziger Herzschlag für die Statusanzeige. Die Anzeige kann dadurch um höchstens den Mindestabstand träger werden
- Neu: **PV-Monitoring** sendet nicht mehr alle 5 Minuten das ganze Fenster, sondern nur noch die Unterschiede zum zuletzt gesendeten Stand (neue Messpunkte, geänderte Tages-kWh) und nichts, wenn sich nichts geändert hat. Der volle Satz kommt beim ersten Laden, nach Konfigurationsänderungen, bei Tageswechsel und wenn ein Client ein Paket verpasst hat. Die eigenständige Webseite (Browser/IPSView) fragt ihre Daten nicht mehr alle 30 Sekunden neu ab, sondern holt nur Neues; ihre Daten sind dadurch so aktuell wie der 5-Minuten-Takt des Moduls
- Fix: PV-Monitoring mit der Highcharts-Engine: Beim Darüberfahren werden die anderen Kurven nicht mehr auf 20 % ausgegraut, und die Kurve unter der Maus wird nicht mehr dicker. Bei Kurven mit unterschiedlicher Punktdichte (Leistung alle paar Sekunden, Preis alle 15 Minuten) sprang die Hervorhebung sonst mit der Mausposition (Rückmeldung Hannes). Gemeinsamer Tooltip und senkrechte Linie bleiben; Sankey und Balken behalten ihr Verhalten. Die ECharts-Engine war nicht betroffen
- Neu: `GetTrafficStats()` je Modul (Energiefluss, Prognose, PV-Monitoring) liefert gesendete Pakete und Bytes je Stunde und Art (voll, Delta, Herzschlag, unverändert), zum Messen des Datenverkehrs

## 0.11.9 (2026-11-15)

- Fix: Energieansichten und Jahresvergleich bei beschädigten Archiv-Aggregaten. Liefert das Archiv für Tage leere Ergebnisse oder Tagessätze mitten am Tag (live seit 13.10.2026 bei der PV-Leistung), wurden diese Tage ausgelassen oder falsch gezählt, und `DailyEnergyMap()` gab beim kleinsten Fehler gar nichts zurück. Jetzt gilt leer/unausgerichtet wie ein Fehler und der Tag wird aus den Rohwerten berechnet; die Energieansichten nutzen denselben Rückfall; die Energiebilanz rechnet fehlgeschlagene Zeiträume tageweise aus den Rohwerten nach
- Fix: Der Rohwert-Rückfall bezog sich auf die bisher vergangene Zeit des Tages statt auf 24 Stunden und überschätzte dadurch den laufenden Tag
- Fix: Die monatsweisen Archivabfragen überlappten sich um die Zeile des Folgetags; der erste Tag jedes Monats zählte im Rückfall doppelt

## 0.11.8 (2026-11-15)

- Fix: Ein einzelner unplausibler Archivwert (z. B. 174 MW für 45 Sekunden) verwirft nicht mehr den ganzen Tag. Der Tag wird aus den Rohwerten ohne den fehlerhaften Messwert neu berechnet; sein echter Ertrag zählt im Jahresvergleich und in den Tages-Energieansichten mit (August 2026: 28.08. mit 25,29 kWh statt komplett verworfen; SEMS+ nennt 25,30 kWh)

## 0.11.7 (2026-11-15)

- Fix: Die Übersetzung wird in jedem Aufruf direkt von der Modul-Instanz geholt, nicht mehr aus einer beim „Übernehmen“ aufgebauten statischen Kette. Symcon führt Aufrufe auf verschiedenen Ausführungssträngen aus, statische Variablen gelten nur je Strang: Kacheln, WebHook-Seiten (Standalone) und Formular fanden oft keinen Übersetzer und blieben englisch, je nach Strang zufällig. Das war die eigentliche Ursache der Deutsch/Englisch-Mischung und der englischen Standalone-Seiten

## 0.11.6 (2026-11-15)

- Fix: Deutsch/Englisch-Mischung in den Kacheln, zweiter Teil: Symcons Übersetzung liefert je nach Aufrufer (Formular, Kachel, WebHook-Seite) nicht dieselbe Sprache; der Zwischenspeicher galt bisher für alle Aufrufer eines Moduls, sodass der zuerst fragende die Sprache für alle festlegte. Der Zwischenspeicher gilt jetzt je Modul und Einstiegspunkt

## 0.11.5 (2026-11-15)

- Fix: Deutsch und Englisch waren in den Kacheln gemischt (Legenden, Knöpfe und Tooltips teils englisch, Reiter deutsch): Jedes Modul hat eine eigene Sprachdatei, die Übersetzung wurde aber über alle Module im Prozess geteilt; ein Text konnte so über die Sprachdatei eines anderen Moduls abgefragt werden und blieb englisch. Die Übersetzung ist jetzt je Modul getrennt
- Fix: Drei Texte waren noch fest deutsch und erscheinen jetzt in der Symcon-Sprache: Tooltip „Netzampel“ und „Quelle“ im Energiefluss, „(Bezug)“ in der 3D-Karte

## 0.11.4 (2026-11-15)

- Neu: Die Legende des Batterie-Diagramms zeigt für „Batterie-Leistung“ einen zweifarbigen Punkt (Laden grün, Entladen orange)

## 0.11.3 (2026-11-15)

- Neu: Batterie-Diagramm im PV-Monitoring färbt die Leistungskurve nach Laden (grün) und Entladen (orange); je höher die Leistung, desto kräftiger die Farbe. Die 0-kW-Linie ist rot. Gilt für ECharts und Highcharts

## 0.11.2 (2026-11-15)

- Fix: Beim Löschen einer Instanz räumen jetzt alle sieben Module ihren WebHook-Eintrag im WebHook-Control mit auf (bisher blieben die Einträge liegen)

## 0.11.1 (2026-11-13)

- Fix: Prognose und PV-Monitoring erkennen Hell/Dunkel jetzt am Farbschema der Visualisierung (CSS-Variablen `--card-color`/`--content-color`) statt am Gerät (`prefers-color-scheme`). Behebt helle Schrift auf hellem Grund, wenn Gerät und Visualisierung unterschiedlich eingestellt sind. Die eigene Wahl (Schriftfarbe/Helles Theme) gilt weiterhin vorrangig

## 0.11.0 (2026-11-11)

- **Zweisprachig (Deutsch/Englisch):** Topologie, 3D-Karte, Heizungsschema, Prognose, WP-Monitor, PV-Monitoring und die Energiefluss-Kachel (NRGDashboardTile) folgen jetzt der Symcon-Sprache. Deutsch bleibt wortgleich.

- **Topologie: Formular und Kachel jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Gemeinsame Grundlage für die weiteren Module: `libs/NRGDASH_Text.php` (Übersetzung mit Merkliste), `libs/locale/` (gemeinsame und modul-eigene Texte), Prüfwerkzeuge unter `.tools/`.
- **„Formular: Aufbau“ findet Panels über ihren Namen** statt über den Anfang der (jetzt übersetzten) Überschrift. Die gespeicherte Auswahl bleibt gültig; Module ohne Panel-Namen funktionieren wie bisher.
- Intern: die Statuszeilen der übrigen Module vergleichen „aktiv“ nicht mehr am Anzeigetext, und alle Module tragen den Übersetzer für die gemeinsamen Formular-Texte ein. Keine sichtbare Änderung.
- **3D-Karte: Formular, Statuszeilen und Karte jetzt zweisprachig (Deutsch/Englisch).** Auch die Texte in der Karte selbst (Einführungs-Tour, Hinweise, Kategorienamen, Tooltips) folgen der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Die Panels des Formulars haben stabile Namen, „Formular: Aufbau“ findet sie darüber; die gespeicherte Auswahl bleibt gültig. Die Prüfwerkzeuge für die Karte liegen unter `.tools/` (`locale-pruefen-map.php`, `szenarien-map.php`, `deutsch-vergleich-map.php`).

- **Heizungsschema: Formular, Variablen- und Profilnamen, Statuszeilen und Kachel jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Panels haben stabile Namen (`PanelDoc`, `PanelManual`, `PanelAppearance`), die Versionszeile im Doku-Panel wird darüber gefunden. Die Kachel (inklusive Einführungs-Tour und Standalone-Seite) liest ihre Texte aus einer Tabelle, das Dezimalzeichen der Zahlen folgt der Sprache. Neue Variablen- und Profilnamen erscheinen in der Sprache, in der die Instanz angelegt bzw. übernommen wird; bereits vorhandene Variablen behalten ihren Namen. Idents, Property-Namen und Funktionen bleiben unverändert.

- **Prognose-Kachel (NRGDashboardForecast): Formular, Meldungen und Kachel jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Das gilt auch für die Namen und Auswahltexte der Einstellungen im Doppelpfeil (Instanzvariablen und die Profile `NRGDASHFC.*`): sie werden bei „Übernehmen“ in der aktuellen Sprache nachgezogen, selbst umbenannte Variablen bleiben unangetastet. Intern: die Tage der Kachel tragen einen festen Schlüssel (`key`), die Logik hängt nicht mehr am Anzeigetext; Doku-Panel und Hook-Zeile haben Namen (`PanelDoc`, `HookInfo`); Dezimalzeichen der Tagesbalken kommt aus der Anzeigesprache. Idents, Properties, Funktionen und Profilnamen sind unverändert.

- **WP-Monitor: Formular, Meldungen und Kachel jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Die Kachel nimmt Datums- und Zahlenformate, Monats- und Wochentagsnamen aus der Sprache. Legenden-Sichtbarkeit und Zeitplan-/Automatik-Logik hängen nicht mehr an Anzeigetexten.

- **PV-Monitoring: Formular und Kachel jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Formular, Statuszeilen, Meldungen, Kachel (Reiter, Legenden, Tooltips, Tagesplan-Editor, Tour) und die „Was ist neu“-Zeilen liegen in `libs/locale/NRGDashboardPVMonitor.json`; Datums- und Dezimalformate der Kachel folgen der Sprache (de-DE bzw. en-GB). Panels haben stabile Namen (`PanelDoc`, `PanelSource`, `PanelStyle`), die Versionszeile im Dokumentations-Panel wird darüber gefunden. Idents, Property- und Attributnamen bleiben unverändert.
- **PV-Monitoring: Textrückfall für „Trockenlauf“/„Nur beobachtend“ entfernt.** Die Tagesplan-Kennzeichnung (`BuildDecisionFlags`) liest nur noch die Felder `dryRun`, `observeOnly` und `observeReason` aus `EMS_GetCurrentDecision` (Vertrag 1.1); der frühere Vergleich mit dem Anfang des EMS-Statustexts entfällt, weil jedes EMS diese Felder liefert.
- **Energiefluss-Kachel: Formular, Meldungen, Kachel und Detailseite jetzt zweisprachig (Deutsch/Englisch).** Die Anzeige folgt der Symcon-Sprache; die deutsche Oberfläche bleibt wortgleich. Das gilt für das Formular samt Doku-Panel und „Was ist neu“-Zeilen, die Namen und Auswahltexte der Einstellungen im Doppelpfeil (Instanzvariablen und die Profile `NRGDASH.*`; bestehende Instanzen behalten ihre Namen, die Profil-Migration erkennt alte und neue Namen), Status- und Fehlermeldungen, die Kachel (Einführungs-Tour, Knoten, Quoten-Panel, Saison-Effekte) und die Detailseite (Kennzahlen, Ladesitzungen, Wallbox-Bedienung, Wochen-Frist). Zahlen-, Datums- und Zeitformate folgen der Sprache. Die Panels des Formulars haben stabile Namen (`PanelDoc`, `PanelDevices`, `PanelManual`, `PanelConsumers`, `PanelVehicles`, `PanelHealth`, `PanelStyle`), „Formular: Aufbau“ findet sie darüber; die gespeicherte Auswahl bleibt gültig. Texte, die Partnermodule liefern (Begründungen, Grund und Beginn der Grid Rewards), übersetzt das Partnermodul selbst. Prüfwerkzeuge: `.tools/locale-pruefen-tile.php`, `.tools/szenarien-tile.php`, `.tools/deutsch-vergleich-tile.php`; `tests/gridreward.test.php` und `tests/formlayout.test.php` laufen weiter auf Deutsch.

## 0.10.12 (2026-11-09)

- **Fehler behoben: falscher Hinweis „WPHub liefert keine auswertbaren Geräte“.** Seit 0.10.11 wird eine von WPHub nur durchgereichte HeishaMon-Wärmepumpe nicht mehr doppelt gezeigt, die Abdeckungsprüfung zählte aber erst nach diesem Filter und meldete dann im Log alle fünf Minuten einen Fehlfund. Gezählt wird jetzt vor dem Filter. Nur das Log ist betroffen, die Anzeige war richtig.

## 0.10.11 (2026-11-09)

- **EEBUS-Module werden automatisch gefunden (Meldung EMS, 09.11.2026).** Wärmepumpen über **WPEEBUSHub** (`WPEEB_GetFunctions`) erscheinen im Energiefluss, im WP-Monitor und im Heizungsschema, Wallboxen über **ChargerEEBUSHub** (`CHEEB_GetFunctions`) im Energiefluss als eigene Quelle. Ohne die Module passiert nichts.
- **Fehler behoben: Wärmepumpen in der Basisform fehlten im Energiefluss.** WPHub, WPBsbLan und HeishaMon-artige Quellen liefern Type/Caption/PowerID/EnergyID/Measured ohne `function`; die gemeinsame Discovery hat solche Einträge übersprungen (Log: „liefert aber keine auswertbaren Geräte“). Die Basisfelder werden jetzt übersetzt, vom Quellmodul wird keine Zweitform verlangt. Eine Wärmepumpe, die ein Hub nur von HeishaMon durchreicht (gleiche Leistungsvariable), erscheint nicht doppelt.
- **Standalone-Webseite abschaltbar (Forum doctee, 09.11.2026).** In Prognose, PV-Monitoring, WP-Monitor, Heizungsschema und Topologie gibt es die Einstellung „Standalone-Webseite für Browser und IPSView aktivieren“ (Standard an, bestehende Installationen laufen unverändert). Aus: der WebHook wird nicht registriert und ein vorhandener Eintrag entfernt, kein Zugriff ohne Anmeldung von außen. Die Einführungs-Tour wird dafür nicht mehr über den Hook, sondern über `requestAction()` bestätigt; der Hook nimmt die Bestätigung nur noch per POST an, ein bloßer Seitenaufruf (GET) markiert die Tour nicht mehr als gesehen. Energiefluss-Kachel und Karte brauchen ihren Hook für Detailseite und Bedienung und bleiben unverändert.

## 0.10.10 (2026-11-08)

- **Energiefluss: Hinweis, wenn Grid Rewards an der Wallbox am Werk sind.** Der Wallbox-Knoten zeigt dann einen kleinen grünen Blitz-Kreis oben links (gegenüber dem Warndreieck), und auf der Detailseite steht im Abschnitt „Regelung“ die Zeile „⚡ Grid Rewards“ mit Fahrzeug, Grund und Beginn (z. B. „Schneeflocke: Grid Reward aktiv (excess) seit 15:44“). Quelle ist `TIBBERGR_GetActiveControls()` (Vertrag 1.0/2.0, nur Fahrzeuge mit `valid`); ohne Tibber-Grid-Rewards-Modul passiert nichts. Tibber kennt nur das Fahrzeug, nicht die Wallbox, deshalb ist die Zuordnung bewusst vorsichtig: zuerst die Wallboxen, deren Regler laut ChargerHub (`controlOwner`) Tibber ist, sonst die eine gerade ladende Wallbox (ab 100 W); bei mehreren Kandidaten gibt es keinen Hinweis (lieber nichts als die falsche Wallbox). Reine Anzeige. Prüfstand `tests/gridreward.test.php`.

## 0.10.9 (2026-11-02)

- **Prognose-Kachel: gemessene Linien wahlweise durchgezogen (Forum Horst, 02.11.2026).** Neue Einstellung „Gemessene Linien durchgezogen statt gestrichelt“ (Standard aus = gestrichelt, wie bisher und wie im Prognose-Modul). Die Regel dahinter: Der Diagrammtitel bestimmt die maßgebliche Linie, und die ist durchgezogen. Heißt das Diagramm „Prognose“, ist die Prognose die durchgezogene Linie und das IST die gestrichelte Referenz; im PV-Monitor ist die Erzeugung die maßgebliche Linie und deshalb durchgezogen, die „PV erwartet“ gestrichelt. Wer das IST auch in der Prognose-Kachel durchgezogen haben möchte, schaltet es hier um; ohne eigene Farbe für die gemessene Linie wird sie dann etwas dunkler als die Prognosekurve gezeichnet, damit beide unterscheidbar bleiben. Gilt für beide Chart-Engines, auch der Zurücksetzen-Knopf der Kachel setzt es auf Standard.

## 0.10.8 (2026-10-31)

- **PV-Monitoring, Bilanz: Farben selbst wählen (Dietmars Idee).** Im Formular, Panel „Darstellung“: ein **Farbschema** („Farbkreis“ = Standard seit 0.10.4/0.10.5, „Klassisch“ = die ursprünglichen Farben bis 0.10.3 mit ergänzenden Tönen für später dazugekommene Posten, „Farbenblind-freundlich“ = Palette nach Okabe und Ito, auch bei Rot-Grün-Schwäche unterscheidbar), darüber **Einzelfarben zum Überschreiben** (Netzbezug, Direktverbrauch, Netzeinspeisung, Batterie aus PV, Batterie aus Netz, Netzeinspeisung aus der Batterie, Ladestand-Linie; „Systemstandard“ = Farbe des Schemas) und der Knopf „↩️ Farben der Bilanz zurücksetzen“ (ohne Selbstpersistenz, gilt nach „Übernehmen“). Laden und Entladen über die Batterie teilen sich je Herkunft eine Farbe; die blassere Variante der Netzladung im oberen Panel wird daraus abgeleitet. Legende, Tabelle und alle Bilanz-Grafiken (Tag bis Gesamt) übernehmen die Farben. Nur die Bilanz, die anderen Reiter sind unverändert.

## 0.10.7 (2026-10-31)

- **Bilanz, Tagesansicht: Ladestand der Batterie (SOC) als Linie (Dietmars Idee, in beiden Panels).** Je Panel eine durchgezogene Linie in der Farbe der Beschriftung mit eigener Prozentachse rechts (0 bis 100 %), dazu ein Legendeneintrag „Batterie-Ladestand (SOC)“ zum Ein- und Ausblenden und die Zeile „Ladestand“ in beiden Hover-Schildern. Die Quelle ist dieselbe wie bisher für die Herkunftsrechnung (Variable „Batterie-Ladestand“ im Formular, sonst automatisch über den InverterHub). Gibt es keinen Ladestand, erscheint nichts. Nur in der Tagesansicht.

## 0.10.6 (2026-10-31)

- **Bilanz: Netzeinspeisung aus der Batterie (Dietmar: „wir haben dann und wann auch Netzeinspeisung aus der Batterie“).** Was ins Netz geht, soweit die PV es nicht deckt, kommt aus der Batterie und ist jetzt eine eigene Größe „Netzeinspeisung (Batterie)“ in Rosa/Magenta (rot-dominant: Batterie ins Netz; Violett ist blau-dominant: Netz über die Batterie). Sie zählt weder zum Verbrauch noch zum Ertrag, der Ertrag besteht nur noch aus PV-Strom. Bisher wurde sie doppelt falsch gezählt: als „Netzeinspeisung“ im Ertrag und die zugehörige Entladung als Verbrauch. Beispiel 24.10.2026 (Rohdaten, Batterie speist von 23:30 bis 23:55 mit 5 bis 8 kW bei PV = 0 ein, etwa 22 kWh): Verbrauch 47,9 → 25,8 kWh, Ertrag 39,5 → 17,4 kWh, Netzeinspeisung aus PV 24,0 → 1,9 kWh. Die Tabelle zeigt bei Bedarf die Zeile „Netzeinspeisung (Batterie)“ samt Hinweis. Die Herkunft (PV/Netz) der Entladung gilt anteilig für den Teil ins Haus. Gespeicherte Tageswerte älterer Rechenstände (Cache-Version 2) werden verworfen und vom Timer neu berechnet.

## 0.10.5 (2026-10-31)

- **Bilanz: Farben nach dem Farbkreis (Dietmar: mehr Farben aus dem ganzen Spektrum, mit Bezug).** Die drei Stationen sind Grundfarben (Sonne = Gelb, Netz = Blau, Batterie = Rot), jeder Weg des Stroms ist die Mischfarbe seiner Stationen: Direktverbrauch Gelb, Netzbezug Blau, Netzeinspeisung (Sonne ins Netz) Grün, Batterie aus PV Orange (Gelb + Rot), Batterie aus Netz Violett (Blau + Rot). Lade- und Entladeseite derselben Herkunft haben dieselbe Farbe. Ersetzt die Töne aus 0.10.4, in denen Gold, Orange und Hellgelb sowie Blau und Türkis zu nah beieinander lagen.
- **🪟 Formular: Aufbau** (SUITE.md 3a, Dietmar: „wie im Batteriewächter“) für **Kachel** (6 Fachpanels), **Karte** (3) und **Topologie** (3). Je Fachpanel wählt der Nutzer „Aufgeklappt“, „Zugeklappt“ oder „🙈 Ausgeblendet“ und eine Position 1 bis 99; kein Haken heißt Standard, bei Widerspruch gilt ausgeblendet vor zugeklappt vor aufgeklappt. Ausgeblendet heißt `visible:false`, die Werte bleiben erhalten und wirken weiter. Frei stehende Elemente direkt hinter einem Panel (z. B. „Geräte jetzt suchen“ samt Ergebniszeile, „Stil zurücksetzen“) wandern mit ihrem Panel. Zweck, Neu und Dokumentation stehen fest oben, Forum-Hinweis und „Über dieses Modul“ fest unten. Gespeichert in der neuen Property `FormLayout`, Knopf „↩️ Auf Standard zurücksetzen“ (`NRGDASH_`/`NRGDASHMAP_`/`NRGDASHTOPO_ResetFormLayout`) ohne Selbstpersistenz. Gemeinsame Bibliothek `libs/FormLayout.php`, Prüfstand `tests/formlayout.test.php` (Reihenfolge, Aufklapp-Zustand, `visible:false`, Rückfall bei unbekanntem Schlüssel, Reset, die echten Formulare der drei Module). Die übrigen vier Module (PV-Monitor, WP-Monitor, Forecast, HeatSchema) haben höchstens zwei Fachpanels und brauchen es nicht.

## 0.10.4 (2026-10-31)

- **Bilanz: Farben nach Herkunft und Verwendung.** Der Farbton zeigt die Herkunft: Gelb bis Orange = Sonne (PV), Blau und Türkis = Netz. Die Fläche zeigt die Verwendung: oben (Verbrauch) was das Haus bekommt, unten (Erzeugung) wohin der Strom geht. Strom über die Batterie behält den Farbton seiner Herkunft, beim Laden wie beim Entladen (Orange = PV, Türkis = Netz). Neu: Direktverbrauch Gold, Netzeinspeisung Hellgelb, Netzbezug Blau.
- **Batterieentladung nach Herkunft geteilt:** In der Verbrauch-Grafik steht die Entladung jetzt als „Batterieentladung (PV)“ und „Batterieentladung (Netz)“, passend zur Ladung unten. Die Tabelle zeigt weiter die Summe, die Aufteilung steht im Hinweis darunter. Ältere Cache-Einträge ohne diesen Wert werden aus Gesamt minus Netzanteil ergänzt.

## 0.10.3 (2026-10-31)

- **Bilanz: Mischverhältnis der Batterie am echten Ladestand verankert.** Die Autarkie rechnete den Batterieinhalt nur aus den Energieflüssen mit; der unbekannte Anfang und die Verluste ließen ihn davonlaufen (Dietmars Nacht vom 31.10.: Batterie stand schon bei etwa 67 %, der Topf kam aber auf rund 8 kWh, der Netzanteil der Entladung war zu hoch). Jetzt wird der Inhalt in jedem Schritt aus dem Ladestand (SOC) und der Kapazität gesetzt, der Herkunftsanteil bleibt. Liefert der InverterHub keine Kapazität, wird sie aus zusammenhängenden Lade- und Entladeabschnitten geschätzt (geflossene Energie geteilt durch die Änderung des Ladestands) und zwischengespeichert (Attribut `BalanceCapKwh`). Der Ladestand am Zeitraumbeginn kommt aus dem Archiv (er wird nur bei Änderung archiviert).

- **Bilanz: Netzbezug für die Batterieladung sichtbar.** Die Netzladung erscheint zeitrichtig auch in der Verbrauch-Grafik (blasser, damit klar ist, dass sie nicht zum Verbrauch zählt), und unter der Tabelle steht der gesamte Netzbezug mit der Aufteilung in Haus und Batterieladung.

## 0.10.2 (2026-10-31)

- **PV-Monitoring, Bilanz mit Herkunftstrennung (Dietmars Befund 31.10.: „Tagesertrag 6,02 kWh“ bei fast keiner PV, Autarkie 19 %, Netzbezug 15 Minuten nach der Batterieladung).**
  - Die **Netzladung der Batterie** (was die Batterie über den PV-Überschuss hinaus lädt, höchstens der Netzbezug) ist eine eigene Größe „Batterieladung (Netz)“ und zählt weder zum Verbrauch noch zum Ertrag. Der Ertrag besteht nur noch aus Direktverbrauch, Batterieladung aus PV und Einspeisung.
  - **Autarkiequote mit Mischverhältnis:** Die Batterie wird als Mischtopf geführt (PV-Anteil s, Ladung mischt, Entladung nimmt den Anteil s aus PV und den Rest aus Netzladung). Entladung aus Netzladung zählt nicht als autark. Der Ausgangszustand ist unbekannt (Batterie leer, Rest gilt als PV); er schwingt sich nach ein bis zwei Tagen ein. Abgeschlossene Tage werden zwischengespeichert (Attribut `BalanceDayCache`), fehlende Tage rechnet ein Timer im Hintergrund nach, bis dahin zeigt die Bilanz einen Hinweis und rechnet diese Tage nach dem alten Verfahren ohne Herkunftstrennung.
  - **Zeitversatz behoben:** Die Netzkurve der Bilanz kommt vom echtzeitfähigen Netzzähler (`latency` ≠ `delayed`, z. B. PAC2200) und nicht mehr vom verzögert archivierenden Abrechnungszähler (Inexogy). Dessen Viertelstundenwerte sind am Intervallende gestempelt (der Wert von 03:45 gilt für 03:30 bis 03:45) und verschoben die Kurve um ein Intervall. Gibt es keinen echtzeitfähigen Netzzähler, bleibt die bisherige Wahl.
  - Die Tagessummen der Bilanz sind jetzt die Summe der 5-Minuten-Werte statt Zählerstandsdifferenzen (nötig für die Herkunftstrennung); leichte Abweichungen zum Zählerstand sind möglich.

## 0.10.1 (2026-10-30)

- **Store-Review: Logging nur auf Wunsch des Benutzers.** Die Detailseite der Kachel schaltete beim Öffnen des Leistungsdiagramms die Archivierung der zugrunde liegenden Variable selbst ein. Das Logging liegt aber in der Hoheit des Benutzers und darf nicht über die Visualisierung ausgelöst werden. Die Detailseite liest den Archivstatus jetzt nur noch und verweist bei fehlenden Archivdaten auf das Formular. Dort gibt es neu den Knopf „Archivierung der Geräteleistungen aktivieren“: Er schaltet auf ausdrückliche Anweisung des Benutzers die Archivierung der Leistungsvariablen aller gefundenen Geräte ein (mit Auflistung und Logeintrag). Betroffen war nur die Kachel; die übrigen Module schalten kein Logging ein.

## 0.10.0 (2026-10-27)

- **Stable-Veröffentlichung.** Gleicher Funktionsstand wie `0.9.170-beta.69`; die Beta-Reihe endet hier, `main` und `beta` sind identisch. Migrationsvergleich gegen den bisherigen `main`-Stand: kein Bruch.

## 0.9.170-beta.69 (2026-10-25)

- **Wallbox ↔ EMS verbindlich zugeordnet.** Die Zuordnung kommt jetzt aus `EMS_GetWallboxes()` (EMS ab 0.91.0): Leistungsvariable, Bedienvariablen und die Auskunft, ob das EMS die Wallbox wirklich regelt (`emsControls`). Der Plantext-Vergleich bleibt nur als Rückfall für ältere EMS-Versionen. Regelt das EMS die Wallbox nicht (z. B. Regler Tibber), sind Ladeart, Ladeziel, Frist, Wochen-Frist und Aktionen ausgegraut und mit Hinweis versehen; der Server weist solche Schreibaktionen ebenfalls ab. Die Reglerauswahl bleibt bedienbar. Der Hinweis nennt den Grund nach EMS-Modus (Tibber Smart Charging bzw. nur beobachtet). Ohne Treffer über die Leistungsvariable greift die Zuordnung über Instanz-ID/`controlInstanceID` (eine im EMS gewählte `configuredInstanceID` geht vor).

## 0.9.170-beta.68 (2026-10-25)

- **Korrektur Wochen-Frist:** Die EMS-Funktionen werden mit der Instanz-ID aufgerufen (die generierten Funktionen erwarten sie als ersten Parameter); in beta.67 fehlte sie, die Wochen-Frist wäre nicht erschienen.

## 0.9.170-beta.67 (2026-10-25)

- **Wallbox-Detailseite: Wochen-Frist.** Je Wochentag (Montag bis Sonntag) eine Uhrzeit für die Frist und ein optionales Ladeziel; leere Zeit = keine Frist an dem Tag, Ladeziel 0 = einheitliches Ladeziel. Dazu „Montag übernehmen für alle Tage / Werktage / Wochenende“. Gespeichert wird gebündelt über `EMS_SetWeekTargets` (EMS ab 0.92.0), mit Revisionsprüfung und Fehlermeldungen je Feld. Der Block erscheint nur, wenn das EMS die Funktion anbietet und die Wallbox eindeutig einer EMS-Wallbox zugeordnet ist.

## 0.9.170-beta.66 (2026-10-25)

- Wallbox-Cockpit, Zeile „Regler“: Steht die Steuerhoheit des ChargerHub auf „Niemand“ und regelt das EMS, heißt die Kennzeichnung jetzt „EMS (kein anderer Regler)“ statt nur „EMS“, damit sie nicht wie ein Widerspruch zur vorgewählten Auswahl „Niemand“ wirkt. Der Grund der Regelung steht beim Daraufzeigen.

## 0.9.170-beta.65 (2026-10-25)

- Wallbox-Cockpit, Bedienung neu gestaltet: Die Ladeart ist eine Schaltleiste (statt Auswahlliste), das Ladeziel hat Plus/Minus, Schnellwerte (aus, 10, 20, 30, 50 kWh) und einen „Übernehmen“-Knopf, der erst aktiv wird, wenn sich der Wert ändert; die Frist hat Schnellwerte (06:00, 07:00, 08:00); „Jetzt 1 Stunde laden“ ist hervorgehoben. Rückfragen nur noch dort, wo sie sinnvoll sind (Ladeart „Aus“, „Jetzt 1 Stunde laden“, Steuerhoheit). Steht der Regler nicht auf EMS, weist ein Hinweis darauf hin, dass die Einstellungen für das EMS gelten.
- Neu, vorbereitet: Auswahl der Steuerhoheit je Wallbox (Regler). Erscheint nur, wenn der ChargerHub die Funktionen `CHUB_GetManagedByOptions` und `CHUB_SetManagedBy` anbietet (angefragt, noch nicht vorhanden). Die Kachel setzt nie selbst Properties fremder Instanzen.

## 0.9.170-beta.64 (2026-10-25)

- Wallbox-Detailseite, Abschnitt „Regelung & Plan“: Bedienung der EMS-Wallbox (ab EMS 0.85.0). Ladeart (Auswahl aus der EMS-Variable), Ladeziel in kWh, Frist und die Befehle „Jetzt 1 Stunde laden“, „Übersteuerung beenden“, „Ladeziel löschen“. Jede Änderung wird vorher bestätigt und läuft über die EMS-Variablen `EMS_WBn_*`. Die Kachel ordnet die Wallbox serverseitig dem EMS-Wallbox-Eintrag zu (über den Plantext, der nur genau einer `EMS_WBn_Plan` entsprechen darf); ist die Zuordnung nicht eindeutig oder fehlt das EMS, erscheint keine Bedienung. Werte werden geprüft (Auswahllisten, Bereich 0 bis 100 kWh, HH:MM), schnelle Wiederholungen je Variable abgewiesen (5 s), im Vorführmodus gesperrt. Jede Bedienung steht im Systemprotokoll.

## 0.9.170-beta.63 (2026-10-25)

- Wallbox-Detailseite: Neuer Abschnitt „Regelung & Plan“ (reine Anzeige, ChargerHub-Vertrag 1.9–1.12). Je Wallbox: wer sie gerade regelt (EMS, PV-Überschuss, go-e-Regler, Tibber, § 14a, Direktvermarkter), seit wann und warum; der Plantext („was als Nächstes passiert“, vom EMS befüllt); Lade-Zustand und Ladestatus; ein Fehlercode, falls einer ansteht. Gilt auch für ChargerHub-Wallboxen, die als Mitglied einer Gruppe auf Ebene 1 ausgeblendet sind. Ohne ChargerHub-Wallbox oder ältere Vertragsstände erscheint der Abschnitt nicht oder nur mit den vorhandenen Feldern.

## 0.9.170-beta.62 (2026-10-25)

- Ladesitzungen, Abgleich mit dem Sitzungszähler der Wallbox: Verglichen wird jetzt der Zuwachs des Zählers im Zeitraum der Sitzung statt seines höchsten Standes. Der Sitzungszähler der go-e zählt ab dem Anstecken, ein früherer Ladeblock derselben Anstecksitzung steht schon darauf. Eine Sitzung mit 0,60 kWh berechnet und einem Zählerstand von 2,36 auf 2,97 kWh (Zuwachs 0,61) galt deshalb fälschlich als „unsicher“. Springt der Zähler im Zeitraum zurück (neue Anstecksitzung), beginnt ein neues Segment (Hinweis aus der ChargerHub-Sitzung).

## 0.9.170-beta.61 (2026-10-25)

- Energiefluss-Kachel, Ladesitzungen: Die aus der Ladeleistung berechnete Energie je Sitzung wird mit dem eigenen Sitzungszähler der Wallbox verglichen (ChargerHub-Vertrag 1.10, `sessionEnergyID`; höchster Zählerstand im Zeitraum, Summe über alle Wallboxen der Gruppe). Weichen beide um mehr als 1 kWh und mehr als 25 % ab, zeigt die Tabelle ein ⚠️ mit dem Zählerwert und einen Hinweis „Werte unsicher“. Gerechnet wird weiter mit der berechneten Energie. Ohne Zähler, ohne Archivierung des Zählers oder bei einer Wallbox ohne Zähler in der Gruppe findet keine Prüfung statt.

## 0.9.170-beta.60 (2026-10-25)

- Energiefluss-Kachel, Ladesitzungen (Fund bei einer Anlage mit go-e, ChargerHub-Meldung): Ein einzelner unplausibler Archivwert der Wallbox-Leistung (dort 42.949.672 W, ein als vorzeichenlose Zahl gelesener Messoffset) wurde in die Sitzung integriert und ergab „288 kWh in 5 Stunden“. Die Wallbox-Leistung in den Ladesitzungen wird jetzt zusätzlich auf 1 MW je Wallbox begrenzt und prüft dabei auch Max/Min des 5-Minuten-Satzes. Werte darüber werden verworfen. Ältere Fehlwerte im Archiv bleiben dort stehen, werden aber nicht mehr mitgerechnet.

## 0.9.170-beta.59 (2026-10-25)

- PV-Monitoring, Tagesplan-Editor (Fund bei einer Anlage mit EMS 0.87.0): Vergangene Einträge (Datum vor heute oder vom EMS als „vergangen“ gemeldet) werden beim Speichern nicht mehr mitgeschickt. Ältere EMS-Stände lehnten sonst die ganze Liste ab, ein neuer Eintrag ließ sich dadurch nicht speichern („Nicht gespeichert“). Nach dem Speichern steht ein Hinweis („1 vergangener Eintrag wurde entfernt“), auch aus dem neuen EMS-Feld `removed` (ab EMS 0.89.1, tolerant gelesen).
- Der doppelte Speichern-Knopf ist weg: Gespeichert wird mit „Speichern und beenden“ oben, unten bleibt nur „Verwerfen“.

## 0.9.170-beta.58 (2026-10-24)

- PV-Monitoring, Formular „Datenquelle“ (Forum power1625): Neuer Haken „Netzleistung umkehren“ für Netz-Variablen, die Bezug als Plus und Einspeisung als Minus liefern (erwartet wird + Einspeisung / − Bezug). Wirkt auf den Netzbezug-Balken im Strompreis-Reiter, die Bilanz und den Monatsspitzenwert.

## 0.9.170-beta.57 (2026-10-24)

- PV-Monitoring, Formular „Datenquelle“ (Forum power1625): Die Feldbeschriftungen der Variablen-Auswahl sind kurz („PV-Leistung“, „Batterie-Leistung“, „Netzleistung“ …), die Erklärungen stehen als eigene, umbrechende Zeilen darunter (optional oder automatisch, Vorzeichen, Einheit). Vorher kürzte die Konsole lange Beschriftungen mit „…“, die Hinweise waren nicht lesbar.
- Neu: Auswahl „Einheit“ für PV-, Batterie-, Netz- und MPPT-Variablen: Automatisch (Suffix kW/MW aus dem Variablenprofil, wie in beta.56), Watt oder Kilowatt. Für Variablen in kW ohne Profil-Suffix; gilt auch für automatisch gefundene Variablen der jeweiligen Rolle.

## 0.9.170-beta.56 (2026-10-24)

- PV-Monitoring: Einheitenerkennung für Leistungsvariablen (Forum power1625). Eine Batterie-, PV-, Netz- oder Strang-Variable, deren Profil oder Darstellung die Einheit „kW“ (oder „MW“) trägt, wird jetzt mit dem passenden Faktor in Watt umgerechnet. Bisher las der Monitor jeden Archivwert als Watt: Eine Batterie-Variable in kW zeigte im Batterie-Reiter ±0,004 kW und im Tooltip 0,00. Gilt für Tagesverlauf, Energie-Ansichten (Woche/Monat/Jahr), Bilanz, Netzbezug-Balken und Monatsspitzenwert. Variablen in W, Prozent, W/m² oder °C bleiben unverändert; ohne Einheit im Profil wird wie bisher Watt angenommen.

## 0.9.170-beta.55 (2026-10-23)

- Prognose-Kachel (NRGDashboardForecast): Die Profile (Auswahllisten wie „Darstellung“) werden jetzt auch bei „Änderungen übernehmen“ aktualisiert, nicht nur beim Anlegen einer neuen Instanz. Dadurch erscheint „Tagesbalken“ bei bestehenden Instanzen nach einem Bibliotheks-Update und „Übernehmen“, ohne dass eine neue Instanz angelegt werden muss (Forum hfichtinger #99).

## 0.9.170-beta.54 (2026-10-23)

- Prognose-Kachel (NRGDashboardForecast), gespiegelt von Prognose Build 155: neue Darstellung „Tagesbalken (kWh je Tag)“ als dritte Auswahl bei „Darstellung“. Ein Balken je Tag mit der Tagesenergie, PV und Verbrauch nebeneinander; heute und gestern zeigen zusätzlich den Ist-Wert bisher als vollen Balken im hellen Soll-Balken. Reines HTML/CSS ohne Diagramm-Bibliothek (Forum hfichtinger #94).

## 0.9.170-beta.53 (2026-10-22)

- Energiefluss-Kachel, Fahrzeug-Zuordnung: Deaktivierte Tessie-Instanzen werden nicht mehr als Fahrzeug erkannt. Bisher zählte eine deaktivierte Instanz weiter mit und konnte die Zuordnung mehrdeutig machen (zwei Fahrzeuge mit gleichem Namen, beide „verbunden“).

## 0.9.170-beta.52 (2026-10-22)

- Energiefluss-Kachel: Fahrzeug-Zuordnung auch bei Wallboxen in einer Gruppe. Sind ChargerHub-Wallboxen auf Ebene 1 ausgeblendet, weil dieselben Leistungsvariablen als Mitglieder einer MeterHub-Gruppe („Ladestation“ mit WB 1/WB 2) vorkommen, ging die Zuordnung des Fahrzeugs verloren: Die Mitglieder auf Ebene 2 zeigten weder Fahrzeugname noch Ladestand. Die ausgeblendeten Wallboxen werden jetzt für die Zuordnung weiter ausgewertet, das erkannte Fahrzeug (Name, Ladestand) erscheint am sichtbaren Mitglied. Wirkt nach dem nächsten „Geräte jetzt suchen“.

## 0.9.170-beta.51 (2026-10-22)

- Energiefluss-Kachel: Ein eingetragener „Echter Hauslastzähler“, dessen Variable ungültig ist oder nicht mehr existiert (Forum: ID 1), wird ignoriert. Vorher zeigte „Haus“ dauerhaft 0 W, weil der ungültige Eintrag die berechnete Hauslast ersetzte. Die Warnzeile im Formular nennt das jetzt entsprechend.

## 0.9.170-beta.50 (2026-10-22)

- Energiefluss-Kachel, Formular „Manuelle Datenpunkte“: Ist ein „Echter Hauslastzähler“ eingetragen, nennt die Zeile darunter seine Variable und den aktuellen Wert und weist darauf hin, dass die Berechnung Solar − Netz + Batterie dann nicht verwendet wird. Existiert die eingetragene Variable nicht mehr, steht dort eine Warnung (die Mitte zeigt sonst dauerhaft 0 W).

## 0.9.170-beta.49 (2026-10-21)

- Preise und Kosten der Detailseiten: Der Bezugspreis-Verlauf des EMS (`EMS_GetPurchasePriceHistory`, Vertrag purchaseprice 1.x) wird jetzt auch dort bevorzugt, nicht nur bei den Ladesitzungen. Reihenfolge überall: eigener Preis aus dem Formular, dann EMS (je Viertelstunde; ist ein Slot unbekannt, greift für ihn Tibber bzw. BDEW), dann Tibber, dann BDEW. Die Anzeige nennt die EMS-Quelle („EMS-Festpreis“, „angenommen“, „Tibber über EMS“, „EMS-Preisvariable“). Das EMS wird in Stücken von höchstens 31 Tagen abgefragt, nur für die letzten 400 Tage, und die Antworten werden zwischengespeichert (vergangene Zeiträume 1 Tag, heute und Zukunft 10 Minuten).

## 0.9.170-beta.48 (2026-10-21)

- Energiefluss-Kachel, Formular „Strompreis“: neue Liste „Eigener Bezugspreis“ (Gültig ab + ct/kWh brutto). Der eigene Preis gilt vor EMS, Tibber und dem BDEW-Haushaltsdurchschnitt; bei einer Preisänderung bleibt der alte Preis für vergangene Zeiträume erhalten. Die Kostenanzeige nennt die Quelle („eigener Tarif“ bzw. „BDEW-Durchschnitt, nicht dein Tarif“). Leere Liste = bisheriges Verhalten; der ältere Einzelwert für die Ladesitzungen gilt weiter, wenn die Liste leer ist. Ein einziger Arbeitspreis, kein Tag-/Nachttarif.

## 0.9.170-beta.47 (2026-10-20)

- PV-Monitoring, Tagesplan-Editor: „Speichern und beenden“ aktualisiert den Tagesplan jetzt gleich mit. Nach erfolgreichem Speichern wird der Plan sofort neu geholt und nach etwa 35 Sekunden noch einmal, wenn das EMS ihn neu gerechnet hat.

## 0.9.170-beta.46 (2026-10-20)

- PV-Monitoring, Tagesplan: Knopf „Sofort aktualisieren“ neben „Bearbeiten“. Er holt den Tagesplan und, wenn nichts Ungespeichertes vorliegt, auch die manuellen Einträge sofort neu vom EMS (statt auf den Fünf-Minuten-Takt zu warten). Das EMS rechnet den Plan nach dem Speichern in einem Zyklus (ca. 30 Sekunden) neu, der Knopf holt nur den jeweils aktuellen Stand und stößt keine Neuberechnung an.
- Tagesplan-Editor: „Speichern und beenden“ (und „Speichern“) holt nach dem Speichern den Tagesplan sofort neu und nach etwa 35 Sekunden noch einmal, damit der neue Eintrag im Plan erscheint, ohne dass „Sofort aktualisieren“ gedrückt werden muss.

## 0.9.170-beta.45 (2026-10-20)

- PV-Monitoring, Tagesplan-Editor: Mit ungespeicherten Änderungen heißt der Schalter „Speichern und beenden“ und erledigt beides in einem Zug. Bei einem Fehler des EMS bleibt das Bearbeiten offen, die Hinweise stehen am Eintrag.

## 0.9.170-beta.44 (2026-10-20)

- PV-Monitoring, Reiter „Tagesplan“: Die manuellen Einträge werden direkt auf dem Diagramm bearbeitet statt in einem Streifen darunter. Eine Ebene liegt exakt über der Plotfläche, sodass Strompreis, SOC und Plan-Bänder beim Bearbeiten sichtbar bleiben. „Bearbeiten“ schaltet das Ziehen frei und lässt das Diagramm ruhen (keine Tooltips); ohne den Schalter sind die Einträge nur als Balken zu sehen. Raster, Farben, Auswahl (Aktion, Leistung, „Jeden Tag“, Löschen), Überlappungsschutz und Speichern wie in beta.43.

## 0.9.170-beta.43 (2026-10-20)

- PV-Monitoring, Reiter „Tagesplan“: Die manuellen Einträge werden jetzt grafisch bearbeitet statt in einer Liste. Ein Streifen direkt unter der Zeitachse zeigt die Einträge des angezeigten Tags (Heute/Morgen) als farbige Balken in den Farben der Planaktionen. Zeitraum ziehen legt einen Eintrag an (15-Minuten-Raster), Balken anklicken wählt ihn (Aktion, Leistung bei „Netz laden“, Schalter „Jeden Tag“, Löschen), Ränder ziehen verlängert oder verkürzt, in der Mitte ziehen verschiebt. Überlappungen werden schon beim Ziehen verhindert, vergangene Viertelstunden heute sind gesperrt. Statuszeile und Fehler des EMS stehen am Eintrag, Speichern ersetzt die ganze Liste wie bisher.

## 0.9.170-beta.42 (2026-10-20)

- PV-Monitoring, Reiter „Tagesplan“: Editor für manuelle Einträge (EMS ab 0.76.0, Vertrag manualplan 1.0). Einträge anlegen, ändern und löschen: Datum oder „Jeden Tag“, von/bis, Aktion (Automatik, Netz laden mit Leistung, Akku halten). Statuszeile je Eintrag aus dem EMS, Fehler mit Pfad am Eintrag, Speichern mit der zuletzt gelesenen Revision (bei Änderung dazwischen lädt der Editor neu). Nur bei vorhandenen EMS-Funktionen; bei älterem EMS Hinweis „EMS aktualisieren“. Funktioniert im WebFront, nicht auf der eigenständigen Webseite (IPSView/Browser), weil dort nur lesende Anfragen erlaubt sind.

## 0.9.170-beta.41 (2026-10-20)

- PV-Monitoring, Reiter „Tagesplan“: Ohne Plan zeigt der Reiter den Grund aus EMS_GetDayPlan (Vertrag 1.3, ab EMS 0.75.6: zum Beispiel Preisoptimierung oder Batteriespeicher im EMS ausgeschaltet) statt des pauschalen Satzes „EMS installieren/konfigurieren“. Ältere EMS-Versionen liefern den Grund nicht, dort bleibt der bisherige Text.

## 0.9.170-beta.40 (2026-10-19)

- PV-Monitoring, Ansichten Woche/Monat/Jahr: „PV erwartet“ erscheint in der Legende nur noch, wenn die Reihe Daten hat (Einstrahlungs-Variable vorhanden oder Werte da). Vorher stand sie auch ohne Einstrahlungssensor in der Legende, obwohl sie leer blieb.
- Energiefluss-Kachel, Formular „Manuelle Datenpunkte“: Der Hinweis „Hauslast ≤ 0 trotz Erzeugung“ nennt jetzt neutral zwei mögliche Ursachen: eine fehlende (nicht gemessene) Quelle oder eine nicht passende Richtung.

## 0.9.170-beta.39 (2026-10-19)

- Energiefluss-Kachel: liest das neue Feld `houseLoadID` aus `IHUB_GetFunctions` (InverterHub-Vertrag 1.4, bisher Solis: gemessener Gesamtverbrauch aus Netz- und Backup-Last). Ist es vorhanden, zeigt die Mitte diesen gemessenen Wert statt der Bilanz Solar − Netz + Batterie. Voraussetzung: die Archivierung ist in der InverterHub-Instanz eingeschaltet.

## 0.9.170-beta.38 (2026-10-19)

- Energiefluss-Kachel: Die Mitte heißt „Haus“ (mit Haus-Symbol), sobald Solar und Netz vorhanden sind und es höchstens vier PV-Knoten gibt, auch ohne eigenen Hauslastzähler. Der Wert ist dann Solar − Netz + Batterie, also der Gesamtverbrauch, auch wenn die Last über den Backup-Ausgang eines Hybrid-Wechselrichters hängt; ein Hinweis am Knoten nennt ihn „berechnet“. „Saldo“ mit Delta-Symbol bleibt für Parks (mehr als vier PV-Knoten) und für Anlagen ohne Solar oder Netz.

## 0.9.170-beta.37 (2026-10-19)

- Energiefluss-Kachel, Formular „Manuelle Datenpunkte“: unter Solar, Netz, Batterie steht jetzt der aktuelle Wert mit Vorzeichen und wie das Dashboard ihn deutet (Einspeisung/Bezug, Laden/Entladen, nach dem Invertieren). Dazu ein Hinweis, wenn die berechnete Hauslast (Solar − Netz + Batterie) trotz Erzeugung ≤ 0 ist. Rein anzeigend, liest den gespeicherten Stand.

## 0.9.170-beta.36 (2026-10-19)

- WP-Monitor, Reiter „Zeitplan“: Schaltfläche „Plan jetzt wieder anwenden“ (mit Rückfrage) beendet Handänderungen und Störungen und sendet den geplanten Wert sofort neu; der Plan selbst bleibt unverändert. Der Kanal-Status zeigt zusätzlich „seit HH:MM“. Beides erscheint nur, wenn HeishaMon den Zeitstempel `stateSince` liefert (ab 1.39.2), sonst bleibt es verborgen.

## 0.9.170-beta.35 (2026-10-19)

- WP-Monitor: Reiter „Zeitplan“ und „Automatik“ lassen unten Platz, damit der runde Hilfe-Knopf die letzte Zeile (z. B. „Tag kopieren“) nicht mehr verdeckt.

## 0.9.170-beta.34 (2026-10-18)

- WP-Monitor: neuer Reiter „Zeitplan“ - grafischer Wochen-Editor für den HeishaMon-Zeitplan (Vertrag heatpump 1.16, nur bei HeishaMon ab 1.39.0): Mo–So × 24 Stunden im 15-Minuten-Raster, Abschnitte werden mit dem Pinsel gemalt (Finger oder Maus), je Kanal Zone 1/2 Heizen und Kühlen sowie Flüsterbetrieb, Kanal und Plan ein/aus (das Einschalten fragt nach, weil der geplante Wert sofort gesendet wird), „Tag kopieren“ auf Werktage, Wochenende oder alle Tage, Status je Kanal mit Grund, nächster Schaltzeit und Hinweis auf Platinen-Regeln. Fehler erscheinen am betroffenen Abschnitt; bei zwischenzeitlicher Änderung lädt der Reiter neu. Ohne die HeishaMon-Funktionen bleibt der Reiter verborgen.

## 0.9.170-beta.33 (2026-10-18)

- Prognose-Kachel (NRGDashboardForecast): nachgezogen von Prognoses Energiebilanz (Build 143/144): der Hinweis zur Auflösung in der Balkenansicht lässt sich ausblenden („Hinweis zur Auflösung in der Balkenansicht anzeigen“), und die Anlagenleistung (Summe der Modul-kWp aus der PV-Prognose oder ein eigener Wert im Formular „Anlagenleistung für die gestrichelte Linie“) kann als gestrichelte Linie in Balken- und Kurvenansicht gezeigt werden. Damit hat die Dashboard-Kachel den Stand von Prognose Build 147.

## 0.9.170-beta.32 (2026-10-18)

- Prognose-Kachel (NRGDashboardForecast): Steht in den Einstellungen eine nicht mehr vorhandene Quell-Instanz, ignoriert die Kachel sie wie bisher (automatische Erkennung, Zeile 🔗); neu steht der Hinweis mit der Instanznummer dabei. Gespiegelt von Prognoses Energiebilanz Build 147. Anlass: Forum.

## 0.9.170-beta.31 (2026-10-18)

- WP-Monitor, Fehler behoben: Der senkrechte Verschiebe-Regler im Reiter „Heizkurven“ speicherte nie, weil die Kachel HeishaMon als Modus „shift“ statt „heat“ übergab (die Funktion lieferte dadurch immer „false“, die Kachel meldete „nicht bestätigt“). Jetzt wird der Heizmodus durchgereicht.
- WP-Monitor: Schnelltasten **ECO / Normal / Komfort** (-5 / 0 / +5 K, bei HeishaMon ab 1.38.0 aus den Voreinstellungen der Anlage) neben dem Regler und eine Leiste **Flüsterbetrieb Aus/1/2/3** unter dem Diagramm. Die Tasten erscheinen nur im Verschiebe-Modus der Anlage, nicht im Direktmodus; der Hinweis auf Platinen-Regeln, die den Wert überschreiben können, bleibt sichtbar.

## 0.9.170-beta.30 (2026-10-18)

- PV-Monitoring: der MPP-Tracker-Vergleich nimmt die MPPT-Leistungen jetzt auch aus dem InverterHub-Vertrag (`mpptPowerIDs`), wenn die Variablen nicht `mppt1_power` usw. heißen - damit funktioniert er auch mit Solis (dort ist die Leistung je MPPT aus Spannung × Strom berechnet, kein gemessener Wert).

## 0.9.170-beta.29 (2026-10-18)

- Detailseite: „Energie heute“ und „Energie je Tag“ halten eine Leistungsvariable (W, kW) nicht mehr für einen Energiezähler, auch wenn sie im Archiv als „Zähler“ eingestellt ist (Forum: 56.900 kWh am Tag aus einer in W archivierten Variable). Wh-Zähler werden in kWh umgerechnet; die Einheit wird auch aus der Darstellung (Symcon 8+) gelesen, wenn kein Profil gesetzt ist. Ohne echten Zähler bleibt es bei der Näherung aus der Leistungsreihe.

## 0.9.170-beta.28 (2026-10-18)

- WP-Monitor „Automatik“: neuer Zustand „Preis-Sperre (Heizbetrieb pausiert)“ (eigene Farbe, nicht als normales „aus“), Karte „Strompreis (Preis-Sperre)“ mit Preis jetzt, Schwelle, Median, Sperren heute, „gesperrt seit“ und Batterie-Deckung, sowie der Schalter „Preis-Sperre“ - nur wenn HeishaMon eine Preisquelle meldet (ab HeishaMon 1.36.0). Die übrigen Preis- und Batterie-Einstellungen bleiben im HeishaMon-Formular.

## 0.9.170-beta.27 (2026-10-18)

- Prognose-Kachel: im Dunkelmodus helleres Grau für Achsen und Nebentexte (Kontrast 8,2 statt 5,8 zu 1), der Hinweis zur Balkenansicht in der Haupttextfarbe; gespiegelt von Prognoses Energiebilanz Build 146. Anlass: Forum.

## 0.9.170-beta.26 (2026-10-18)

- Prognose-Kachel (NRGDashboardForecast): neue Einstellung „Beschriftung“ (automatisch, hell, dunkel) für dunkle WebFront-Themes bei hellem Betriebssystem, gespiegelt von Prognoses Energiebilanz Build 145. Anlass: Forum.

## 0.9.170-beta.25 (2026-10-17)

- WP-Monitor „Automatik“: Räume und Luftfeuchte werden mit ihrer Quelle angezeigt (automatisch gefunden, eigene Auswahl, keine gefunden); „Kühlen erlauben“ erscheint nur, wenn eine Feuchtequelle gefunden wurde.

## 0.9.170-beta.24 (2026-10-17)

- WP-Monitor: neuer Reiter „Automatik“ für die Heizungs-Automatik von HeishaMon (Vertrag heatpump 1.15, nur mit HeishaMon ab 1.35.0): Zustand und Grund, Außen- und Raumwerte, letzte und nächste Umschaltung; einstellbar sind Ein- und Aus-Schwelle, Raum-Mindestwert, Kühlen und der Automatik-Schalter (mit Rückfrage). Grenzen und Prüfung kommen vom Modul, Fehler erscheinen je Feld, bei zwischenzeitlicher Änderung lädt der Reiter neu. Ohne die HeishaMon-Funktionen bleibt der Reiter verborgen.

## 0.9.170-beta.23 (2026-10-17)

- Netz-Detailseite: „Einspeise-Erlös dieses Jahr“, „… letzte 12 Monate“ und „Empfohlener Abschlag“ (ein Zwölftel des Erlöses der letzten 12 Monate). Neues Formularfeld „Monatlicher Abschlag“: damit zeigt die Kachel den Abgleich bis zum Vormonat und eine Hochrechnung der Jahresabrechnung („+x € mehr ausbezahlt“ oder „−x € zurückzuzahlen“). Jahres- und 12-Monats-Werte erscheinen nur bei lückenlos archiviertem Einspeise-Zähler.

## 0.9.170-beta.22 (2026-10-17)

- Netz-Detailseite: neue Zeilen „Einspeise-Erlös heute“ und „Einspeise-Erlös diesen Monat“ (eingespeiste kWh mal Einspeisevergütung; Monat aus dem Einspeise-Zähler im Archiv). Anlass: Frage im Forum.

## 0.9.170-beta.21 (2026-10-16)

- Schalter „Saison-Effekte“: Namen neutral („Saison-Effekte“, „Saison-Effekte: Geräusche“, „Geräusche an“); bestehende Instanzen werden beim Update umbenannt.

## 0.9.170-beta.20 (2026-10-16)

- Saison-Effekte: weiteres Thema.

## 0.9.170-beta.19 (2026-10-16)

- Saison-Effekte: weiteres Thema.

## 0.9.170-beta.18 (2026-10-16)

- Saison-Töne: das synthetische „Ho ho ho“ ist durch eine kurze Glockenspiel-Melodie ersetzt (kommt, wenn der Schlitten erscheint); der Boss läutet statt zu brummen.

## 0.9.170-beta.17 (2026-10-16)

- Saison-Töne: das tiefe „Ho ho ho“ war auf kleinen Lautsprechern kaum zu hören; es klingt jetzt heller (Vokalfilter), ist lauter und kommt früher.

## 0.9.170-beta.16 (2026-10-16)

- Saison-Szenen: große Dekorationen (Hügel, Bäume, Mond, Himmel) liegen jetzt als eigene Ebene hinter dem Diagramm; Knoten und Energieflüsse werden nie mehr verdeckt.

## 0.9.170-beta.15 (2026-10-16)

- Intern: Saison-Effekte als austauschbare Themen umgebaut (gemeinsame Schicht für Jagd, Boss, Ton und Bestenliste).

## 0.9.170-beta.14 (2026-10-16)

- Hinweis in „Was ist neu“ entfernt (Überraschung).

## 0.9.170-beta.13 (2026-10-16)

- Halloween-Jagd: Während einer Jagd (und der Ergebnistabelle) fängt die Szene alle Berührungen ab - Knoten, Details und Bedienelemente der Kachel reagieren dann nicht mehr; der Mauszeiger wird zum Fadenkreuz.

## 0.9.170-beta.12 (2026-10-16)

- Halloween-Jagd mit mehr Spielgefühl: Kombo (schnelle Treffer hintereinander bis ×4, mit Zeitbalken), steigende Schwierigkeit über die Minute (schnellere Fledermäuse, kürzere Pausen zwischen den Figuren, drei Extra-Fledermäuse) und ein Boss-Kürbis in den letzten 15 Sekunden (5 Treffer, Lebensbalken, 200 Punkte).
- Mehr Atmosphäre: Regen mit wechselnder Stärke, Gewitterwolken, die beim Blitz aufleuchten, flackerndes Licht mit kurzem Stromausfall; mit Ton zusätzlich leises Regenrauschen, Kettenrasseln und Schritte.
- Neuer Schalter „Saison-Effekte: Hintergrund“: Dunkel mit den Effekten (Standard) / Immer Standard / Immer dunkel (Nachthimmel mit Sternen, auch ohne Effekte).

## 0.9.170-beta.11 (2026-10-16)

- Kachel: eine Nachricht, die kein gültiges JSON ist, löste einen unbehandelten Fehler in der Konsole aus; sie wird jetzt ignoriert und der Anfang des Textes als Warnung protokolliert.

## 0.9.170-beta.10 (2026-10-16)

- Halloween: Fehlerbehebung - beim Einbau der Jagd ging die Vampir-Zeichenfunktion verloren; sobald der Vampir erschien, brach die Szene ab (Nebel, Figuren, Countdown und Tabelle fehlten). Außerdem fängt die Szene Zeichenfehler jetzt ab, statt stehenzubleiben.

## 0.9.170-beta.9 (2026-10-16)

- Halloween-Jagd dauert jetzt 1 Minute. Am Ende steht eine Bestenliste (Top 8 mit Datum, eigener Platz markiert) bis zum Antippen; darüber hinaus zeigt die Kachel dauerhaft „Letzte Runde / Rekord“. Die Liste wird im Browser gespeichert.

## 0.9.170-beta.8 (2026-10-16)

- Halloween-Jagd: Alle Figuren (Fledermäuse, Spinne, Geist, Krähe, Vampir, Kürbis, Augenpaare) sind antippbar und bringen Punkte (5 bis 60). Die erste getroffene Figur startet eine Jagd von 15 Sekunden mit sichtbarem Countdown und Punktestand; am Ende erscheinen Ergebnis und Rekord (im Browser gemerkt).

## 0.9.170-beta.7 (2026-10-16)

- Halloween: der wabernde Nebel hat keine Streifenstruktur mehr; zwei weiche, gegenläufige Schwaden je Schicht.

## 0.9.170-beta.6 (2026-10-16)

- Halloween: ab und zu steigt ein Vampir aus einem Grab, breitet den Umhang aus und versinkt wieder; der Geist hat keine Stangenarme mehr.

## 0.9.170-beta.5 (2026-10-16)

- Halloween: Klick auf eine Fledermaus traf auf hochauflösenden Bildschirmen daneben (Pixeldichte nicht umgerechnet); behoben, Treffbereich etwas größer.

## 0.9.170-beta.4 (2026-10-16)

- Halloween-Effekte: jetzt als gezeichnete Szene (Mond mit Kratern, Sterne, Baum, wabernder Nebel, gelenkige Fledermäuse); bei aktivem Modus wird der Hintergrund dunkel. Der Kürbis wandert gelegentlich durchs Bild, verwandelt sich in ein Monster mit Brüllen und stürzt auf den Betrachter zu. Ein Klick auf eine Fledermaus lässt sie abstürzen.

## 0.9.170-beta.3 (2026-10-16)

- Halloween noch dichter: detailliertere Fledermäuse (Flügel mit Fingerknochen, Reißzähne), glänzende Spinne mit zweigliedrigen Beinen, zerfaserter Geist, kahler Baum mit Krähe, Grabsteine im Nebel, fallende Blätter, aufsteigende Funken am Kürbis.

## 0.9.170-beta.2 (2026-10-16)

- Halloween gruseliger: Fledermäuse mit schlagenden Flügeln und roten Augen (eine große stößt zu), Spinne mit Sanduhr-Zeichnung und ruckartigem Abseilen, Geist mit hohlen Augen, Mond mit Kratern, Spinnweben, Augenpaare im Dunkeln, Blitz, Randabdunklung. Ton: Hinweis "Ton: antippen" bis entsperrt, sofortige Hörprobe, Takt 14 bis 40 s, lauter, dazu Glockenschlag und Grollen nach Blitz.

## 0.9.170-beta.1 (2026-10-16)

- Neu: Halloween-Effekte (24.10. bis 01.11. automatisch): Fledermäuse, Spinne, Geist, Mond, Nebel, flackernder Kürbis; Doppelpfeil "Saison-Effekte" (automatisch/aus/immer an) und "Gruselgeräusche" (synthetisch, standardmäßig aus). Bewegung reduzieren im Betriebssystem stoppt die Animationen.

## 0.9.169-beta.31 (2026-10-16)

- Energiefluss: bei wenigen Geräten (z. B. 9 in einer Ebene) ist die Mittelpille jetzt kleiner und die Knoten etwas weniger groß, damit zwischen Pille und Knoten Platz für die Fluss-Pfeile bleibt (vorher nur 26 statt wie bei 12 Geräten etwa 77 Einheiten). Die Knoten behalten ihren Platz, nur die Pille schrumpft. Nicht bei (fast) quadratischer Kachel.

## 0.9.169-beta.30 (2026-10-14)

- Prognose-Kachel: Statuszeile über den Ist-Feldern im Formular (archiviert, Linie an/aus, Messwerte heute, defektes Aggregat), gespiegelt von Prognoses Energiebilanz Build 141.

## 0.9.169-beta.29 (2026-10-14)

- Prognose-Kachel (NRGDashboardForecast), gespiegelt von Prognoses Energiebilanz: Darstellung "Balken je Zeitscheibe" (Build 142) und gemessene Linie bei defektem Stunden-Aggregat aus Rohwerten (Build 141).

## 0.9.169-beta.28 (2026-10-12)

- Store-Review-Punkt 15: IPS_LogMessage durch $this->LogMessage ersetzt (Wallbox-Steuerbefehl), Prüfung im Workflow ergänzt.

## 0.9.169-beta.27 (2026-10-12)

- PVMonitor Tagesplan: Netzampel auch für die schon vergangenen Stunden von heute (vorher nur ab "jetzt"); gemerkter Ampel-Verlauf wird zusammengeführt statt ersetzt.

## 0.9.169-beta.26 (2026-10-12)

- PVMonitor Tagesplan-Rückblick: Netzampel auch für vergangene Tage - bis ca. 4 Tage direkt aus der StromGedacht-API, ältere Tage aus einem gemerkten Verlauf (füllt sich ab jetzt, 16 Tage).

## 0.9.169-beta.25 (2026-10-12)

- PVMonitor Tagesplan: Rückblick der letzten 14 Tage (nur Ist), aus den Archiven rekonstruiert - Betriebsart (EMS_Mode), Strompreis (EMS_GetPurchasePriceHistory), Batterie-SOC, PV und Last. Neu: Knopf Gestern, Pfeil zurück bis 14 Tage.

## 0.9.169-beta.24 (2026-10-11)

- Prognose-Kachel: Legende "PV (Soll)" / "Verbrauch (Soll)" und "Ist jetzt", sobald es ein Ist-Gegenstück gibt (gespiegelt von Prognoses Energiebilanz, Build 133).

## 0.9.169-beta.23 (2026-10-10)

- Prognose-Kachel (NRGDashboardForecast): gemessene Linien mit eigenem Legendeneintrag und optional eigener Farbe (Forum Ghostraider), gespiegelt von Prognoses Energiebilanz.

## 0.9.169-beta.22 (2026-10-10)

- PVMonitor Tagesplan: der geladene EMS-Plan wurde in einer länger offenen Seite nie erneuert (nach Mitternacht Plan-SOC von gestern statt Ist-Wert im Tooltip). Neuer Kalendertag verwirft den Cache, sonst Nachladen nach 5 Minuten (Fund aus der EMS-Sitzung).

## 0.9.169-beta.21 (2026-10-08)

- Kachel räumt sich nicht mehr leer, wenn einzelne Nachrichten ohne Geräte ankommen (erst die dritte leere in Folge zählt). Fund aus IPSView-Videos von hbraun.

## 0.9.169-beta.20 (2026-10-07)

- Einführungs-Tour: die Bestätigung "Verstanden, nicht mehr zeigen" wird zusätzlich im Browser gemerkt (localStorage), damit die Tour in IPSView-WebViews nicht bei jedem Laden wiederkommt (Forum hbraun). Der Knopf "Einführungs-Tour erneut anzeigen" zeigt sie weiterhin.

## 0.9.169-beta.19 (2026-10-06)

- Leere Kachel: verständlicher Hinweistext statt "NRGDASH_Discover() ausführen" (Forum hbraun).

## 0.9.169-beta.18 (2026-10-06)

- Fix Wallbox-Steuerung (Boost, Freigabe, Stromlimit): liegt die Steuervariable in einer Kategorie unter der Instanz (ChargerHub), wird jetzt die zugehörige Instanz gefunden statt der Kategorie (Meldung "Instanz #… existiert nicht", Fund von Martin; Hinweis aus der ChargerHub-Sitzung).

## 0.9.169-beta.17 (2026-10-06)

- PVMonitor: Monats-Spitzenwert (gelbe Linie, Strompreis-Reiter) zeigte bei kurzen Rohwert-Ausreißern einen zu niedrigen Wert. Jetzt werden die Tage nach Rohwert-Obergrenze absteigend geprüft, bis kein Tag den besten 15-Minuten-Durchschnitt mehr übertreffen kann (Fund von Stefan im Forum).

## 0.9.169-beta.16 (2026-10-06)

- Flamme: feiner Farbverlauf aus 10 halbdurchsichtigen Schichten (dunkelrot über orange und gelb zu weißgelbem Kern), keine sichtbaren Stufen mehr.

## 0.9.169-beta.15 (2026-10-06)

- Abbrennen: realistischere Flamme (weiche, wandernde Zungen mit Verlauf zur durchsichtigen Spitze, gerundete Kontur, aufsteigende Funken).

## 0.9.169-beta.14 (2026-10-06)

- Abbrennen: Blitzbögen und Aura brennen mit ab (blieben vorher stehen); Asche nur noch ein feiner, körniger Film statt eines Häufchens.

## 0.9.169-beta.13 (2026-10-06)

- Abbrennen realistischer: eine zusammenhängende Flamme (vier Schichten, rot bis weißgelber Kern) statt vieler Zungen; Asche als flache Schicht über die volle Knoten-/Pillenbreite.

## 0.9.169-beta.12 (2026-10-06)

- Häufchen-Animation neu: der Knoten brennt von unten nach oben ab (glühende Kante, Flammen, Rauch), ein Aschehäufchen bleibt kurz übrig, dann kehrt der Knoten zurück.

## 0.9.169-beta.11 (2026-10-06)

- Kamerablende: alle 7 Lamellen gleich aufgebaut (eigener Verlauf, Kanten in eigener Ebene). Erfolgs-Animation kann den Ebenenwechsel nie mehr verhindern (Fehler werden abgefangen).

## 0.9.169-beta.10 (2026-10-06)

- Kamerablende: Lamellen nach außen unbegrenzt, damit vor dem Schließen keine Lücke zwischen den Rechtecken bleibt.

## 0.9.169-beta.9 (2026-10-06)

- Fix: Instanz startete nach dem Animations-Umbau nicht (Warnung beim Löschen des alten Profileintrags 5).

## 0.9.169-beta.8 (2026-10-06)

- Portal-Iris als echte Kamerablende: 7 Lamellen mit geraden Kanten bilden eine regelmäßige Öffnung, die sich schließt (leicht verdreht) und wieder öffnet; im Knotenrand geclippt.

## 0.9.169-beta.7 (2026-10-06)

- Animationen neu sortiert: Ebenenwechsel = Kopfnicken, Abfluss, Funkenschauer, Portal-Iris; keine Ebene möglich = Kopfschütteln, Kreiswellen, Schwindel-Sternchen, Häufchen (Kreiswellen wanderten in die zweite Liste). Gespeicherte Auswahl wird migriert (alte Kreiswellen beim Ebenenwechsel -> Funkenschauer).

## 0.9.169-beta.6 (2026-10-06)

- Abfluss: kein anschließender Knotenflug mehr (zweite Animation entfällt), Strudelringe enden mit dem Knoten.

## 0.9.169-beta.5 (2026-10-06)

- Neu: Ebenenwechsel-Animation „Abfluss“ (Knoten dreht sich schrumpfend zur Mitte, Strudelringe). „Zufällig' jetzt Wert 5, migriert.

## 0.9.169-beta.4 (2026-10-06)

- Kreiswellen: langsamere Abfolge (3 Wellen), dicker, weich auslaufende Ränder.

## 0.9.169-beta.3 (2026-10-05)

- Kreiswellen: Kopien des Knoten-Randrings (gleiche Farbe, Stärke, Form), nur außerhalb des Knotens sichtbar.

## 0.9.169-beta.2 (2026-10-05)

- Kreiswellen-Animation neu: 4 dünne blaue Ringe mit konstanter Strichstärke laufen versetzt vom Mittelpunkt nach außen (Stein-im-See-Optik).

## 0.9.169-beta.1 (2026-10-05)

- Neu: Ebenenwechsel-Animation „Kopfnicken“ (wie Kopfschütteln, Drehung um die waagerechte Achse). „Zufällig“ wanderte von Wert 3 auf 4; gespeicherte Werte werden migriert.

## 0.9.168-beta.1 (2026-10-05)

- Tile: Die Liste „Automatisch gefundene Geräte“ im Konfigurationsformular aktualisiert sich jetzt nach „Geräte jetzt suchen“ sofort. Bisher änderte sich nur die Zeile „9 Geräte gefunden“, die Liste darunter zeigte den alten Stand (7 Zeilen), bis man das Formular neu öffnete (Forum Mstaudi, auf dem Screenshot sichtbar). Die Zeilen werden jetzt in einer eigenen Funktion berechnet und beim Suchen per UpdateFormField in die offene Liste geschrieben.

## 0.9.167-beta.1 (2026-10-05)

- Tile: Bezeichnungen von Geräten erscheinen ohne das Modul-Präfix: ein Knoten hieß „NRG-Stack MeterHub Klimagerät“ statt „Klimagerät“ (Forum Mstaudi). Ein führendes „NRG-Stack <Modul> “ wird bei Geräte-Bezeichnungen (Knoten, aufgeschachtelte Mitglieder, Titel der Detailseite) weggelassen, sofern dahinter noch ein Name steht; ein reiner Modulname bleibt unverändert.
- Tile: Meldet das Partnermodul beim Schreiben (Ladefreigabe/Stromlimit) etwas Unerwartetes (meist eine PHP-Meldung), steht dessen Text jetzt in der Fehlermeldung der Detailseite statt nur „siehe IPS-Systemlog“. Anlass: eine CHARX meldete bei Freigabe und Stromlimit „Aktion am Partnermodul fehlgeschlagen: Unerwartete Antwort vom Partnermodul“, ohne dass man die Ursache sah.
- Tile: Der „Volle Leistung“-Knopf (Boost) erscheint nur, wenn das gemeldete Stromlimit nicht über dem gemeldeten Maximum liegt. Bei einer CHARX stand das Limit auf 75 A (469 %) bei einem Maximum von 16 A; der Knopf hätte das Limit dort abgesenkt statt angehoben.

## 0.9.166-beta.1 (2026-10-05)

- Tile: Das Kopfschütteln des blockierten Knotens dreht weiter (bis ±42° statt ±32°) und ist deutlich langsamer und ruhiger (1,8 s statt 0,9 s): drei ruhige Hin-und-Her-Bewegungen mit weichen Umkehrpunkten (−42°, +42°, −38°, +30°, dann ausklingend), wie ein menschliches Verneinen. Ein Durchgang von links nach rechts dauert jetzt 0,36 s statt vorher 0,12 s. Die Perspektive ist weiter weg (520 px statt 320 px), damit die nahe Seite beim Drehen nicht zu groß über den Knoten wächst. Die Anzeigedauer im Skript (rote Randfarbe, Rücksetzen) ist auf die neue Länge angepasst. Gemessen: Mittelpunkt bleibt fest; am Bild geprüft, kein Überlappen mit Nachbarknoten.

## 0.9.165-beta.1 (2026-10-05)

- Tile: Das Kopfschütteln eines blockierten Knotens (Klick auf einen Knoten ohne Ebene dahinter) dreht den Knoten jetzt wirklich um seine eigene senkrechte Mittelachse nach links und rechts, mehrmals und ausklingend. Bisher war es keine Drehung: bei SVG-Elementen bezieht sich `transform-origin: center` ohne `transform-box: fill-box` auf die Mitte der viewBox, der Knoten schwang deshalb um einen weit entfernten Punkt (gemessen: Mittelpunkt wanderte zwischen x=205 und x=399 und zwischen y=50 und y=241, Breite 127 bis 267 px). Jetzt bleibt der Mittelpunkt fest, nur die Breite pendelt, in der Matrix steht eine echte `rotateY`-Drehung mit Perspektive. Ausschläge zugleich etwas größer (±32°/30° statt ±22°/20°), damit die Drehung gut erkennbar ist. Gilt für Knoten und Mittelpille.

## 0.9.164-beta.1 (2026-10-05)

- Tile: Die Quoten-Münze zeigt beim Klick auf einen Knoten (Wechsel in die nächste Ebene) keinen Größensprung mehr. Ursache war der Fix aus 0.9.163: `enterLevel()` rechnet das Layout der nächsten Ebene schon vorab (für das Ziel der Animation), dadurch änderte sich der Knotenradius mitten in der Animation und die noch sichtbare Münze folgte ihm. Jetzt blendet die Münze beim Klick weich aus und ihre Größe wird eingefroren, bis sie auf der obersten Ebene wieder erscheint (dort mit der richtigen Größe und weichem Einblenden). Nachgestellt im Hochformat (Radius 56 → 53,8 während des Wechsels): die Münze bleibt über den ganzen Wechsel bei 98 px, ist danach unsichtbar und beim Zurückgehen sofort wieder in der richtigen Größe da.

## 0.9.163-beta.1 (2026-10-05)

- Tile: Die Quoten-Münze ändert beim Ebenenwechsel und beim Wiedereinblenden nicht mehr sichtbar ihre Größe. Ursache: Ihre Pixelgröße wurde in `updateViewBox()` aus dem Knotenradius `DESIGN_R` berechnet, der aber erst danach im Layout neu gesetzt wird (er hängt von der Knotenzahl der Ebene ab). Die Münze zeigte deshalb kurz die Größe der vorherigen Ebene und sprang erst mit dem nächsten Datenabruf. Jetzt wird die Größe in einer eigenen Funktion `sizeQuotaCoin()` direkt nach jeder Layout-Berechnung neu gesetzt. Am alten Stand reproduziert (Hochformat-Kachel, 2 gegen 9 Geräte: Münze 3,8 px zu groß bzw. zu klein), am neuen Stand ist die Abweichung 0, auch unmittelbar nach der Rückkehr aus einer tieferen Ebene.

## 0.9.162-beta.1 (2026-10-05)

- Tile: Die Quoten-Münze (Autarkie/Eigenverbrauch) erscheint nur noch auf der obersten Ebene des Energieflusses. In einer tieferen Ebene (Sammelzähler aufgeschachtelt, z. B. „Ladestation“) ist sie ausgeblendet, ein offenes Quoten-Panel wird mit geschlossen, und beim Zurückgehen ist sie wieder da. Die Quoten gelten für das ganze Haus, nicht für einen Sammelzähler. Getestet: Ebene 1 sichtbar, tiefere Ebene unsichtbar (auch bei neu eintreffenden Daten), zurück sichtbar.

## 0.9.161-beta.1 (2026-10-05)

- Tile: Die Ladesitzungs-Übersicht auf der Wallbox-Detailseite nutzt jetzt die echten Stecker-Zeiten und die Ladezeit aus dem ChargerHub-Vertrag 1.7 (`pluggedInAtID`, `pluggedOutAtID`, `chargeTimeSecID`, `connectionTimeSecID`): „Angeschlossen um“, „Abgesteckt um“ („noch angesteckt“, solange das Fahrzeug steckt) und die Ladezeit der Wallbox (CHARX/DaheimLader) wie in Mstaudis Wunsch. Fehlen die Felder (älterer Vertrag, andere Anbieter, Option „Stecker-Zeiten“ in ChargerHub aus), bleibt es bei den aus der Ladeleistung abgeleiteten Zeiten. Ein Zeitstempel 0/1970 („noch nie gewechselt“) gilt als unbekannt und erscheint als „–“. Die vier Felder stehen nicht mehr doppelt in „Aktuelle Werte“. Getestet: Oberfläche an fünf Fällen (Martins Konstellation, noch angesteckt, unbekannt, älterer Vertrag, nur Ladezeit), die PHP-Auswertung gegen nachgebaute Variablen (sechs Fälle); mit echten ChargerHub-Daten noch nicht gesehen.

## 0.9.160-beta.1 (2026-10-05)

- Tile: Der „Volle Leistung“-Knopf (Boost) auf der Wallbox-Detailseite erscheint nur noch, wenn das Gerät ein Stromlimit anbietet. Bei einer Wallbox, die nur eine Ladefreigabe kennt (z. B. OCPP-Ladepunkt ohne Stromlimit), hätte er nur die Freigabe geschaltet und „Volle Leistung“ versprochen. Dort steht weiterhin die normale Ladefreigabe-Checkbox. Gefunden am Screenshot von Dietmars WB 2.

## 0.9.159-beta.1 (2026-10-05)

- Tile: Die Detailseite jeder Wallbox zeigt oben eine einfache Übersicht der aktuellen bzw. letzten Ladesitzung: Status, Ladebeginn, Ladeende, Ladezeit, geladene Energie, Kosten und aktuelle Ladeleistung. Dazu ein „Volle Leistung“-Knopf (Boost), der die Ladefreigabe einschaltet und das Stromlimit auf das Maximum setzt (nur wo das Gerät beides anbietet, mit denselben Sperren wie die Schalter darunter). Anlass: Forum (Mstaudi, ChargerHub-Thread): ein einfacher Nutzer wünscht sich Infos zur aktuellen Sitzung wie an der Anzeige einer Wallbox. Die Zeiten sind aus der Ladeleistung abgeleitet (Pausen bis 30 Minuten gehören zur Sitzung), nicht aus dem Steckerstatus. Getestet an einer nachgestellten Sitzung: laufend, letzte Sitzung, keine Ladung, Gerät ohne Wallbox-Funktion, Boost-Aufrufe (Freigabe + Limit, nur Limit, schon aktiv).

## 0.9.158-beta.1 (2026-10-04)

- HeatSchema: Frischwasserstation bei zwei Heizkreisen ohne Überschneidung. Mit zweitem Heizkreis laufen dessen senkrechte Leitungen rechts am Gehäuse vorbei und kreuzten den Warmwasser-Stummel samt Beschriftung "→ Warm / Wasser" (Forum cbeham, Vaillant mit zwei Heizkreisen; reproduziert und ausgemessen: Leitungen bei x=620 und x=645 durch das Label bei x=611 bis 651). Jetzt liegen in diesem Fall beide Stummel links (Kaltwasser oben, Warmwasser unten), und die Beschriftung "Frischwasserstation" sitzt 12 px weiter links, damit sie nicht mehr an der Rücklauf-Leitung von Heizkreis 2 klebt (vorher 0,5 px Abstand, jetzt 12,5 px). Mit einem Heizkreis bleibt alles unverändert, nachgemessen.

## 0.9.157-beta.1 (2026-10-04)

- HeatSchema: Das Anlagenschema wird jetzt auch gezeichnet, wenn die Wärmepumpe nur die Vorlauftemperatur eines Heizkreises liefert. Bisher verlangte das Dashboard dafür Pumpendurchfluss, Pumpendrehzahl oder Vor-/Rücklauf des Hauptkreises, sonst erschien nur die Karte "Keine Anlagenschema-Daten ... nur Basiswerte". Anlass: Forum (froema, Vaillant VRC720 mit einem Heizkreis ohne Puffer): Vaillants Antwort enthält dort kein `system_flow_temperature`, WPHub liefert daher nur `z1WaterTempID` (Heizkreis-1-Vorlauf), und das Schema blieb leer. Am Test mit genau diesen Daten gezeichnet (Standby, Warmwasser, Heizkreis-Vorlauf). Auswirkung auf andere Quellen: jede Wärmepumpe, die Heizkreis-Vorlauf meldet, bekommt jetzt das Schema statt der Basiskarte.

## 0.9.156-beta.1 (2026-10-03)

- Tile: Die EMS-Entscheidungsanzeige beschriftet die Quelle jetzt lesbar ("Quelle: Smart Charging", "Tagesplan", "StromGedacht", "Netzbetreiber" ...) statt mit dem rohen Kennwort ("smartcharging"). Anlass: EMS 0.70.0 meldet neu die Quelle `smartcharging`, solange eine Wallbox im Smart-Charging-Modus (Tibber hat die Hoheit) lädt und das EMS die Batterie schont. Unbekannte künftige Quellen erscheinen weiterhin unverändert, es gibt also keinen Fehlerfall. Nur Beschriftung, keine Logikänderung.

## 0.9.155-beta.1 (2026-10-01)

- HeatSchema: Fix für dauerhaft falsch angezeigten "Standby" ohne Pumpen-/Verdichter-Animation bei WPHub-Quellen (Panasonic UND Vaillant via WPHub). Ursache: `running` wurde ausschließlich aus der gemessenen Verdichterfrequenz (`compressorFreq`) abgeleitet, die WPHub für keinen der beiden Hersteller liefert (kein Hz-Feld in deren Cloud-APIs) - das Schema zeigte dadurch immer Standby, selbst wenn die Anlage tatsächlich heizte. Fallback jetzt auf den herstellerneutralen Verbund-Enum `operatingModeNorm`, wenn der tatsächlich etwas über den Betriebszustand aussagt. Gefunden über cbeham im Forum ("Aber ich dachte es gibt eine Animation wenn die Heizung läuft?"), dessen Vaillant-Heizkreise laut Rohdaten `HEATING_ACTIVE` meldeten, das Schema aber trotzdem Standby zeigte.

## 0.9.154-beta.1 (2026-09-29)

- HeatSchema: vier weitere Feinheiten an der Frischwasserstation. "Puffer XXX l" steht jetzt mittig zwischen Temperatur-Chip und Puffer-Oberkante statt am Tankrand zu kleben. Die rechte (Rücklauf-)Leitung beginnt jetzt oben am Puffer statt unten - führt außen an der rechten Pufferwand vorbei, dicht an der Sekundärkreis-Chip-Anzeige entlang, ohne sie zu berühren. "Kalt/Wasser" ist jetzt linksbündig und beginnt am äußeren Leitungsstummel, "Warm/Wasser" rechtsbündig und schließt am äußeren Leitungsstummel ab (vorher jeweils umgekehrt, am Gehäuse orientiert).
- Lokal geprüft: 100 l / 300 l / 1500 l - Beschriftung mittig, Leitung mit knappem, aber sauberem Abstand zum Chip, Textausrichtung wie gewünscht; Klassisch/Kombispeicher unverändert.

## 0.9.153-beta.1 (2026-09-29)

- HeatSchema: weitere Feinheiten an der Frischwasserstation. Mehr Abstand zwischen Temperatur-Chip und "Puffer XXX l"-Beschriftung über dem Puffer (Dietmar: "sollte mehr Platz sein"). Die Kaltwasser-/Warmwasser-Stutzen sind länger (weiter links/rechts vom Gehäuse) und die Beschriftung steht jetzt zweizeilig ("Kalt"/"Wasser →" bzw. "→ Warm"/"Wasser") statt in einem langen Wort.
- Lokal geprüft: 100 l / 1500 l - mehr Luft zwischen Chip und Beschriftung, zweizeilige Sekundär-Labels ohne Überlappung; Klassisch/Kombispeicher unverändert.

## 0.9.152-beta.1 (2026-09-29)

- HeatSchema: die Ausweich-Leitungsführung um die "Puffer XXX l"-Beschriftung herum (0.9.151-beta.1) durch Dietmars viel einfacheren Vorschlag ersetzt: die Beschriftung steht bei Frischwasserstation jetzt OBEN zwischen Puffer und Temperatur-Chip statt unten - die beiden Anschlussleitungen zur Frischwasserstation laufen dadurch wieder ganz gerade, ohne Ausweichbogen.
- Lokal geprüft: 100 l / 300 l / 1500 l - Beschriftung sitzt lesbar zwischen Chip und Puffer-Oberkante, Leitungen gerade, keine Überlappungen; Klassisch/Kombispeicher unverändert (Beschriftung bleibt dort unten).

## 0.9.151-beta.1 (2026-09-29)

- HeatSchema: drei Feinheiten an der Frischwasserstation-Darstellung nach Dietmars Live-Screenshot behoben. (1) Die beiden geraden Anschlussleitungen liefen direkt durch die "Puffer XXX l"-Beschriftung unter dem Tank - weichen jetzt in genau diesem Höhenband seitlich aus. (2) Kaltwasser-/Warmwasser-Anschluss saß nahe der unteren, abgerundeten Gehäuseecke und "schnitt" dadurch sichtbar die Kante - sitzt jetzt auf halber Gehäusehöhe, wo die Leitung sauber senkrecht auf die gerade Seitenwand trifft. (3) Die Beschriftung "Frischwasserstation" steht jetzt unter dem Gehäuse statt darüber, analog zum "Puffer XXX l"-Tag unter dem Puffer selbst.
- Lokal geprüft: 100 l / 300 l / 1500 l mit vollständigem Payload - keine Überlappungen mehr an allen drei Stellen.

## 0.9.150-beta.1 (2026-09-29)

- HeatSchema: Frischwasserstation zieht jetzt unterhalb des Pufferspeichers um, statt seitlich neben dem Innengerät zu hängen (Dietmar am eigenen Live-Screenshot: die erste Platzierung überdeckte die Pumpen-Kennzahlen-Zeile des Innengeräts, weil das im Test-Payload gefehlt hatte - live mit echten Werten kam die Kollision zum Vorschein; zusätzlich "Leitungsführung am Pufferspeicher ist auch nicht gerade toll"). Die beiden Anschlussleitungen (Puffervorlauf/-rücklauf) verlaufen jetzt als einfache, kurze Geraden direkt vom Pufferboden zum darunter stehenden Bauteil - keine Umwege mehr um das Innengerät herum. Der dafür nötige Platz wird über den bestehenden Höhen-Deckelungsmechanismus des Puffers reserviert (pufBottomMax), sonst hätte der Puffer bei fehlendem WW-Tank selbst bis dorthin wachsen können.
- Lokal geprüft: 100 l / 300 l / 1500 l Puffergrößen mit vollständigem Payload (inkl. Pumpen-Drehzahl-Zeile, die die ursprüngliche Kollision ausgelöst hatte) - keine Überlappung mehr, unabhängig von der Zeilenzahl des Innengeräts.

## 0.9.149-beta.1 (2026-09-29)

- HeatSchema: Frischwasserstation (0.9.147-beta.1) bildete den Aufbau bisher nur als einzelnen Pfeil-Stutzen am Puffer ab - Dietmar hat ein Referenzbild geschickt ("So sieht ein Pufferspeicher mit Frischwasserstation aus"): ein Plattenwärmetauscher hängt als eigenes Bauteil AUSSEN am Puffer, mit zwei eigenen Anschlüssen (Puffervorlauf rein, Pufferrücklauf zurück) sowie einer eigenständigen Sekundärseite (Kaltwasser rein, Warmwasser raus). Jetzt als eigenes Gehäuse neben dem Puffer gezeichnet (gleicher Stil wie Außen-/Innengerät), mit Kupfer-Symbol für die Platten, zwei Anschlussleitungen zum Puffer und den beiden Sekundär-Stutzen.
- Lokal geprüft: 100 l/300 l/1500 l Puffergrößen (Anschlusspunkte skalieren korrekt mit der Puffer-Höhe statt fester Pixelwerte) - dabei eine echte Kollision gefunden und behoben: die erste Leitungsführung lief waagrecht mitten durch das Innengerät-Gehäuse und dessen Pumpen-Kennzahlen-Zeile, jetzt führt die Leitung erst senkrecht am Puffer entlang bis klar unterhalb beider, dann erst waagrecht zum neuen Bauteil.

## 0.9.148-beta.1 (2026-09-29)

- Tile: Quoten-Detailpanel zeigt die Batterie-Spalte (Laden/Entladen) jetzt nur noch, wenn die Anlage tatsächlich eine Batterie hat - bei einer Anlage ohne Speicher (z. B. Solarpark) stand dort bisher in jeder Zeile nur "Laden: –"/"Entladen: –" (Dietmar am eigenen Screenshot: "Wenn es keine Batterien gibt, dann sollte im Quoten Detail auch keine Batterie ausgewiesen werden"). Erkennung anhand der tatsächlichen Geräteerkennung (mindestens ein battery-Knoten), nicht anhand der Quoten-Werte selbst, die je Zeitraum asynchron nachladen und dabei kurzzeitig noch leer wären.
- Lokal geprüft: Payload ohne Batterie-Gerät - Spalte samt Kopfzeile vollständig ausgeblendet; Payload mit Batterie-Gerät - unverändert wie zuvor sichtbar.

## 0.9.147-beta.1 (2026-09-29)

- HeatSchema: dritte Speicherart "Frischwasserstation" hinter dem Doppelpfeil (Forum-Wunsch cbeham: "Eine Option 'Frischwasserstation' beim Puffer wäre noch Cool!"). Anders als der Kombispeicher (EIN Tank ersetzt Puffer+WW-Tank vollständig) bleibt der Puffer dabei ein ganz normaler, klassischer Puffer - nur ein externes Frischwassermodul bereitet Warmwasser im Durchlauf statt in einem eigenen Tank (üblicher Legionellen-/Hygienevorteil). Keine neuen Datenpunkte nötig, der bestehende Puffer-Temperatursensor reicht; WW-Tank-Einstellungen werden bei dieser Speicherart automatisch ausgeblendet (analog Kombispeicher/Monoblock).
- Lokal geprüft: alle drei Speicherarten (Klassisch, Kombispeicher, Frischwasserstation) im Test-Harness gerendert - kein Bruch der bestehenden zwei Varianten, neuer dritter Abgang/Beschriftung an der Frischwasserstation liegt oberhalb des bestehenden Puffer-Temperatur-Chips ohne Überlappung.

## 0.9.146-beta.1 (2026-09-28)

- Tile: die "gleich Wert"/"ungleich Wert"-Bedingung für "Verbunden-Variable" (Wallbox-Fahrzeug-Zuordnung, "Weitere Verbraucher"-Steckererkennung) verglich immer nur den rohen Zahlenwert der Variable - bei einer Integer-Variable mit Profil-Assoziationen (z. B. Wallbox-Status 0/1/2 mit Anzeigetext "Getrennt"/"Verbunden"/"Lädt") sieht man in der Konsole aber nur den Anzeigetext und trägt genau den ins Vergleichswert-Feld ein. Der Vergleich schlug dadurch immer fehl, egal wie korrekt konfiguriert (Forum-Fund sirkentucky: Fahrzeug-Ladestand an der Wallbox blieb trotz vollständig ausgefülltem Formular leer). Vergleicht jetzt zusätzlich über die Profil-Assoziation zurück (Anzeigetext → zugehöriger Rohwert), falls der direkte Rohwert-Vergleich fehlschlägt. Betrifft die Fahrzeug-Zuordnung UND die "eingesteckt"-Erkennung bei "Weitere Verbraucher".
- Lokal geprüft: Code-Review + Nachbau der Vergleichslogik (Integer-Wert 1 mit Profil-Assoziation "1"→"Verbunden", Vergleichswert-Feld "Verbunden" eingetragen) - Bedingung greift jetzt korrekt; reiner Rohwert-Vergleich (z. B. numerisch oder Bool) bleibt unverändert funktionsfähig.

## 0.9.145-beta.1 (2026-09-27)

- Tile: "Weitere Verbraucher" (frei gewählte Leistungs-Variable, z. B. für eine Wallbox ohne Hub-Modul) wurden bei einer Kilowatt-Variable fälschlich als Watt angezeigt - ein 7,4-kW-Wert erschien als "7,4 W" statt "7.400 W" (Forum-Fund somm: "kommt die Leistung in kW (Wallbox)"). Neue Spalte "Einheit" (Watt/Kilowatt, Vorgabe Watt = bisheriges Verhalten) in der Verbraucherliste - bei Kilowatt wird der gelesene Wert mit 1000 multipliziert, konsistent am Haupt-Leistungswert, am Gestern-Vergleichsring und am Tagesspitzenwert-Marker der Speiche. Nur "Weitere Verbraucher" betroffen; alle Hub-Vertragsquellen (MeterHub, ChargerHub, OCPPHub, ...) liefern ohnehin immer Watt und sind unverändert.

## 0.9.144-beta.1 (2026-09-27)

- Tile: das neue EMS-Detailpanel (siehe 0.9.143-beta.1) wurde von den beiden Hilfs-Buttons ("?"-Tour-Neustart, "⠿"-Anordnen) verdeckt, die bewusst auf sehr hohem z-index liegen, damit sie immer klickbar bleiben - das Panel sass genau in deren Zeile (Dietmar am eigenen Screenshot: "Das Fragezeichen und der andere Button ueberdecken das EMS Panel"). z-index des Panels jetzt ueber dem der beiden Buttons, hat beim Oeffnen also Vorrang.
- Lokal geprueft: 390×844 - Panel liegt vollstaendig sichtbar ueber beiden Buttons, "Quelle: ..."-Zeile nicht mehr verdeckt.

## 0.9.143-beta.1 (2026-09-27)

- Tile: EMS-Begruendungszeile unten in der Kachel wurde auf schmalen/Hochformat-Kacheln sehr frueh abgeschnitten (feste Randabstaende left:200px/right:80px liessen dort kaum noch Platz, Dietmar am eigenen Screenshot: "wird beim Hochformat sehr frueh abgeschnitten ... etwas bauen um die ganze Aussage des EMS zu sehen"). Die Zeile ist jetzt antippbar/anklickbar und oeffnet ein kleines Panel mit dem vollstaendigen Text (Modus, Begruendung, Quelle) - unabhaengig von der verfuegbaren Breite immer komplett lesbar, statt nur ueber das auf Touch ohnehin unerreichbare title-Tooltip.
- Lokal geprueft: 390×844 (Hochformat) - Panel oeffnet vollstaendig innerhalb der Kachel, kompletter Text sichtbar; 1900×900 (breit) - unveraendertes Verhalten, Panel oeffnet/schliesst ebenso.

## 0.9.142-beta.1 (2026-09-27)

- Tile: Quoten-Detailpanel ("Autarkie & Eigenverbrauch") war mit einer fest verdrahteten Breite von 720px auf schmalen/Hochformat-Kacheln nicht mehr vollstaendig sichtbar - die rechten Spalten (Netz/Batterie) hingen ueber den Kachelrand hinaus (Dietmar am eigenen Screenshot: "die komplette Detailseite nicht sichtbar"). Panel-Breite jetzt auf die tatsaechliche Kachelbreite gedeckelt (`min(720px, calc(100% - 16px))`); die Fuenf-Spalten-Tabelle selbst behaelt ihre natuerliche Breite und bekommt einen eigenen horizontal scrollbaren Wrapper statt die Spalten bis zur Unlesbarkeit zu stauchen, mit einem nur bei Bedarf eingeblendeten "wischen"-Hinweis darunter.
- Lokal geprueft: 390×844 (Hochformat) - Panel bleibt vollstaendig innerhalb der Kachel, Tabelle per Scroll komplett erreichbar, Hinweis sichtbar; 1900×900 (breit) - unveraendert bei voller 720px-Breite, kein Scroll noetig, Hinweis bleibt ausgeblendet.

## 0.9.141-beta.1 (2026-09-27)

- Tile: Glanzlicht/Spec-Highlight der Hauspille rotieren jetzt mit der Pille mit statt starr stehenzubleiben (Dietmar: "Dass das Glanzlicht nicht mit rotieren soll habe ich nie gesagt - selbstverstaendlich muss das Glanzlicht der Hauspille mit rotieren"). War bisher komplett statisches Markup ohne jede Skalierung/Ausrichtung an die dynamische Pillengroesse - jetzt wie Icon/Text/Blitzboegen jeden Render aktualisiert, Groesse an hh (kurze Halbachse) gekoppelt, bei Hochformat per rotate(90) mitgedreht.
- Tile: Preis-Sparkline ("Welle") am Netzknoten war fest auf `translate(-18,50)` verdrahtet und wurde bei Groessenaenderungen des Knotens nie erneut positioniert - dadurch driftete sie sichtbar vom Knotenrand weg (Dietmar am eigenen Screenshot: "die Welle am Netzknoten muss an die Geraete-Knoten-Kante gelegt werden"). Position und Groesse skalieren jetzt wie Icon/Text mit DESIGN_R und werden bei jeder Wertaktualisierung neu gesetzt, bleibt damit immer direkt am unteren Knotenrand.
- Tile: bei (nahezu) quadratischer Kachel wird die Hauspille jetzt ein echter Kreis statt einer Pille (Dietmar: "wird die Kachel quadratisch, muss die Hauspille rund sein"). Die bisher feste Elongations-Obergrenze (MAX_CHIP_ASPECT=3.2) richtet sich jetzt nach dem tatsaechlichen Kachel-Seitenverhaeltnis; der bisherige harte Groessendeckel der Pillenhoehe (1.3-faches des Knotenradius, siehe 25.09.2026) wird bei quadratischer Kachel zu Gunsten der echten Kreisform gelockert, bleibt bei gestreckten Kacheln unveraendert bestehen.
- Lokal geprueft: 800×800 (quadratisch, 11 Geraete) - Pille exakt kreisrund (hw=hh), keine Kollision; 1900×900 (breit) - Seitenverhaeltnis/Groesse unveraendert zur Vorversion; 390×844 (Hochformat) - Glanzlicht sitzt sichtbar an der oberen Kappe, Preis-Sparkline liegt am Knotenrand statt in der Luft.

## 0.9.140-beta.1 (2026-09-27)

- Tile: bei der Suche nach weiteren Blitzbogen-Artefakten (Dietmar: "schau dir auch die anderen Dekor-Elemente bei Hochformat an") denselben Fehlerpfad noch am Rueck-Badge der Hauspille (Zuschachteln/Ebene-zurueck-Chip, `‹`) gefunden: `pillRadiusAt()` liefert die Position ebenfalls in "Pillen-eigenen" Koordinaten mit der langen Achse entlang x - ohne die bei den Speichen-Ankerpunkten laengst vorhandene x/y-Vertauschung fuer Hochformat wuerde das Badge bei weniger gestreckten Chip-Pillen (hw < 2×hh) am falschen Eck landen. Dieselbe Vertauschung jetzt auch hier angewendet. Alle anderen Dekor-Elemente der Pille (Glanzlicht/Spec-Highlight bewusst ortsfest, Schatten, Druckring, Ebenenwechsel-Ripple) rechnen bereits ausschliesslich mit der orientierungsunabhaengigen kurzen Halbachse (hh) bzw. sind als rein kreisfoermige, zentrierte Effekte unveraendert korrekt - kein weiterer Fund.
- Lokal geprueft: 390×844 (Hochformat), Ruecknavigations-Badge simuliert (LEVEL_STACK erzwungen) bei n=9 und n=11 - Position konsistent mit der Vorher-Formel bei stark gestreckten Pillen (kein optischer Unterschied, mathematisch identisch bei hw≥2×hh), korrekt vertauscht bei moderaterem Seitenverhaeltnis.

## 0.9.139-beta.1 (2026-09-27)

- Tile: Blitzboegen (.node-bolt) am Rand der Hauspille blieben bei Hochformat-Kacheln in ihrer alten waagrechten Ausrichtung stehen und ragten dadurch ueber den tatsaechlichen (schmalen, hohen) Pillenrand hinaus - sichtbar als wiederkehrend auf-/abblendende Fragmente einer waagrechten Pille (Dietmar am eigenen Screenshot: "wird komischerweise immer wieder Teile der horizontalen Hauspille eingeblendet"). Ursache: `jagArc()`/`pillRadiusAt()` zeichnen die Bogen-Pfade grundsaetzlich in "Pillen-eigenen" Koordinaten mit der langen Achse entlang x, wie bei einer waagrechten Pille - eine Drehung fuer den Hochformat-Fall fehlte. Die `#center-bolts`-Gruppe wird jetzt bei Hochformat zusaetzlich um 90° gedreht, unabhaengig vom bestehenden hw-Rebuild-Gate der Pfad-Geometrie selbst. Schliesst die in 0.9.136-beta.1 als bekannte kosmetische Einschraenkung vorgemerkte Luecke.
- Lokal geprueft: 390×844 (Hochformat, 11 Geraete) - Blitzboegen liegen jetzt entlang der tatsaechlichen Pille, keine Fragmente ausserhalb; 1900×900 (Querformat) unveraendert, keine ungewollte Drehung.

## 0.9.138-beta.1 (2026-09-27)

- Tile: die eigens für die Quotenmünze eingeführte Winkel-Ausschlusszone (Geräte-Knoten wurden zwischen ca. 9 und 11 Uhr bewusst ausgespart) entfernt (Dietmar auf eigene, per Messung nachvollzogene Nachfrage: "siehst aber schon, dass die Geräte-Knoten und die Quoten Pille nicht kollidieren würden, auch wenn Du die Geräte-Knoten zwischen 9 und 11 Uhr platzieren würdest?"). Empirisch mit hypothetischen Knotenpositionen im 5°-Raster nachgewiesen: der seit 0.9.135-beta.1 bestehende COIN_CLEARANCE_FACTOR hält allein schon überall ausreichend Abstand zur Münze - die Ausschlusszone war überflüssig geworden und erzeugte nur die sichtbare Lücke im Kreis. Geräte-Knoten verteilen sich jetzt wieder gleichmäßig über den vollen Pillenumfang.
- Lokal geprüft: 1900×900, 800×800 und 390×844 (Hochformat), je mit 11 Geräten - keine Knoten-Knoten- oder Knoten-Münze-Kollision (Kreis-zu-Kreis-Abstand geprüft, nicht nur Bounding-Box).

## 0.9.137-beta.1 (2026-09-26)

- Tile: Hauspille im Hochformat war ein reines Oval statt einer Stadion-Form (Dietmar am eigenen Screenshot: "hat nun eine ovale Form anstatt dass die horizontale Pille gedreht wird"). Ursache: der Eckenradius (rx/ry) wurde immer vom zweiten Geometrie-Parameter genommen, der im waagrechten Fall zufällig immer die kurze Achse war, bei vertical aber die lange - SVG klemmte rx auf die halbe Breite, ry blieb aber bei der langen Halbachse stehen. Eckenradius ist jetzt ein eigener, immer an die kurze Achse gebundener Parameter (Pillen-Körper, Druckring, Schatten).
- Tile: Icon UND Wert-/Namenstext passten bei sehr kleinen oder sehr großen dynamischen Knotengrößen nicht mehr in den Knoten (Dietmar am eigenen Screenshot, Batterie-Knoten: "Das Symbol passt nicht mehr in den Knoten, der Text auch nicht - das ist bei jedem Knoten so"). Die ICONS-Formen, Icon-Versatz, Textgröße und Text-y-Positionen waren mit fest verdrahteten Koordinaten für den ursprünglich festen DESIGN_R=56 gezeichnet und blieben bei dynamischer Knotengröße unverändert. Alles jetzt proportional zu DESIGN_R/NODE_R_BASELINE skaliert - Icons, Werte-/Namens-/Untertext bei Außenknoten UND Hauspille.
- Lokal geprüft: 800×800 (DESIGN_R=16, Extremfall), 1900×900 (DESIGN_R>Baseline), 900×1700 Hochformat - Icon und Text liegen bei allen geprüften Knoten (inkl. Hauspille) vollständig innerhalb des Knotenrands, keine Überlappung.

## 0.9.136-beta.1 (2026-09-26)

- Tile: Wert-/Namenstext lief bei sehr kleinen, jetzt möglichen Knotengrößen (Sicherheitsboden 16) über den Kreisrand hinaus (Dietmar am eigenen Screenshot: "48.400w" beim NAP-Knoten). `fitTextWidth()` hatte einen festen 8-Einheiten-Randabstand und einen festen 20-Einheiten-Fallback für Zeilen außerhalb der Kreishöhe - beides größer als ein 16-Radius-Knoten insgesamt. Beides jetzt proportional zur tatsächlichen Knotengröße.
- Tile: Hauspille wird bei Hochformat-Kacheln (schmaler als hoch) jetzt hochkant statt querformatig dargestellt, und der Pillen-Modus nutzt dafür die tatsächlich verfügbare Kachelhöhe statt der bisherigen festen 594er-Referenz (Dietmar am eigenen Screenshot: der Energiefluss "hängt klein in der Mitte", oben/unten bleibt Platz ungenutzt). `updateViewBox()` lässt jetzt wahlweise Breite (querformatige Kachel) oder Höhe (Hochformat) über den Standard hinauswachsen, nie beide gleichzeitig. Dieselbe, bereits bewährte Pillen-Geometrie wird für Hochformat einfach um 90° gedreht wiederverwendet (Koordinatentausch bei der Punkteplatzierung), statt einer zweiten Implementierung. Kreis-Modus (≤8 Geräte) bleibt unverändert.
- Bekannte Einschränkung: einzelne Dekor-Details der Hauspille (Blitzbögen am Rand, Schattenversatz) sind noch nicht auf die gedrehte Ausrichtung abgestimmt und können bei Hochformat leicht "falschherum" wirken - rein kosmetisch, für einen Folge-Schritt vorgemerkt.
- Lokal geprüft: 800×800, 1900×900, 390×844 (Handy, inkl. Text-Overflow-Testfall), 768×1024 und 1024×768 (Tablet), je mit 4 und 11 Geräten - keine Überlappung, kein Text-Overflow, korrekte Ausrichtung.

## 0.9.135-beta.1 (2026-09-26)

- Tile: Kollision zwischen Verbraucher-Knoten und Quotenmünze auf sehr breiten Kacheln bei vielen Geräten endgültig behoben (Dietmar am eigenen Screenshot: "die Hauspille auf der linken Seite so weit zurückziehen, dass die Geräte-Knoten nicht mit der Quotenmünze kollidieren"). Statt weiter an der Bogenlängen-Ausschlusszone zu justieren, hält ein neuer, mit der Knoten-/Münzengröße mitskalierender Sicherheitsabstand (COIN_CLEARANCE_FACTOR) die Pille auf beiden Seiten etwas schmaler als technisch möglich - robuster als der reine Ausschlusszonen-Ansatz, der bei vielen Geräte-/Kachelform-Kombinationen knapp wurde. Lokal bei 1900×1080 (Dietmars Szenario, 11 Geräte), 800×800 und 390×844 geprüft - deutlicher, gemessener Abstand zur Münze, keine Überlappung.
- Offen (nächste Schritte, zurückgestellt): fester Abstand des Energieflusses zum rechten Kachelrand; Hauspille bei Hochformat-Kacheln hochkant statt querformatig darstellen.

## 0.9.134-beta.1 (2026-09-26)

- Tile: Hauspille war bei sehr breiten, echten Kacheln (Dietmars eigener Screenshot: 11 Geräte) trotz Build 260 noch deutlich zu dominant, seit die Knotengröße selbst dynamisch mitwächst - die Höhen-Anpassung (hw/MAX_CHIP_ASPECT) skaliert direkt mit der (jetzt oft sehr breiten) Pillenbreite mit. Zusätzlicher harter Deckel: Pillenhöhe höchstens das 1,3-fache des Knotenradius, unabhängig von der Pillenbreite.
- Tile: feste 36px-Reserve am unteren Rand der Kachel, damit die EMS-Einblendung (`#emsDecision`, spannt fast die volle Breite) die untersten Geräte-Knoten nicht mehr überdeckt - wirkt über die bestehende dynamische Skalierung automatisch mit (kleineres SVG-Rect → alles skaliert konsistent mit).
- Offen (nächster Schritt): fester Abstand des gesamten Energieflusses zum rechten Kachelrand (aktuell noch mittig um CX zentriert, unabhängig von der Kachelbreite) - bewusst zurückgestellt, um nicht drei größere Änderungen ungetestet in einem Schritt zu bündeln.

## 0.9.133-beta.1 (2026-09-26)

- Tile: Knotengrößen-Logik grundlegend überarbeitet (Dietmar: "die Knotengröße wird bei jedem Rendern so groß gewählt, wie es die tatsächliche Kachelgröße gerade zulässt ... Haus-Pille ist die Variable"). DESIGN_R ist keine feste Konstante mehr, sondern wird im Pillen-Modus (>8 Geräte) per Bisektion auf die aktuell verfügbare Kachelbreite optimiert; Haus/Pille und Quotenmünze folgen wieder demselben Radius wie die Verbraucher-Knoten (HOUSE_R-Entkopplung aus Build 256/257 zurückgenommen). Ersetzt die alte, an CHIP_THRESHOLD=8 fest verdrahtete Packungsformel, die für jede Gerätezahl über 8 denselben Radius lieferte, unabhängig von der tatsächlichen Kachelbreite.

  Dabei zwei Folgefehler beim dynamischen Skalieren gefunden und behoben: die Höhen-Nachjustierung (MAX_CHIP_ASPECT) lief nicht mehr konsistent mit der Abstandsberechnung (jetzt iterativ), und die Ausschlusszone für die Quotenmünze wuchs bei sehr breiten Kacheln unverhältnismäßig mit (jetzt auf ein festes Bogenlängen-Budget gedeckelt). Kreis-Modus (≤8 Geräte) unverändert, da dort der Radius an die feste Kachelhöhe statt an die variable Breite gebunden ist (bekannte separate Baustelle, siehe Forum-Feedback somm).

  Lokal getestet: quadratisch (800×800), breit (1400×700), Handy-Hochformat (390×844), Tablet-Hoch- und -Querformat (768×1024, 1024×768), je mit 4 und 11 Geräten - keine Überlappung (Knoten untereinander oder mit der Münze), kein Clipping.

## 0.9.132-beta.1 (2026-09-26)

- Tile: Vier Wärmepumpen-Quellen ergänzt, die die Kachel bisher nicht kannte (WPHub, WPModbusHub, WPModbusGateway, SamsungEhs, WPBsbLan) - Forum-Fund ArMu/Lütfü (WPBsbLan lieferte korrekte Werte in WPMonitor/HeatSchema, tauchte aber in der Energiefluss-Kachel nicht auf), gemeldet über die WPHub-Sitzung. Ursache: Discover() kannte bisher nur HeishaMon als Wärmepumpen-Quelle (discoverHeishaMon(), eigene Feld-Übersetzung wegen abweichendem Type/Caption-Vokabular), nicht den vollen Verbund-Kreis wie WPMonitor/HeatSchema (dort HEATPUMP_SOURCES). Die 4 fehlenden Quellen nutzen den bereits vorhandenen, generischen discoverListContract()-Pfad (standardisierte function/label-Vertragsform, kein Sonderfall wie HeishaMon nötig).

## 0.9.131-beta.1 (2026-09-25)

- Tile: Kontrast Geräteknoten/Hauspille nochmals verstärkt (Dietmar wiederholte die Anfrage). DESIGN_R 76 -> 95, HOUSE_R 44 -> 32. Dabei zwei Folgefehler gefunden und behoben: (1) die Ausschlusszone für die Quotenmünze im Pillen-Modus endete mitten in der linken Kappe statt bis zum Wrap-Punkt durchzulaufen - der letzte, an "oben" grenzende Abschnitt blieb ungeschützt; läuft jetzt lückenlos bis zum Start durch. (2) Die Münzengröße nahm bei schmaler/hoher Kachel (schmaler als quadratisch) fälschlich die Kachelhöhe als Skalierungsreferenz, obwohl das SVG dort tatsächlich an der Breite skaliert (Letterboxing) - die Münze wurde dadurch zu groß. Nutzt jetzt dieselbe Min-Skalierung wie preserveAspectRatio="meet" selbst. Lokal bei 800×800, 450×800 und 1400×700 mit 4 und 11 Geräten geprüft - keine Überlappung, kein Clipping.

## 0.9.130-beta.1 (2026-09-25)

- Tile: Kontrast zwischen Hausknoten und Verbraucher-Knoten deutlich verstärkt (Dietmar: "mach die Geräteknoten um die Haus Pille größer und die Hauspille kleiner"). DESIGN_R (Verbraucher-Knoten) 66 -> 76, HOUSE_R (Hausknoten) 56 -> 44. Lokal bei 800×800 und 450×800 mit 4 und 11 Geräten geprüft - keine Überlappung, kein Clipping.

## 0.9.129-beta.1 (2026-09-25)

- Tile: Hausknoten (Pille) fälschlich mitgewachsen, als die Verbraucher-Knoten vergrößert wurden (Dietmar: "Du sollst nicht die Pille größer machen, sondern die Knoten"). Ursache: Haus und Verbraucher-Knoten teilten sich bisher denselben Radius DESIGN_R. Neuer, eigenständiger Radius HOUSE_R (unverändert 56) für den Hausknoten, DESIGN_R (66) bleibt nur für die Verbraucher-Knoten. Lokal bei 800×800 mit 4 und 11 Geräten geprüft - Pille wieder in ursprünglicher Größe, Knoten weiterhin groß, keine Überlappung mit der Quotenmünze.

## 0.9.128-beta.1 (2026-09-25)

- Tile: Knoten spürbar vergrößert (DESIGN_R 56 -> 66, Dietmar: "Du kannst die Knoten wirklich vergrößern"). Dafür musste die zuvor nur zufällig freie obere linke Ecke (Quotenmünze) aktiv aus der Verteilung ausgespart werden - eine erste Version deckelte dabei auch den Kreis-Modus (≤8 Geräte) unnötig und zog die gewohnte symmetrische Kreuzform auseinander; die Ausschlusszone gilt jetzt nur noch im Pillen-Modus (>8 Geräte), wo die Kollision tatsächlich auftrat. Lokal bei 800×800 und 450×800 mit 4, 8, 9 und 11 Geräten geprüft - keine Überlappung mit der Münze, keine Knoten-Überlappung untereinander, kein Clipping.

## 0.9.127-beta.1 (2026-09-25)

- Tile: Radialabstand zwischen Haus/Pille und Verbraucher-Knoten verringert (Dietmar: "Abstand zwischen Pille und Knoten verringern"). Neuer Trim-Wert zieht die Knoten-Umlaufbahn näher heran, unabhängig von R_MAX (Pillenbreiten-Deckel bleibt unangetastet) und unabhängig von DESIGN_R (Knotengröße unverändert - eine probeweise Vergrößerung der Knoten hätte bei vielen Geräten zu einer Kollision mit der Quotenmünze oben links geführt, siehe Rückmeldung an Dietmar). Sicherheitsboden für die fließende Pfeil-Dreieck-Animation bleibt erhalten. Lokal bei 800×800 und 450×800, je mit 4 und 11 Geräten, ohne Überlappung/Clipping geprüft.

## 0.9.126-beta.1 (2026-09-25)

- Tile: Ursache für das Knoten-Schrumpfen bei größerem NODE_GAP behoben statt nur kompensiert (Dietmar: "warum machst Du die Pille nicht breiter?") - der Chip-Zweig in computeLayout() deckelte die Pillenbreite bisher auf denselben Radius wie die Kreis-Satelliten (R_MAX=234), bevor er die Knoten selbst schrumpfen ließ. R_MAX auf 255 erhöht, gibt der Pille mehr Spielraum. NODE_GAP kann dadurch wieder auf 80px stehen, ohne dass die Knoten kleiner werden. Lokal bei 800×800 und 450×800, je mit 4 und 11 Geräten, ohne Clipping geprüft.

## 0.9.125-beta.1 (2026-09-25)

- Tile: Regelabstand zwischen Verbraucher-Knoten (NODE_GAP) auf 60px justiert (Dietmar - 80px probeweise getestet, ließ bei vielen Geräten die Knoten selbst per Packungsformel spürbar schrumpfen; 60px als Kompromiss zwischen mehr Abstand und Knotengröße). Lokal mit 4 und 11 Geräten geprüft.

## 0.9.124-beta.1 (2026-09-25)

- Tile: Regelabstand zwischen Verbraucher-Knoten (NODE_GAP) weiter von 28px auf 40px erhöht (Dietmar). Lokal mit 4 und 11 Geräten ohne Überlappungen geprüft.

## 0.9.123-beta.1 (2026-09-25)

- Tile: Regelabstand zwischen Verbraucher-Knoten (NODE_GAP) von 20px auf 28px erhöht (Dietmar, Forum-Feedback somm zur Knotengröße mit aufgegriffen) - etwas mehr Luft zwischen den Knoten, lokal mit 4 und 11 Geräten ohne Überlappungen geprüft.

## 0.9.122-beta.1 (2026-09-25)

- Tile: Quotenmünze war nach dem Skalierungs-Fix (Build 248) sichtbar kleiner als die Flow-Knoten statt exakt knotengroß - somm und Dietmar unabhängig voneinander am eigenen Screenshot bestätigt. Ursache: der erste Fix hatte die #quotaCoin-Box auf Knotengröße kalibriert, nicht den tatsächlich sichtbaren Kreis darin (r=42 innerhalb einer 104×104-viewBox, füllt die Box nur zu ~81 %). Jetzt zusätzlich auf den echten Füllgrad hochskaliert, sichtbarer Münzkreis entspricht jetzt exakt DESIGN_R wie ein Flow-Knoten.

## 0.9.121-beta.1 (2026-09-25)

- Tile: Quotenmünze (Autarkie-/Selbstverbrauchsquote) skalierte fix bei 190px in CSS, unabhängig von der tatsächlichen Kachelgröße - Forum-Fund sirkentucky (iPhone/iPad SymconApp): dort ist das Container-Seitenverhältnis anders als im Browser-WebFront, dadurch wirkte die Münze im Verhältnis zum Energiefluss viel zu groß. Münze bekommt ihre Pixelgröße jetzt in `updateViewBox()` dynamisch aus derselben Referenz wie die Flow-Knoten (2×DESIGN_R relativ zur tatsächlichen SVG-Höhe) - skaliert jetzt bei jeder Kachelgröße/jedem Gerät analog zum Energiefluss.

## 0.9.120-beta.1 (2026-09-25)

- HeatSchema: neue Speicherart "Kombispeicher" (1 Tank, 3 Abgänge statt Puffer + getrennter WW-Speicher) - Forum-Wunsch Christian "kollaps", gemeldet über die WPHub-Sitzung. Einstellung "Speicherart" (WebFront, Doppelpfeil), vier neue manuelle Sensor-Zuordnungen (WW oben/unten, Wärmespeicher, Rücklauf) im Formular. Im Schema: dritter Abgang oben (Warmwasser) am bestehenden Puffer-Tank, darunter fünf Info-Chips (WW oben, WW unten, ΔT Schichtung, Rücklauf, Wärmespeicher). Additiv auf der bestehenden, fein austarierten Puffer-Tank-Geometrie aufgebaut, keine Parallelstruktur - der klassische Puffer/WW-getrennt-Pfad bleibt unverändert.

## 0.9.119-beta.1 (2026-09-24)

- WPMonitor/HeatSchema: neue Wärmepumpen-Quelle WPBsbLan (BSB-LAN-Adapter, Siemens RVS/LMU-Regler, erste Anlage Fujitsu Waterstage) in HEATPUMP_SOURCES aufgenommen - Meldung der WPHub-Sitzung, bereits im Store veröffentlicht und an echter Hardware bestätigt. Gleicher heatpump-Vertrag (contractVersion 1.15) wie die übrigen Quellen.

## 0.9.118-beta.1 (2026-09-24)

- WPMonitor "Verlauf": Ø24h-Linie war glatt, "Außentemp." und "Ø1h" zeigten weiterhin sichtbare Knicke an den stündlichen Übergängen (Dietmar). Doppelter Glättungs-Durchgang (nähert sich einem Dreiecks-/Gauss-Kern an) statt einem einzelnen - rundet deutlich stärker, ohne das Mittelungsfenster selbst zu vergrößern.

## 0.9.117-beta.1 (2026-09-23)

- WPMonitor "Verlauf": zwei zusätzliche Mittelwert-Linien für die Außentemperatur, Ø1h und Ø24h (Dietmar). Für eine echte 24h-Mittelung reichen die Punkte des angezeigten Tages allein nicht - der Vortag steckt bereits im selben Payload (days[idx+1]) und wird für die Berechnung vorne angehängt, danach auf den sichtbaren Tag zurückgeschnitten. Kein Backend-Umbau nötig.

## 0.9.116-beta.1 (2026-09-23)

- WPMonitor "Verlauf": spline allein rundete nur die Ecken zwischen Punkten, änderte aber nichts an den groben Treppenstufen selbst (Außentemperatur aktualisiert offenbar nur stündlich). Zusätzlich gleitender Mittelwert (12 Punkte ≈ 1 Stunde bei 5-Minuten-Raster) vor dem Zeichnen - aus Sprüngen wird eine echte Rampe.

## 0.9.115-beta.1 (2026-09-23)

- WPMonitor "Verlauf": Außentemperatur-Linie wirkte eckig/treppig (Dietmar: "als Bezier oder schön geschwungene Linie wesentlich hübscher"). Als geglättete Kurve gerendert (ECharts smooth:true / Highcharts spline), nur bei der Außentemperatur - El./Therm. Leistung und Vorlauf/Rücklauf bleiben scharfkantig, da dort die schnellen Wechsel (Start/Stopp der Wärmepumpe) die eigentliche Information sind.

## 0.9.114-beta.1 (2026-09-23)

- PVMonitor "PV & Einstrahlung": Hauptursache der Erwartungs-Abweichung gefunden (Dietmar: Einstrahlungssensor ist eine horizontal montierte Ecowitt-Wetterstation) - eine horizontale Messung entspricht NICHT der Einstrahlung auf einer geneigten Modulfläche, das bisherige Modell nahm das aber implizit an. Neue Transposition (GHI→POA, Erbs-Dekomposition + isotropes Himmelsmodell, Standard-PV-Ertragsmodellierung) rechnet die horizontale Messung anhand Sonnenstand und Modul-Neigung/-Ausrichtung auf die tatsächliche Modulebene um. Neue Instanz-Einstellung "Einstrahlungssensor horizontal montiert" (Standard: an) - abschaltbar für POA-montierte Sensoren. Live geprüft: an Dietmars Anlage (27°/-14°) steigt die Erwartung bei einem Testpunkt von 2,80 kW auf 3,29 kW (Ist 4,52 kW) - deutliche, physikalisch begründete Annäherung, kein Vollausgleich (verbleibender Rest vermutlich PR-Kalibrierung, nicht Ziel dieser Änderung).

## 0.9.113-beta.1 (2026-09-23)

- PVMonitor "PV & Einstrahlung": "PV erwartet" nahm bisher senkrechten Lichteinfall an, dadurch wuchs die Abweichung zur echten Erzeugung im Winter (Dietmar). Neue Einfallswinkel-Korrektur (IAM, ASHRAE-Näherung) anhand Sonnenstand (eigene NOAA-Solar-Position-Berechnung) und Modul-Neigung/-Ausrichtung (aus PVF_GetGenerators()) - physikalisch begründet, keine Anpassung an den Ist-Wert, funktioniert automatisch bei jeder Anlage. Live gegen Dietmars echte Anlagengeometrie (27° Neigung, -14° Azimut) und Koordinaten verifiziert; Azimut-Konvention (Open-Meteo Süd-basiert vs. Astronomie Nord-basiert) dabei als Stolperfalle gefunden und umgerechnet. Ohne Standort oder Modul-Geometrie unverändertes bisheriges Verhalten (Faktor 1,0).

## 0.9.112-beta.1 (2026-09-23)

- Tile Quoten-Panel: nochmals verbreitert (640px → 720px), etwas mehr Luft an den Rändern.

## 0.9.111-beta.1 (2026-09-23)

- Tile Quoten-Panel: "Batterie"-Spalte lief bei 520px rechts aus dem Panel raus, lange "Gesamt"-Werte (z.B. "Einspeisung: 18892,2 kWh") brauchten mehr Platz als der Spaltenkopf selbst (Dietmar). Panel auf 640px verbreitert, lokal mit den tatsächlichen Werten aus Dietmars Screenshot verifiziert.

## 0.9.110-beta.1 (2026-09-23)

- Tile Quoten-Panel: Netzbezug/-einspeisung und Batterie-Laden/Entladen als zwei weitere Spalten je Zeitraum ergänzt (Dietmar: "PV-Tagesproduktion, den Netzbezug und die Lieferung, das gleiche für die Batterie"). Backend liefert dafür neu batteryChargeKWh/batteryDischargeKWh (dieselbe Vorzeichen-Konvention wie beim Netz, "+ = Entladen"). Panel auf 520px verbreitert, Spaltenabstände ergänzt (liefen bei fünf Spalten ohne Padding ineinander).

## 0.9.109-beta.1 (2026-09-23)

- PVMonitor: Tagesplan zeigte die ins Netz eingespeiste Energie fälschlich als Last (Dietmar). Ursache: die Ist-Kurve nutzte den manuell verknüpften, abrechnungsgenauen aber "latency":"delayed" Inexogy-Zähler als Netzquelle - dieser stand an dem Tag durchgehend bei ~6,8 W fest, ohne funktionierenden Netzwert schrieb die Last-Formel den kompletten PV-Überschuss fälschlich der Last zu, sobald die Batterie voll war. Neue Funktion `LiveGridPowerID()`: bevorzugt für die heutige Ist-Kurve den Echtzeit-MeterHub-Zähler (authority "auxiliary"/"realtime", bei Dietmar der PAC2200), fällt erst zurück auf die konfigurierte Quelle (Inexogy), wenn kein Echtzeit-Zähler zugeordnet ist. Andere Stellen (Bilanz-Charts etc.) bleiben bewusst bei der abrechnungsgenauen Quelle. Live gegen echte Archivdaten verifiziert (0-2,5 kW plausible Lastwerte statt 5-7 kW PV-Spiegelung).

## 0.9.108-beta.1 (2026-09-23)

- Tile: Quoten-Panel (öffnet sich beim Klick auf die Münze) überdeckte beim Öffnen die noch sichtbare Münze selbst - top-Position lag mitten in deren Bereich. Panel jetzt unterhalb der Münze positioniert.

## 0.9.107-beta.1 (2026-09-23)

- Tile Quoten-Münze: gefunden, warum die Ring-Fase nur in Chrome intakt war, in Firefox aber kaputt (Dietmar). Ursache: `gradientUnits="userSpaceOnUse"` kombiniert mit dem `transform="rotate(-90)"` der Ring-Kreise wird von Chrome und Firefox unterschiedlich interpretiert (die Spec ist an dieser Stelle uneindeutig). Ersetzt durch den Standard-Mechanismus (objectBoundingBox, keine eigenen Koordinaten) - dieselbe seit Monaten browserübergreifend zuverlässige Technik wie beim bestehenden bevelGrad, rechnerisch identisches Ergebnis.

## 0.9.106-beta.1 (2026-09-23)

- Tile Quoten-Münze: Rückbau auf den Build-230-Stand (Dietmar: "die Ringe waren zuletzt bei Build 230 intakt") - sowohl die Kontrastanhebung (0.9.104) als auch der Blend-Mode-Versuch (0.9.105) wurden wieder verworfen. Funktional identisch zu Build 230 verifiziert (Diff gegen den damaligen Commit).

## 0.9.105-beta.1 (2026-09-23)

- Tile Quoten-Münze: der letzte Kontrast-Anlauf (dunkle Randstops auf 0.75/0.78) hat als reine Alpha-Überlagerung fast die gesamte Ringfarbe verdeckt - übrig blieb nur ein schmaler heller Streifen, der Rest verschmolz mit dem dunklen Münzenhintergrund und wirkte wie ein zerbrochener/fehlender Ring (Dietmar: "komplett kaputt"). Umgestellt auf mix-blend-mode:overlay statt reiner Deckkraft - Hell/Dunkel wird gegen die Ringfarbe darunter verrechnet statt sie zu verdecken, die Farbe bleibt in jedem Fall sichtbar.

## 0.9.104-beta.1 (2026-09-23)

- Tile Quoten-Münze: 3D-Wölbung der Ringe war nach der letzten Abschwächung fast verschwunden. Kontrast über dunklere Randstops statt einer breiten hellen Fläche wieder angehoben - Lichtkante bleibt schmal und mäßig hell.

## 0.9.103-beta.1 (2026-09-23)

- Tile Quoten-Münze: Lichtkante der Ring-Fase schmaler und weniger deckend (0.6 → 0.3 Deckkraft). Münzrand probeweise komplett entfernt (Dietmar: "lass uns mal probieren").

## 0.9.102-beta.1 (2026-09-23)

- Tile Quoten-Münze: der lineare Fasen-Verlauf hellte immer nur EINE Himmelsrichtung entlang des Rings auf (zuletzt die 12-Uhr-Spitze) - keine echte Wölbung, sondern eine gerichtete Beleuchtung, die an der hellsten Stelle "ausgewaschen" wirkte (Dietmar: "physikalisch oben rund"). Ersetzt durch einen radialen Verlauf vom Ringmittelpunkt aus - dadurch an JEDEM Winkel gleich gewölbt (Rand dunkler, Bandmitte heller, Rand wieder dunkler), ein echter Tubus-Querschnitt statt gerichteten Lichts. Vor dem Ausrollen lokal mit DOM-Check und Sichtprüfung (3,5-fach vergrößert) verifiziert.

## 0.9.101-beta.1 (2026-09-23)

- Tile Quoten-Münze: die Fase wirkte an der Ringspitze (12-Uhr, wo der Datenbogen beginnt) weiterhin flach, weil dort genau der Mittelpunkt des diagonalen bevelGrad-Verlaufs lag. Eigener Verlauf für die Ringe entlang der lokalen X-Achse (wird durch die Ring-Rotation zur Bildschirm-Aufwärts-Richtung) - jetzt an der Ringspitze am hellsten statt am Mittelpunkt. Vor dem Ausrollen diesmal lokal mit echtem DOM-Parent-Check UND Sichtprüfung verifiziert.

## 0.9.100-beta.1 (2026-09-23)

- Tile: ZWEITER Wurzelfehler gefunden und behoben - der Rollback-Kommentar aus 0.9.99 (der den ersten Wurzelfehler erklärte) enthielt dabei selbst wörtlich das schließende Kommentar-Zeichenmuster als Beispieltext, wodurch der Kommentar sofort dort endete und der restliche Fließtext (inklusive der darin wörtlich genannten defs-Tags) erneut als echtes Markup geparst wurde - drei defs-Blöcke statt zwei, der komplette Energiefluss landete wieder unsichtbar im letzten davon. Diesmal per echtem DOM-Parent-Check (nicht nur Text-Matching) lokal verifiziert: Energiefluss (Haus, alle Knoten, Animationen) rendert wieder vollständig, zusammen mit der Quoten-Münze.

## 0.9.99-beta.1 (2026-09-23)

- Tile: WURZELURSACHE aller "graue Kachel"-Meldungen seit 0.9.97 gefunden und behoben - ein Rollback-Kommentar endete versehentlich auf "*/" statt "-->" und blieb dadurch offen, bis er zufällig mit dem "-->" eines ganz anderen, weiter unten stehenden Kommentars verschmolz. Alles dazwischen (`</defs>`, der komplette Energiefluss-Aufbau) landete dadurch in einem nie geschlossenen `<defs>`-Block, dessen Inhalt SVG grundsätzlich nie rendert - daher die leere/graue Kachel in JEDEM Browser, nicht nur Firefox. Lokal mit dem echten Live-Payload nachgestellt und verifiziert (DOM vollständig, keine JS-Fehler mehr) bevor erneut ausgerollt wurde.

## 0.9.98-beta.1 (2026-09-23)

- Tile Quoten-Münze: dritter Anlauf für runde statt flache Datenringe - diesmal per Wiederverwendung der bereits bewährten Fasen-Technik der Münze selbst (`bevelGrad`, objectBoundingBox-Verlauf, KEIN Filter, KEINE eigenen `userSpaceOnUse`-Koordinaten), statt der beiden vorherigen, in Dietmars Firefox/Mac fehlgeschlagenen Ansätze (Verlauf-Stroke mit eigenen Koordinaten, eigener feSpecularLighting-Filter).

## 0.9.97-beta.1 (2026-09-23)

- Tile: Rollback von 0.9.96 - auch der zweite Anlauf für "runde" Quoten-Ringe (diesmal per eigenem SVG-Filter-Attribut statt CSS-Verlauf-Stroke) hat live erneut die ganze Kachel grau gerendert (Dietmar: "das gleiche wieder"). Zurück zum unveränderten `relief`-Filter. Nächster Anlauf erst nach lokaler Verifikation, kein weiterer Live-Schuss ohne Test.

## 0.9.96-beta.1 (2026-09-23)

- Tile Quoten-Münze: zweiter, sichererer Anlauf für runde statt flache Ringe - diesmal per SVG-Filter-Attribut (neuer Filter `ringRound`, stärker abgestimmter feSpecularLighting-Bump über die gesamte Ringbreite statt nur die Kanten), nicht mehr per CSS-Verlauf-Stroke (das hatte die ganze Kachel grau gerendert, siehe 0.9.95-Rollback).

## 0.9.95-beta.1 (2026-09-23)

- Tile: Rollback von 0.9.94 - der Versuch, die Quoten-Ringe per Farbverlauf (`stroke: url(#ringGrad...)` in CSS) "rund" wirken zu lassen, hat live die GESAMTE Kachel grau/leer gerendert (Dietmar: "jetzt kommt nichts mehr"). Zurück zu den Volltonfarben aus 0.9.90-0.9.93. Ursache (vermutlich Fragment-url()-Auflösung im HTMLBox-Dokumentkontext) noch nicht abschließend verifiziert - ein erneuter Anlauf für "runde" Ringe braucht eine andere Technik, keine CSS-`url()`-Stroke-Referenz.

## 0.9.94-beta.1 (2026-09-23)

- Tile Quoten-Münze: die beiden Datenringe wirkten flach statt rund (Dietmar). Stroke-Farbe durch einen vertikalen Verlauf (hell oben, dunkel unten, wie ein von oben beleuchteter Tubus) ersetzt statt einer flachen Volltonfarbe.

## 0.9.93-beta.1 (2026-09-23)

- Tile Quoten-Münze: Schlaglicht weiter reduziert (0.06 → 0.03).

## 0.9.92-beta.1 (2026-09-23)

- Tile Quoten-Münze: Schlaglicht weiter reduziert (0.125 → 0.06).

## 0.9.91-beta.1 (2026-09-23)

- Tile Quoten-Münze: Schlaglicht nochmals um 50% reduziert (0.25 → 0.125), weiterhin nur bei der Münze.

## 0.9.90-beta.1 (2026-09-23)

- Tile Quoten-Münze: Leerlauf-Kreisbahn (heller/dunkler Hintergrundring hinter den beiden Datenringen) komplett entfernt (Dietmar: "warum bildest Du die Kreisbahnen überhaupt ab? Lass sie einfach weg"). Schlaglicht (Glanzlicht) nur bei der Münze um 50% reduziert, restlicher Energiefluss unverändert.

## 0.9.89-beta.1 (2026-09-23)

- Tile Quoten-Münze: Ringfarben gefielen weiterhin nicht - jetzt exakt das Grün, in dem der Netz-Knoten bei Einspeisung leuchtet (Autarkie), dazu ein dazu passendes Blau derselben Farbfamilie (Eigenverbrauch), statt einer eigenen, nur ähnlichen Farbwahl.
- Neu: Knoten im Energiefluss lassen sich per Ziehen neu anordnen (Dietmar: "kommt öfter vor, dass die automatische Anordnung nicht passt"). Neuer Knopf unten links ("⠿") schaltet den Anordnen-Modus um; die radiale/Pillen-Geometrie selbst bleibt unverändert, gespeichert wird nur die Reihenfolge der Geräte darin - neue Geräte hängen sich automatisch ans Ende, entfernte fallen raus. Vorerst nur auf der obersten Ebene, nicht innerhalb aufgeschachtelter Sammelknoten.

## 0.9.88-beta.1 (2026-09-23)

- Tile Quoten-Münze: "heute" hing immer noch im inneren Datenring, die leere Kreisbahn (Hintergrund der Ringe) war weder farbig noch dunkel wie der Münzengrund und wirkte dadurch wie eine dritte, unbeteiligte Farbe, die beiden Datenringe waren noch nicht kräftig genug (Dietmar). "heute" jetzt klar unterhalb des inneren Rings, Leerlauf-Kreisbahn dunkel ins Münzenmaterial eingelassen statt hellgrau, Ringfarben (Grün/Blau) deutlich kräftiger und mit voller statt gedämpfter Deckkraft.

## 0.9.87-beta.1 (2026-09-23)

- Tile Quoten-Münze: beide Prozentzahlen wirkten praktisch gleich weiß und ließen sich dadurch nicht erkennbar ihrem jeweiligen Ring zuordnen ("passt noch nicht wirklich zusammen") - jede Zahl trägt jetzt einen lesbaren Farbton ihres eigenen Rings (Grün/Blau) statt neutralem Weiß. "heute" etwas größer, fetter und kontrastreicher.

## 0.9.86-beta.1 (2026-09-23)

- Tile Quoten-Münze: die "heute"-Beschriftung saß fast genau auf dem Rand des inneren Datenrings und wirkte dadurch eingeklemmt/abgeschnitten (Dietmar). Textblock enger und etwas höher platziert, damit klar Luft zum Ring bleibt.

## 0.9.85-beta.1 (2026-09-23)

- Tile Quoten-Münze: der Münzrand (dünne äußere Kontur) war so breit wie bei den normalen Knoten und konkurrierte optisch mit den beiden echten Datenringen darin ("wirkt wie ein Ring mit Gehalt") - deutlich dünner, reine Kontur statt einer dritten Wertung.

## 0.9.84-beta.1 (2026-09-23)

- Tile Quoten-Muenze: "heute"-Beschriftung wirkte am unteren, dunkleren Rand des Verlaufs wie abgeschnitten (zu geringer Kontrast, nicht wirklich geclippt) - festere, hellere Textfarbe statt der theme-abhängigen Variable, minimal nach oben gerückt. Ringfarben nochmal angepasst ("klarer, deutlicher aber gedämpfter") - hellere, klar unterscheidbare Grundtöne (Waldgrün/Stahlblau) bei etwas höherer statt niedrigerer Deckkraft, kein Neon.

## 0.9.83-beta.1 (2026-09-23)

- Tile Quoten-Muenze: auf 190px vergrößert, um sich an die Größe der Fluss-Knoten anzunähern (Dietmar: "so groß wie die Knoten"; als fixes Pixel-Element kann sie nicht automatisch mit der SVG-Skalierung der Kachelgröße mitwachsen). Ringe zusätzlich mit reduzierter Deckkraft, damit sie trotz der größeren Fläche zurückhaltender wirken als die echten, voll deckenden Knoten-Ringe im Fluss.

## 0.9.82-beta.1 (2026-09-23)

- Tile Quoten-Muenze: von 104 auf 128px vergrößert; Ringfarben von leuchtenden Neontönen auf tiefere, gesättigte Farben umgestellt (Dietmar: "durch das Helle wird der Blick automatisch von der Hauptsache - Energiefluss - zum Quoten-Button gelenkt") - kräftig, aber ohne vom eigentlichen Energiefluss abzulenken.

## 0.9.81-beta.1 (2026-09-23)

- Tile Quoten-Muenze: Ursache für "immer noch viel zu weit rechts" gefunden und behoben - sie steckte im Haupt-Flusscanvas mit seiner quadratischen viewBox, die bei einer breiten Kachel per Letterboxing mittig eingepasst wird und den echten linken Rand dadurch nie erreichen kann. Jetzt ein eigenständiges, pixelpositioniertes SVG-Element (wie ursprünglich), das dieselben Verlauf-Definitionen der Knoten weiterverwendet - 3D-Optik bleibt identisch, Position sitzt jetzt wieder am echten Kachelrand. Ringfarben kräftiger (leuchtendes Grün/Blau statt der blasseren Grundtöne).

## 0.9.80-beta.1 (2026-09-23)

- Tile Quoten-Muenze: naeher an den linken Rand geschoben (war "viel zu weit nach Rechts gerutscht"), die beiden Fortschrittsringe wirken jetzt erhaben (derselbe Relief-Filter wie Icons/Zahlen an den anderen Knoten, etwas dickerer Strich statt einer flachen Linie).

## 0.9.79-beta.1 (2026-09-23)

- Tile Quoten-Knopf: aus dem eigenständigen HTML-Kreis (grauer Kasten mit Rand) eine echte SVG-Münze im 3D-Plastik-Stil der übrigen Knoten geworden (Dietmar: "sieht neben den anderen Pillen wie ein Fremdkörper aus ... im Münzstil analog der anderen Pillen und Knoten") - nutzt dieselben Bausteine (Verlauf, Fase, Glanzlicht) wie jeder Geräte-Knoten und lebt jetzt im selben SVG-Koordinatensystem statt als eigenes HTML-Element obendrüber.

## 0.9.78-beta.1 (2026-09-23)

- Tile Quoten-Knopf: zwei weitere Plausibilitätslücken live gefunden und behoben. (1) Die direkte Hauslast-Integration lieferte bei Monat/Jahr/Gesamt teils einen kleineren Wert als der reine Netzbezug - physikalisch unmöglich (Hausverbrauch deckt immer mindestens den Netzbezug). Wirkt sie unplausibel klein, gilt jetzt die Energiebilanz (PV + Bezug − Einspeisung) als Ersatz. (2) Bei "Gesamt" konnte die Einspeisung rechnerisch größer als die PV-Erzeugung erscheinen (unterschiedlich lange Archivhistorien von PV- und Netzzähler über viele Jahre) - die betroffene Quote bleibt in so einem Fall jetzt leer statt eine falsche Prozentzahl zu zeigen.

## 0.9.77-beta.1 (2026-09-23)

- Tile: Fataler Fehler im Quoten-Knopf bei Monat/Jahr/Gesamt behoben - `self::AGG_DAY` war in Tile nie definiert (anders als in PVMonitor), der eben erst gebaute Rückfall in Build 203 stürzte dadurch sofort ab, sobald er griff. Live bei Dietmar gefunden und direkt nachgezogen.

## 0.9.76-beta.1 (2026-09-23)

- Tile Quoten-Knopf: Monat/Jahr/Gesamt zeigten teils 0 kWh bzw. implausibel kleine Werte - ein beschädigter Archiv-Zeitstempel (gleiche Ursache wie beim PVMonitor-Jahresvergleich, live bei Dietmar gefunden) ließ `AC_GetAggregatedValues()` für den gesamten betroffenen Monatsblock FALSE liefern, PowerToEnergy() wertete das bisher stillschweigend als 0 statt nachzufragen. Fällt jetzt bei FALSE tageweise, bei Bedarf sogar auf die 5-Minuten-Rohwerte zurück, wie schon bei PVMonitors Jahresvergleich.

## 0.9.75-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Mouse-Over auf jedem Jahreswert zeigt jetzt den genauen Platz (Dietmars Idee) - Platz 1-3 mit Medaille (🥇🥈🥉), ab Platz 4 mit Ziffern-Emoji, aber nur, wenn die Spalte mindestens 30 vergleichbare Jahre hat; darunter bleibt es bei reinem Text ("Platz 4 von 14"). Gilt für Monatswerte, kumulierte Werte und die Summe.

## 0.9.74-beta.1 (2026-09-23)

- Map, Topology, PVMonitor, WPMonitor, HeatSchema, Forecast: dasselbe versionsweise "Was ist Neu"-Panel wie zuvor in Tile (0.9.73) - zeigt nur die Versionen zwischen der zuletzt gesehenen und der aktuell installierten, statt pauschal die ganze Historie oder gar nichts. Die bisherige, gewachsene Liste jedes Moduls bleibt als ein Block unter ihrer letzten Versionsnummer erhalten, neue Einträge ab jetzt bekommen ihre eigene Versionsnummer.

## 0.9.73-beta.1 (2026-09-23)

- Tile: das "Was ist Neu"-Panel zeigt jetzt nur die Versionen an, die zwischen der zuletzt gesehenen und der aktuell installierten Version liegen, statt entweder pauschal die ganze Historie oder gar nichts (Dietmar: "ist so etwas machbar?"). NEWS_ITEMS ist dafür versionsweise strukturiert (`NEWS_VERSIONS`), das Panel erscheint nach jedem Update mit mindestens einem neuen Eintrag automatisch wieder.
- Tile: Einführungs-Tour erwähnt jetzt den neuen Quoten-Knopf (statt des entfernten Autarkiegrad-Bogens) und den ct/kWh-Kosten-Ticker.

## 0.9.72-beta.1 (2026-09-23)

- Tile: Quoten-Panel und Diagnose-Panel ("Einblendung des Zustands") schließen sich jetzt von selbst nach 30 s, statt offen stehen zu bleiben, bis man daneben klickt (Dietmar). Jede erneute Öffnung setzt die 30 s neu an.

## 0.9.71-beta.1 (2026-09-23)

- Tile Quoten-Knopf: Prozentzahlen im Ring verkleinert (15px -> 12px), damit genug Abstand zum inneren Ring bleibt (Dietmar).

## 0.9.70-beta.1 (2026-09-23)

- Tile Quoten-Knopf: Ring von 96 auf 132px vergrößert, damit die beiden Prozentzahlen mehr Platz im Inneren haben (Dietmar); Tabelle darunter entsprechend tiefer gesetzt.

## 0.9.69-beta.1 (2026-09-23)

- Tile Quoten-Knopf: der Ring rutscht 36px weiter nach unten, damit er nicht mehr mit dem von Symcon gezeichneten Kachel-Titel kollidiert (Dietmar: "muss weiter nach unten rutschen wegen der Überdeckung"). Aus den vier Umschalt-Knöpfen (Tag/Monat/Jahr/Gesamt einzeln anklicken) ist eine Tabelle mit allen acht Werten auf einen Blick geworden - Mini-Ringe je Zelle statt nur Text, alle drei fehlenden Zeiträume werden beim Öffnen in einem Rutsch nachgefordert statt Klick für Klick.

## 0.9.68-beta.1 (2026-09-23)

- Tile: den bisherigen Autarkiegrad-Ring am Haus-Knoten (nur "heute") entfernt - abgelöst durch den neuen Quoten-Knopf, der Tag/Monat/Jahr/Gesamt zeigt (Dietmar, 23.09.2026: "kannst Du damit eliminieren"). Zugehöriger Backend-Code (`AutarkyRatioToday()`, `AutarkyCache`) mit entfernt.

## 0.9.67-beta.1 (2026-09-23)

- Tile: der Kosten-Ticker am Netzanschluss zeigt jetzt den reinen Strompreis (ct/kWh, Bezugspreis bzw. Einspeisevergütung je nach Flussrichtung) statt der auf die aktuelle Leistung hochgerechneten Stundenkosten ("€/h") - Dietmars Wunsch, gerade bei dynamischen Tarifen aussagekräftiger als eine bei schwankender Last ohnehin ungenaue Momentan-Hochrechnung.

## 0.9.66-beta.1 (2026-09-23)

- Tile Energiefluss: neuer Quoten-Knopf oben links (Dietmar, 23.09.2026: "Autarkie- und Selbstverbrauchsquoten für Tag, Monat, Jahr und Gesamt") - zwei ineinanderliegende Ringe im Stil der Apple-Watch-Aktivitätsringe (außen Autarkiegrad grün, innen Eigenverbrauchsquote blau), zeigen direkt den heutigen Wert; Klick öffnet ein Panel mit den vier Zeiträumen (Tag/Monat/Jahr/Gesamt, Monat/Jahr/Gesamt laden bei Bedarf nach). Autarkiegrad = Anteil des Hausverbrauchs ohne Netzbezug, Eigenverbrauchsquote = Anteil der PV-Erzeugung, der nicht eingespeist wurde. Fehlt eine Quelle (PV-, Netz- oder Hauslast-Leistung), bleibt die jeweilige Quote leer statt eines erfundenen Werts. Auch in der eigenständigen Webseite (IPSView/Browser) nutzbar.

## 0.9.65-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: der "Kumuliert"-Toggle steht jetzt in derselben Zeile wie Gesamtertrag/Spezifischer Anlagenertrag statt in einer eigenen Zeile darunter, mit deutlich größerem Abstand zum Knopfpaar, damit er trotzdem klar als eigenständiger Schalter abgesetzt wirkt (Dietmars Wunsch).

## 0.9.64-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Monatswert und kumulierte Summe stehen nicht mehr nebeneinander in oder neben derselben Zelle - nach mehreren gescheiterten Anläufen (Abstand, eigene Spalten) jetzt ein echter Schalter "Kumuliert", der pro Zelle umschaltet, welcher Wert angezeigt wird (Dietmars Wunsch). Bewusst als EIN/AUS-Toggle mit eigener Optik, nicht als zweites, sich ausschließendes Knopfpaar wie Gesamtertrag/Spezifischer Anlagenertrag.

## 0.9.63-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Monatswert und kumulierte Spalte rücken enger zusammen (reduziertes Innen-Padding auf der Berührungsseite), der volle Zellenabstand bleibt nur zwischen zwei Monaten erhalten - vorher verschwamm die Monatsgrenze (Dietmars Fund). Monatsname im Tabellenkopf steht jetzt zentriert über beiden Spalten statt rechtsbündig fast nur über der Kumuliert-Spalte.

## 0.9.62-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Monatswert und kumulierte Summe stehen jetzt in zwei eigenen Tabellenspalten statt als zwei Zahlen in derselben rechtsbündigen Zelle (Dietmars Wunsch, nachdem mehr Abstand allein die "Verformungen" nicht löste) - jede Spalte richtet sich unabhängig rechtsbündig aus, Januar bleibt ohne Extra-Spalte.

## 0.9.61-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: mehr Abstand zwischen Monatswert und kumulierter Zahl (Dietmar: "Verformungen bei der Rechtsbündigkeit der Monatswerte" - je nach Länge der kumulierten Zahl rückten beide unterschiedlich eng zusammen, das wirkte wackelig).

## 0.9.60-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: statt die Medaillen noch fetter zu machen (0.9.59, wieder zurückgenommen), sind jetzt die normalen Werte dünner (300) - Gold/Silber/Bronze bleiben bei 700, der Kontrast entsteht über die Differenz statt über immer stärkere Fettung (Dietmars Wunsch).

## 0.9.59-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Fettung des Siegertreppchens (700) hob sich laut Dietmar zu wenig vom normalen Text (400) ab - auf 800 erhöht, gilt jetzt auch für die kumulierten Medaillenwerte (waren trotz Farbe noch im dünnen Grundgewicht).

## 0.9.58-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Silber-Farbe im Siegertreppchen (#c7ccd1) war praktisch unsichtbar - lag fast auf Höhe der normalen Textfarbe, während Gold/Bronze als warme Töne deutlich abstachen (Fund Dietmar). Auf ein kühleres, deutlich sichtbareres Blaugrau geändert.

## 0.9.57-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: die Farbe des Siegertreppchens saß an der ganzen Zelle (`<td>`) statt am Wert selbst - die kumulierte Zahl (ein `<span>` innerhalb der Zelle) erbte dadurch die Rang-Farbe des Monatswerts, unabhängig von ihrem eigenen Ranking (Fund Dietmar: Feb 2022 wirkte bronze nur wegen des Monatswerts, Feb 2020 blieb trotz höherer Summe farblos). Beide Werte tragen jetzt ihre Rang-Farbe an einem eigenen Span, unabhängig voneinander.

## 0.9.56-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: Gold/Silber/Bronze-Markierung wieder da - diesmal nur als Farbe, ohne Emoji (Dietmars finale Fassung: "stört mehr wie dass sie bringen"). Getrennte Ranglisten für Monatswert und kumulierte Summe wie zuvor.

## 0.9.55-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: die Gold/Silber/Bronze-Markierung (0.9.53/0.9.54) wieder entfernt - störte laut Dietmar mehr, als sie brachte. Die kumulierte Jahressumme je Monatszelle (0.9.51/0.9.52) bleibt.

## 0.9.54-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: die kumulierte Jahressumme je Zelle bekommt ein EIGENES Gold/Silber/Bronze-Ranking, getrennt vom Ranking des reinen Monatswerts (ein Jahr kann im Monatswert vorn liegen und in der Summe zurückfallen, und umgekehrt - Fund Dietmar). Beim kumulierten Wert bewusst nur Farbe, keine Medaille.

## 0.9.53-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: die drei besten Jahre je Spalte (jeder Monat und die Summe) werden olympisch mit Gold/Silber/Bronze markiert - Farbe plus Medaillen-Symbol, damit es auch farbenblind erkennbar bleibt. Gleichstand teilt sich denselben Rang.

## 0.9.52-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: die kumulierte Jahressumme je Monatszelle stand untereinander mit dem Monatswert und kostete pro Zeile zu viel Höhe (Dietmars Korrektur direkt nach 0.9.51) - steht jetzt hintereinander in derselben Zeile, dezent kleiner dahinter.

## 0.9.51-beta.1 (2026-09-23)

- PVMonitor Jahresvergleich: jede Monatszelle zeigt ab Februar zusätzlich, dezent und kleiner darunter, die kumulierte Jahressumme bis zu diesem Monat (Dietmars Wunsch - auf einen Blick sehen, wo man im Jahr steht). Bricht bei der ersten Monatslücke im jeweiligen Jahr ab, statt darüber hinwegzutäuschen.

## 0.9.50-beta.1 (2026-09-23)

- PVMonitor: Reiter "Jahresvergleich" stand dauerhaft rot, obwohl die Tabelle Werte zeigte (Fund Dietmar). Die Reiterfarbe prüfte `lastData.energy.pv` - das ist die Tages-Energiereihe des PV-Reiters (Wochen-/Monatsansicht), nicht der Jahresvergleich; dieser Bezug war schon falsch, bevor der Reiter zuletzt robuster gemacht wurde. Prüft jetzt dieselbe Bedingung wie die Anzeige selbst (PV-Leistung aufgelöst oder Vorjahreswerte nachgetragen).

## 0.9.49-beta.1 (2026-09-21)

- Verbindungs-Statuszeilen: rein automatisch übernommene Zeilen (🔗) erscheinen grün (Label-Farbe 0x2E8B3D), gemischte und andere Zustände in Standardfarbe (Verbund-Konvention, EMS). Gilt für alle Formulare über `libs/FormStatus.php`.

## 0.9.48-beta.1 (2026-09-21)

- Quellenfelder nach der Verbund-Regel "Wert kommt automatisch: Eingabefeld ersetzen" (SUITE.md): Liefert eine Automatik einen Wert und ist das Feld leer, wird das Eingabefeld ausgeblendet und stattdessen eine Zeile "🔗 Größe: #ID Name (automatisch von Quelle)" gezeigt; eine eigene Angabe bleibt sichtbar (✏️), ohne Automatik erscheint das Feld mit ℹ️ "wird gebraucht". Der automatische Wert wird nie ins Feld geschrieben. Umgesetzt in PVMonitor (PV-/Batterie-/Netzleistung, Ladestand, PV-Prognose, Tibber), Forecast, Map, Topology, WPMonitor und Tile (PV-Prognose, Tibber). Bei mehreren Instanzen ohne Auswahl bleibt das Feld sichtbar (⚠️).

## 0.9.47-beta.1 (2026-09-21)

- Verbindungs-Statuszeilen (Verbund-Konvention) jetzt auch in PVMonitor (PV-/Batterie-/Netz-Leistung, Ladestand, EMS, PV-Prognose, Preiskurve - je Quelle mit Instanz/Variable, Herkunft und ⚠️/ℹ️-Folge, z. B. nicht im Archiv protokolliert), WPMonitor (Wärmepumpe mit übernommenen Werten, Heizkurven-/Bedienungsverfügbarkeit) und HeatSchema (erkannte Wärmepumpen).

## 0.9.46-beta.1 (2026-09-21)

- Formulare Forecast, Map, Topology und Tile (Tessie): live berechnete Verbindungs-Statuszeile nach der neuen Verbund-Konvention (SUITE.md "Verbund-Verbindungen im Formular sichtbar machen"). Sie nennt die gefundene Instanz (ID, Name, Zustand), ob ausgewählt oder automatisch erkannt, und die übernommenen Werte bzw. ⚠️/ℹ️ mit Grund und dem, was dann gilt. Bei mehreren Instanzen ohne Auswahl wird nicht geraten. Gemeinsame Hilfe `libs/FormStatus.php` sucht das Label rekursiv, auch innerhalb von Panels.

## 0.9.45-beta.1 (2026-09-21)

- PVMonitor Tagesplan: Der geplante Batterie-SOC wurde eine Viertelstunde zu früh gezeichnet - EMS liefert je Slot den SOC NACH dem Slot, das Dashboard hat ihn am Slot-Anfang eingetragen, die Linie stieg deshalb sichtbar vor dem Netzladen-Band (Fund Dietmar). Jetzt am Slot-Ende, auch im Szenarien-Reiter.
- PVMonitor Tagesplan: "Netz laden" (kräftiges Blau) und "Akku halten (Netzbezug)" (Limette) waren als Türkis/Blau kaum zu unterscheiden - neue, deutlich verschiedene Farben.

## 0.9.44-beta.1 (2026-09-20)

- PVMonitor Tagesplan: Tooltip zeigt den Restwert der Batterieenergie (EMS 0.60.0, `rw` je Slot, optional): "Akku geschont: Energie wird später bis 42 ct/kWh gebraucht, Bezug jetzt 22 ct/kWh". Nur bei Slots, die das Feld tragen.

## 0.9.43-beta.1 (2026-09-20)

- PVMonitor Tagesplan: Hinweis-Chip "Trockenlauf - Plan wird nicht ausgeführt" bzw. "Nur beobachtend" (EMS_GetCurrentDecision Vertrag 1.1: `dryRun`, `observeOnly`, `observeReason`; bei älterem EMS Rückfall auf den Statustext-Präfix), damit niemand glaubt, der Plan werde ausgeführt.
- PVMonitor Tagesplan: Ersparnis des Netzladens gegenüber dem Durchschnittspreis (EMS_GetDayPlan Vertrag 1.2, `windows[]`/`savingsEur`) - Summe je gewähltem Tag als Zeile unter dem Diagramm, je Ladefenster im Tooltip ("Ladefenster: ca. 0,63 EUR gespart ..."); Planzahl, kein Abrechnungswert, negativ als "Mehrkosten". Fehlt das Feld, erscheint nichts.

## 0.9.42-beta.1 (2026-09-20)

- WPMonitor als eigenständige Webseite (IPSView/Browser über den WebHook): Heizkurven- und Bedienungsdaten kamen nie an, weil dort das `requestAction()` des Symcon-Rahmens fehlt. Eigenes `requestAction()` fordert jetzt lesend über `?action=` nach (`heatingCurveLoad`, `operationsLoad`). Schreibende Aktionen (Heizkurve senden, Verschiebung, Bedienung) gehen bewusst nicht über den offenen WebHook - dort ist die Kachel nur Anzeige.

## 0.9.41-beta.1 (2026-09-20)

- PVMonitor als eigenständige Webseite (IPSView/Browser über den WebHook): Bilanz und Jahresvergleich blieben bei "Lade ..." stehen (Fund somm). Ursache: dort gibt es kein `requestAction()` des Symcon-Rahmens, alle nachgeforderten Daten (Bilanz, Jahresvergleich, Tagesplan, Energiebilanz je Zeitraum, weitere Tage, StromGedacht) kamen nie an. Die Seite bringt jetzt ein eigenes `requestAction()` mit, das über `?action=` am WebHook nachfordert. Bewusst nur lesend - Nachtragen/Konfiguration gehen nicht über den offenen WebHook.

## 0.9.40-beta.1 (2026-09-19)

- PVMonitor Jahresvergleich: Werte ab Sep 2025 fehlten komplett. Ursache: ein beschädigter Tagesdatensatz im Archiv (Zeitstempel mitten am Tag) ließ `AC_GetAggregatedValues` für jeden Zeitraum, der ihn enthält, FALSE liefern. Der Jahresvergleich fragt jetzt bei FALSE monatsweise, dann tageweise ab und rechnet einen einzeln scheiternden Tag aus den Rohwerten nach.

## 0.9.39-beta.1 (2026-09-19)

- PVMonitor: Jahresvergleich-Reiter ist jetzt immer sichtbar (wie der Strompreis-Reiter). Ohne aufgelöste PV-Leistungsvariable erklärt er den Grund und den Ausweg, statt zu verschwinden.

## 0.9.38-beta.1 (2026-09-19)

- PVMonitor: Jahresvergleich-Reiter blieb verschwunden, wenn die PV-Leistung nicht automatisch aufgelöst wurde (z. B. zweite InverterHub-Instanz neben der aktuellen). Die Automatik zählt jetzt nur Instanzen mit tatsächlich vorhandener PV-Leistungsvariable; genau ein Treffer genügt. Zusätzlich bleibt der Reiter sichtbar, sobald manuell nachgetragene Vorjahreswerte existieren.

## 0.9.37-beta.1 (2026-09-19)

- PVMonitor Tagesplan: Tooltip zeigt die geplante Schaltleistung je Viertelstunde (z. B. "Netz laden mit 24 kW"), aus `xsetW`/`gwModeLabel` von EMS_GetDayPlan (Vertrag 1.1, optional; fehlt es, bleibt alles wie zuvor).

## 0.9.36-beta.1 (2026-09-19)

- PVMonitor Tagesplan: kennt den neuen EMS-Plan-Modus op 8 "Akku halten (Netzbezug)" (türkis) - der frühere 0-W-Fall von op 5, bei dem nichts ins Netz geht und der lila "Einspeisen"-Balken irreführend war (Beobachtung Dietmar, EMS-Abstimmung). Zusätzlich bekommen die bisher namenlosen op 4 "Standby" und op 6 "Backup" einen Namen. Unbekannte op-Werte fallen unverändert auf grau "op N" zurück.

## 0.9.35-beta.1 (2026-09-19)

- WPMonitor: Verschiebe-Regler für die Heizkurve - senkrecht rechts neben dem Diagramm (Dietmars Vorgabe), -5 bis +5 K, gestrichelte Linie zeigt die verschobene Kurve. Nur im Verschiebe-Modus und nur für Heizen (im Direktmodus wäre derselbe Anlagenwert eine Vorlauf-Solltemperatur, dort wird nichts gesendet); Hinweis, wenn Regeln auf der HeishaMon-Platine den Wert überschreiben können (`boardRulesActive`). Rückmeldung per Nachlesen alle 3 s, nach 30 s "nicht bestätigt".
- WPMonitor: neue Seite "Bedienung" (HeishaMon-Vertrag 1.14, `HEISHA_GetOperations`/`HEISHA_SetOperation`): Flüsterbetrieb, Leistungsbetrieb, Urlaub (nur An/Aus - einen Urlaubstimer gibt es über HeishaMon nicht), Notbetrieb mit Bestätigungsdialog und rotem Punkt am Reiter, Warmwasser-Solltemperatur mit COP-Hinweis über 52 °C. Bedienelemente nur für Werte, die die Anlage tatsächlich meldet; Reiter bleibt ohne Vertrag ausgeblendet.

## 0.9.34-beta.1 (2026-09-18)

- WPMonitor: Die Reiterleiste blendet nach jeder Auswahl automatisch aus (Dietmars Wunsch); der Pfeil-Knopf holt sie zurück.

## 0.9.33-beta.1 (2026-09-18)

- WPMonitor Heizkurven-Editor, zwei Fehler beim Speichern (Fund Dietmar: "die Punkte werden beim Speichern nicht in die HeishaMon übertragen"): (1) Punktzuordnung war vertauscht - laut HeishaMon-Firmware gehört Vorlauf HOCH zu Außentemperatur TIEF (Beispiel target high 35/low 25, outside high 15/low -15 = (-15→35) und (15→25)), der Editor paarte tief/tief und sendete beim Ziehen die falschen Werte. (2) Nach dem Senden lud der Editor sofort neu und sprang auf die alten Werte zurück, weil HeishaMon Set-Befehle nicht quittiert und der neue Wert erst mit dem nächsten Datenzyklus zurückkommt - es wirkte, als wäre nichts übertragen worden. Jetzt zeigt er den gesendeten Stand, liest bis zu 6-mal im 4-Sekunden-Takt zurück und meldet "von der Wärmepumpe bestätigt" bzw. nach dem Zeitlimit "noch die alten Werte".

## 0.9.32-beta.1 (2026-09-18)

- WPMonitor/HeatSchema: Discovery kennt jetzt zusätzlich WPModbusHub, WPModbusHubGateway und SamsungEhs (heatpump-Vertrag 1.15, gleiche Form wie WPHub) - auf Bitte der WPHub-Sitzung, von Dietmar freigegeben. Beta-Quellen: nur SamsungEhs ist an echter Anlage bestätigt, WPModbusHub teilweise, das Gateway gar nicht. PowerID/EnergyID sind dort immer 0, es erscheinen nur Temperatur-/Statusfelder. Der Tile-Energiefluss bleibt unverändert (nur HeishaMon), der Heizkurven-Reiter weiter nur bei HeishaMon.

## 0.9.31-beta.1 (2026-09-18)

- WPMonitor Heizkurven-Editor: Außentemperatur-Bereich auf +45 bis -25 °C erweitert, damit auch Kühlen darstellbar ist; Vorlauftemperatur-Achse je Modus (Heizen 15-65 °C, Kühlen 0-40 °C), sonst lägen typische Kühl-Sollwerte unterhalb der Achse.

## 0.9.30-beta.1 (2026-09-18)

- WPMonitor Heizkurven-Editor: Außentemperatur-Achse horizontal gespiegelt (warm links, kalt rechts), Dietmars Wunsch.

## 0.9.29-beta.1 (2026-09-18)

- WPMonitor: Reitermenü jetzt exakt wie im PVMonitor - einklappbare Seitenleiste mit Pfeil-Knopf, Animationsstil (neue Instanzvariable "Reiterleisten-Animation"), Diagrammtitel aus dem aktiven Reiter, Reiter ohne Quelle ausgeblendet. Vorher nur eine schlichte Knopfleiste (Abweichung von Dietmars Vorgabe "exakt analog zum PV Monitor").
- WPMonitor Heizkurven-Editor: füllt jetzt die Kachel (statt kleiner Grafik in leerer Fläche), Gitter mit Achsentiteln, Flächenverlauf unter der Kurve, gestrichelte Verlängerung über die Ankerpunkte hinaus, Wertepillen an den Punkten; Heizkreis-/Heizen-Kühlen-Umschalter im Stil der PV-Monitor-Unterreiter. Ein periodischer Refresh holt die Verlauf-Ansicht nicht mehr in den Heizkurven-Reiter zurück.

## 0.9.28-beta.1 (2026-09-18)

- Tile/PVMonitor `PeriodEnergyCounter()`: Bei einer Archivlücke um Tagesbeginn suchte der Referenzpunkt-Fallback bisher ab Unix-Epoche 0 statt innerhalb des angefragten Tages - konnte dabei einen völlig veralteten Archivpunkt erwischen und einen Fantasiewert erzeugen (53,3 statt echter ~0,011 Mio. kWh bei Solarpark Albersboesch, dessen Archiv genau zwischen gestern Abend und heute 07:03 Uhr eine Lücke hatte). Sucht jetzt nur noch innerhalb des Tagesfensters, explizit chronologisch sortiert; fehlt auch das, bleibt der Tag ehrlich ohne Wert statt zu raten (Gegenprüfung MeterHub-Sitzung direkt am Rohzähler).

## 0.9.27-beta.1 (2026-09-18)

- Tile: `collapseToSingleGrid()` kollabiert nicht mehr pauschal jeden zweiten Netzknoten - nur noch verzögerte/Abrechnungs-Zweitmessungen desselben Anschlusses (`latency==='delayed'`/`authority==='billing'`). Bei Solarpark Hofweier verschwand dadurch "NAP Albersboesch" (ein zweiter, physisch eigenständiger Netzanschlusspunkt) komplett aus dem Energiefluss (Fund Dietmar, nach MeterHub-Bericht). Mehrere echte, unabhängige NAPs erscheinen jetzt gleichzeitig als eigene Knoten.

## 0.9.26-beta.1 (2026-09-18)

- Verbundweit (Tile/PVMonitor/WPMonitor/Forecast): Die Archiv-Plausibilitätsgrenze `IMPLAUSIBLE_POWER_W` war unausgesprochen selbst anlagenspezifisch (1 MW, gedacht für Heim-/Kleingewerbe-Anlagen) - bei Solarpark Hofweier (live legitim >1 MW) verwarf sie reihenweise echte Messwerte und ließ die Leistungskurve als Trapezform statt der echten, glatten Kurve erscheinen (Fund MeterHub-Sitzung). Auf 50 MW angehoben - fängt den ursprünglichen Defektwert (261.554.185 W, Modbus-TID-Bug) weiterhin klar ab, verwirft aber keine reale Anlage mehr.

## 0.9.25-beta.1 (2026-09-18)

- Tile Geräte-Detailseite: "Netzbezug/Einspeisung an diesem Tag" nutzt jetzt bevorzugt den echten kumulativen Energiezähler (energyImportID/energyExportID), statt die 5-Minuten-Leistungsreihe zu integrieren - bei Solarpark Hofweiers NAP-Instanz wich die reine Leistungsintegration um Faktor ~5,75 vom echten Zählerstand ab (787,8 statt 4.531,2 kWh, Fund MeterHub-Sitzung). Leistungsintegration bleibt Rückfall für Quellen ohne eigene Energiezähler-Felder (z. B. reine InverterHub-PV/Batterie).

## 0.9.24-beta.1 (2026-09-18)

- WPMonitor Heizkurven-Reiter: Statustext nach dem Übernehmen von "Übernommen" auf "Gesendet - Wärmepumpe bestätigt Sollwert-Änderungen nicht" korrigiert - HeishaMon quittiert MQTT-Set-Befehle nicht, `true` bedeutet nur "Nachricht raus", nicht "von der Anlage übernommen" (Klarstellung von HeishaMon).

## 0.9.23-beta.1 (2026-09-18)

- WPMonitor: neuer Reiter "Heizkurven" - grafischer Zwei-Punkt-Editor (Außentemp → Vorlauftemp) für bis zu 2 Heizkreise, getrennt nach Heizen/Kühlen, zum Ziehen im Diagramm mit "Übernehmen"-Knopf. v1 nur gegen HeishaMon (einziges der vier Wärmepumpen-Quellmodule mit geprüftem Lese-/Schreibweg, per Verbundabstimmung mit HeishaMon/WPHub festgelegt), defensiv per `function_exists()` geprüft - Reiter erscheint automatisch, sobald HeishaMon `HEISHA_GetHeatingCurve`/`HEISHA_SetHeatingCurve` liefert. Erster Schreibzugriff dieser Kachel überhaupt (neue `RequestAction()`).

## 0.9.22-beta.1 (2026-09-17)

- PVMonitor: Versteckter Szenarien-Reiter jetzt auch mit Highcharts nutzbar (Dietmars Normal-Engine), nicht mehr nur mit ECharts - Serienaufbau in `scenarioSeriesData()` engine-neutral herausgezogen, `renderScenariosHighcharts()` als Pendant ergänzt.

## 0.9.21-beta.1 (2026-09-17)

- PVMonitor: `EMS_SimulateDayPlanScenarios()`-Aufruf im versteckten Szenarien-Reiter fehlgeschlagen ("Too few arguments... exactly 2 expected") - der dokumentierte Default `$ibnDaten = []` griff live nicht, das leere Array muss explizit mitgegeben werden. Reiter blieb dadurch komplett leer.

## 0.9.20-beta.1 (2026-09-17)

- PVMonitor: Versteckter Entwickler-Reiter "Szenarien" (EMS_SimulateDayPlanScenarios, EMS 0.43.2) - vergleicht den simulierten Tagesplan unter verschiedenen hypothetischen Inbetriebnahme-Daten (unterschiedliche EEG-Rechtslage, z. B. Solarspitzengesetz) übereinandergelegt, mit Vergütung/Einspeisegrenze/§51-Pflicht je Szenario. Nur per Skript aktivierbare, NICHT im Formular sichtbare Property `DevScenarioCompare` - für Dietmars eigene Entwicklungsprüfung, kein Bestandteil des normalen Funktionsumfangs für andere Nutzer.

## 0.9.19-beta.1 (2026-09-17)

- PVMonitor: `DayBalanceCurve()` (Bilanz-Reiter) und `FlowComponents()` (Energiebilanz + Bilanz-Totale) lasen PV-/Batterieleistung bisher direkt aus `IHUB_GetFunctions()`, statt `PvPowerID()`/`BatPowerID()` aufzurufen - eine manuell gewählte Alternativ-Variable (z. B. SolarEdges "PV-Erzeugung (berechnet)" gegen die PV+Batterie-Vermischung des rohen Registers) wurde dadurch ignoriert. Zeigte sich als nächtliche Phantom-Erzeugung/-Direktverbrauch aus dem rohen PV+Batterie-Signal (Fund somm).

## 0.9.18-beta.1 (2026-09-16)

- PVMonitor: Der Strompreis-Reiter zeigte den Netzbezug (15-Minuten-Balken) bisher nur an, wenn zusätzlich eine Preiskurve (Tibber/Börsenpreis) vorlag - der Netzbezug kommt aber aus einer eigenen, preisunabhängigen Quelle (GridPowerID). Ohne Preisquelle erscheint jetzt trotzdem das Diagramm mit dem Netzbezug allein, statt des leeren Hinweistextes.

## 0.9.17-beta.1 (2026-09-16)

- PVMonitor: Der Strompreis-Reiter blieb bisher komplett unsichtbar, solange weder Tibber Grid Rewards noch NRG-Stack Börsenpreis installiert war - Nutzer wussten dadurch gar nicht, dass es das Feature gibt (Fund somm: "da fehlt mir wohl ein ganzes Modul"). Reiter ist jetzt immer sichtbar und zeigt ohne Preisquelle den bestehenden Hinweistext statt des Diagramms.

## 0.9.16-beta.1 (2026-09-16)

- Tile: `collapseToSingleGrid()` berücksichtigt jetzt die "Anzeigen"-Einstellung bei mehreren Netzknoten-Kandidaten. Vorher konnte ein vom Nutzer ausgeblendetes, aber "echtzeitfähig" bewertetes InverterHub-Netzfeld den Primärknoten-Platz vor einer sichtbaren manuellen EVU-Zähler-Variable gewinnen - der gewählte Primärknoten fiel dann selbst der Sichtbarkeitsfilterung zum Opfer, die Kachel zeigte am Ende gar keine Netz-Bubble mehr (Fund sirkentucky, zwei InverterHub-Instanzen + manueller EVU-Zähler).

## 0.9.15-beta.1 (2026-09-16)

- Tile: Der periodische Kosten-Ticker am Netz-Knoten (wechselt alle 4 s zwischen Watt und €/h) rief nach dem Textwechsel `fitTextWidth()` nicht mehr auf - die Breitenbeschränkung blieb vom letzten regulären Update stehen, der längere „€/h“-Text lief dadurch unbeschränkt breit, der kürzere „W“-Text danach sichtbar zusammengestaucht (Dietmars Fund: "verzieht die Schrift ... in die Breite und wird dann wieder schmäler").

## 0.9.14-beta.1 (2026-09-16)

- PVMonitor Strompreis-Reiter: Erklärtext für das rote Negativpreis-Band ergänzt - steht jetzt neben der Quellenangabe unter dem Diagramm ("rot hinterlegt: negativer Börsenpreis (§ 51 EEG, keine Einspeisevergütung)"), Dietmars Wunsch nach dem Label-Fix.

## 0.9.13-beta.1 (2026-09-16)

- PVMonitor Strompreis-Reiter: Börsenpreis nicht mehr auf 2 Nachkommastellen gerundet, bevor er ans Diagramm geht - eine winzig negative Viertelstunde (z. B. -0,001 ct/kWh) wurde dadurch als `-0.0` an JavaScript übergeben, wo `-0 >= 0` wahr ist, und fiel fälschlich aus der roten Negativpreis-Markierung (§ 51 EEG) raus (Fund Börsenpreis-Sitzung).
- PVMonitor Strompreis-Reiter (Highcharts): Der Erklärtext "Zeitbereich ohne Bezugsdaten!" landete an vergangenen Tagen mit negativen Börsenpreisen fälschlich auf dem roten Negativpreis-Band statt auf dem grauen Archiv-Nachlauf-Band, weil beide Bänder im selben Array standen und der Text immer auf das erste Element gezeichnet wurde (Fund Börsenpreis-Sitzung, nach Dietmars Screenshot vom 01.05.2026).

## 0.9.12-beta.1 (2026-09-15)

- NRGDashboardForecast: Hinweis im "Wozu dieses Modul?"-Panel ergänzt, dass die Kachel auf dem Prognose-Modul als Datenquelle basiert und dieses nicht deinstalliert werden sollte, solange die Kachel genutzt wird (spiegelbildlich zu Prognoses eigenem Hinweis auf NRGDashboard, abgestimmt nach einer Nutzerrückfrage im Forum, ob eines der beiden Module gelöscht werden könne).

## 0.9.11-beta.1 (2026-09-15)

- Feedback-Panel jetzt 1:1 wie bei MeterHub aufgebaut: eigener "Zum Forums-Thread"-Knopf (Button mit `echo`+`link`) statt eines reinen Link-Text-Labels.

## 0.9.10-beta.1 (2026-09-15)

- Forum-Thread ist live: der bisherige GitHub-Verweis im Feedback-Panel aller 7 Module zeigt jetzt auf den echten [Symcon-Forum-Thread](https://community.symcon.de/t/modul-nrg-stack-dashboard-energiefluss-kachel-3d-karte-verlaufs-charts-fuer-den-ganzen-verbund/144394).

## 0.9.9-beta.1 (2026-09-14)

- **Store-Checkliste Punkt 13:** `ResetTour()` gibt in allen 7 Modulen jetzt eine sichtbare Rückmeldung.
- Fix: Haus-Bilanz summierte bisher nur den ersten gefundenen PV-/Batterie-Knoten statt aller — bei unverschachtelten Mehrfach-Wechselrichtern (Solarpark) zeigte "Haus" dadurch teils mehrere Megawatt Fehlanzeige.
- **Verbund-Muster "geteiltes Ausblenden über Geschwister-Instanzen":** "Was ist Neu"/den Store-Review-Hinweis muss man bei mehreren Instanzen desselben Moduls nur noch einmal wegklicken, danach strukturell gegen Ping-Pong abgesichert (getrennte Apply-/Propagate-Methoden statt Laufzeit-Flag, `try/catch(\Throwable)` statt `@`).
- Knoten im Energiefluss/Topologie/Map werden innerhalb ihrer Gruppe jetzt natürlich nach Label sortiert.
- Bei Anlagen ohne echtes Hausverbrauchsgerät (z. B. reine Erzeugungsparks) steht "Netz" jetzt oben mittig statt an letzter Stelle.
- Die Mittelpille heißt "Saldo" (mit Delta-Symbol) statt "Haus", wenn kein echtes Hausgerät vorhanden ist; Wertetext bekommt dieselbe Breitenanpassung wie Name/Untertitel.
- **Store-Checkliste Punkt 12:** eine Namensnennung im News-Text wurde entpersonalisiert.
- Börsenpreis-Quellenangabe um die neuen Quellen `entsoe` (EPEX Spot/ENTSO-E) und `tibber` (Tibber-Preisübersicht) ergänzt.
- **Store-Checkliste Punkt 0:** neues "👋 Wozu dieses Modul?"-Panel ganz oben im Formular, einmalig dismissible, in allen 7 Modulen.
- EMS-Begründungs-Badge (Automatik-Statuszeile unten in der Energiefluss-Kachel) überarbeitet: Position/Breite mehrfach nachjustiert, Höhe und Optik an die beiden Nachbar-Badges (Status/Diagnose) angeglichen.
- **Store-Checkliste Punkte 4+5:** "🧡 Über dieses Modul" (Lizenz/Spenden) ergänzt, Forum/GitHub-Hinweis auf ein eigenes, dismissibles Panel umgestellt.
- Einführungs-Touren (PVMonitor Strompreis-Reiter, WPMonitor, HeatSchema) um fachlich von Börsenpreis/WPHub/HeishaMon geprüfte Erklärungen ergänzt (Day-Ahead-Mechanik, § 51 EEG, COP-Grenzen, Verdichterfrequenz, ΔT Vor-/Rücklauf).

## 0.9.8-beta.1 (2026-09-13)

- Veraltete Messungen (`lastSeenAt`) zeigen jetzt "Keine aktuelle Messung" statt einer eingefrorenen 0-W-Anzeige (Tile, WPMonitor, HeatSchema; Frische-Schwelle `max(900 s, 3× pollInterval)`).
- Einspeisevergütung wird automatisch aus `EMS_GetPlantInfo` übernommen.
- **Store-Regel 9b:** deutsche Datumsformate (TT.MM.JJJJ) und echte Umlaute statt ue/ae/oe/ss.
- **Store-Checkliste Punkt 9c:** alle `ReadProperty`/`ReadAttribute`-Lesezugriffe typsicher gecastet.
- Börsenpreis (`SPOT_GetPriceCurve`/`SPOT_GetPriceHistory`) im PVMonitor-Strompreis-Reiter integriert, negative Viertelstunden markiert.
- Ladesitzungen: Kosten je Sitzung in der Wallbox-Detailseite, mit echtem Bezugspreis (`EMS_GetPurchasePriceHistory`) und EMS-Einstandspreis für den Batterieanteil bewertet; bei Sammelknoten aus der Summe der Mitglieder; liest Netz/PV/Batterie aus der archivierten statt der live aktiven Quelle.
- Einträge mit `duplicateOf` (ChargerHub/OCPPHub-Vertrag 1.4) werden beim Discover verworfen.
- **Store-Regel 9g:** mehrtägige Archivabfragen laufen jetzt tageweise (Ladesitzungen) bzw. ab 2 Tagen über die Stundenstufe (PVMonitor-Energiebilanz) statt an der 50.000-Werte-Grenze zu reißen.

## 0.9.7-beta.1 (2026-09-12)

- Partnermodul-Erkennung (Tibber u. a.) findet bei mehreren installierten Instanzen automatisch die eine aktive, statt bei mehreren Treffern aufzugeben.
- Netzknoten zeigt Bezug als Kosten und Einspeisung als Erlös statt nur der reinen Leistung.
- MeterHub-Netzleistung wird auf die Kachel-Vorzeichenkonvention umgerechnet (+ = Einspeisung).
- Fluss-Tempo-Skalierung bis 100 MW, Leuchtschein skaliert mit.
- Fix: ein leerer Discover()-Fund direkt nach einem Modul-Reload überschrieb den Geräte-Cache nicht mehr fälschlich.
- MeterHub-Diagnose (`MHUB_GetDiagnostics` 1.0) im Gesundheits-Panel der Kachel.

## 0.9.6-beta.1 (2026-09-11)

- **Aufschachteln (Ebene 1):** Mitglieder eines Sammelknotens werden ausgeblendet statt doppelt gezählt; genau ein Netzknoten mit stabilem Ausblende-Schlüssel; Kernknoten unter einem gleichfunktionalen Sammelzähler werden ausgeblendet; Gruppen werden vor der Netzknoten-Zusammenführung aufgelöst; ein Sammelzähler wird nie als doppelte Messung gefaltet.
- Mitgliederzahl-Badge zeigt die echte Zahl auch ab Ebene 2 statt nur "›".
- Symbol des Sammelknotens erscheint in der Mittelpille, mit Namens-Rückfall.
- Fix: eine breite Mittelpille schrumpft im inaktiven Zustand nicht mehr gleichmäßig verzerrt.
- Aktivitätsschwelle auf 5 W statt 20 W gesenkt.
- Fix: rein dekorative Elemente fingen Klicks ab — Klickbereich ist jetzt exakt der sichtbare Kreis.
- Zuschachteln-Ring läuft jetzt gegen den Uhrzeigersinn.
- Kein Textauswahl-Kontextmenü mehr beim langen Druck auf Tablets.
