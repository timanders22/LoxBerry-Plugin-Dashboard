# LoxBerry-Plugin: Dashboard-Designer

Liest die Struktur des **Loxone Miniservers** aus und baut daraus per
Drag-and-Drop moderne Kachel-Dashboards, die sich auf jedem Tablet ohne
Loxone-App aufrufen lassen.

> **Fassung 0.9.58 — Anmeldung und Befehle sind am Gerät gemessen.** Am
> 07.09.2026 an einem Miniserver mit Firmware 17.2.8.28 nachgemessen:
> Anmeldung (Hashverfahren des Benutzers SHA1), Wiederanmeldung mit
> gespeichertem Token, die Strukturdatei (666 Bausteine, 3610 Zustände), der
> HTTP-Rückfall `jdev/sps/io/<uuid>/state` und die **Wirkung der
> Kachel-Befehle** (an einer Steckdose über den Endpunkt geschaltet, nach 1 s
> im Abbild, Ausgangszustand wiederhergestellt; vier Gegenproben abgewiesen). Alles Übrige ist gegen
> eine Attrappe gemessen, die streng nach den Loxone-Dokumenten gebaut ist.
> Deshalb 0.9.13 und nicht 1.0.0. Was ungeprüft bleibt, steht unten unter
> *Was ungeprüft bleibt* — vollständig und ohne Beschönigung.
>
> **Wer 0.9.12 oder älter installiert hat, sollte aktualisieren.** Die
> Farbkachel konnte bis dahin **überhaupt nicht schalten**: der letzte von
> vier Zeichenvorräten kannte weder Klammer noch Komma, und `hsv(240,100,80)`,
> `temp(80,4000)` und `lumitech(80,4000)` starben unmittelbar vor dem
> Absenden mit „Das ist kein gueltiger Befehl." — einer Meldung, die nach
> einem Fehler des Anwenders klingt. Dazu löste eine Szene hinter einer
> unsichtbaren Kachel die **falsche** Szene aus. Beides steht auf der
> Release-Seite zu `v0.9.13`.

## Neu in 0.9.58

- **„Verbindung zum Miniserver verloren“ kommt erst nach 10 Minuten ohne Werte**, zur selben Zeit wie im Healthcheck. Bisher meldete das Plugin jeden Abriss sofort an SignalBot, auch wenn die Verbindung nach fünf Sekunden wieder stand, und ebenso den ersten vergeblichen Versuch nach einem Neustart des LoxBerry. Liefert der HTTP-Rückfall Werte, kommt keine Meldung; nach einem gemeldeten Ausfall gilt die Verbindung damit als wieder da, und ein weiterer Ausfall wird erneut gemeldet.
- **Tafeln nach einem Neustart:** Eine Tafel gilt frühestens als still, wenn der Dienst selbst länger als 5 Minuten läuft. Bisher meldete das Plugin nach einem längeren Stillstand oder Update jede benannte Tafel als ausgefallen und kurz darauf als zurück.
- „Wieder da“ kommt nur noch, wenn die Störung vorher gemeldet wurde.
- Wer die Meldungen an SignalBot einschaltet, während der Dienst läuft, bekommt schon die nächste Störung gemeldet; bisher fehlte die erste. Besteht beim Einschalten schon eine Störung, kommt ihre Meldung einmal: nach 10 Minuten für den Miniserver, nach 5 Minuten für eine Tafel. Dasselbe gilt für einen einzelnen Haken und für einen Miniserver, der vom ersten Start an nicht erreichbar ist.
- **Ansagen und SignalBot:** Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus.
- **Dienst angehalten:** Wer den Dienst im Reiter *Einstellungen* anhält und später wieder startet, bekommt eine Störung, die dann noch besteht, neu gemeldet. Bisher blieb sie still, oder es kam eine Entwarnung zu der alten Störung.
- **Zwei Tafeln mit demselben Namen:** Fällt eine davon aus, meldet das Plugin den Namen jetzt als ausgefallen, in der Tafelliste, im Reiter *Test*, über MQTT und an SignalBot. Bisher verdeckte die andere Tafel den Ausfall. Es zählt, wer mindestens eine halbe Stunde neben der anderen lief; ein kurz geöffnetes Telefon oder ein ausgetauschtes Tablet löst nichts aus.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist, auch „Wieder da“. Bisher ging sie verloren.
- **LoxBerry gerade überlastet:** Nimmt der LoxBerry eine Nachricht an SignalBot nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin in wachsendem Abstand erneut, auch nach einem Neustart. Bisher ging die Meldung dann verloren.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 0.9.57

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet: läuft der Dienst, wie alt sind die letzten Werte, fehlt eine Pflichtangabe, ist das MQTT-Gateway bereit. Zu sehen ist das in LoxBerry unter *Healthcheck*. Fehlende Haken im MQTT-Gateway V2 sind dort nur ein Hinweis.
- Lässt sich der Dienst nicht starten, meldet der Healthcheck das als Fehler und nicht als „angehalten“.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück. Ein inzwischen angehaltener Dienst bleibt dabei aus.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 0.9.56

- **Neu – Kachel „Schaubild“:** Eine Kachel zeigt das Schaubild eines anderen Plugins auf demselben LoxBerry, zum Beispiel den Energiefluss, das Fahrzeug von oben oder den Strompreis. Angeboten werden im Designer alle installierten Plugins mit einem Reiter „Schaubild“ und je Plugin die einzelnen Bilder. Die Kachel zeigt nur an; geschaltet wird weiter im Plugin selbst.
- **Neu – größere Kacheln:** Neben den bisherigen Größen gibt es für Schaubilder 3x1 bis 6x3.
- **Neu im Designer – Raster und „Lücken schließen“:** Die Vorschau zeigt das Raster der Tafel mit Hilfslinien. „Lücken schließen“ ordnet die Kacheln so um, dass möglichst wenige Felder leer bleiben; gespeichert wird erst mit „Speichern“.
- **Neu – Reiter „Schaubild“:** Er zeigt je Tafel, ob sie sich meldet und welche Seite offen ist, dazu die Kacheln je Seite. Helligkeit, Seite, Ruhebild und Wecken lassen sich dort bedienen, sobald „Regler im Schaubild dürfen schalten“ angehakt ist (ab Werk aus); bis dahin zeigt ein Probelauf, was gesendet würde.
- **Neu – Zertifikat des Miniservers:** Ist die Verbindung zum Miniserver verschlüsselt, prüft der Dienst jetzt dessen Zertifikat: anerkannte Stelle und Loxone-Name des Miniservers. Lässt es sich nicht prüfen, verbindet er wie bisher und meldet es im Protokoll und im Reiter *Test*. Wer das nicht will, wählt unter *Einstellungen* → *Verbindung zum Miniserver* „verschlüsselt, nur mit geprüftem Zertifikat“; dann verbindet der Dienst in diesem Fall nicht.
- **Berichtigt:** Der Hinweis unter dieser Auswahl nannte das Zertifikat des Miniservers selbstsigniert. Miniserver mit Loxone-Fernzugang tragen ein Zertifikat einer anerkannten Stelle.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.

## Neu in 0.9.55

- **Behoben – Reihenfolge der Befehle:** Warteten mehrere Befehle gleichzeitig, arbeitete der Dienst sie in zufälliger Reihenfolge ab; aus „aus“ und dann „ein“ konnte „aus“ als letzter Befehl werden. Jetzt gilt die Reihenfolge, in der sie kamen.

## Neu in 0.9.54

- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.

## Neu in 0.9.52

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *Einstellungen* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` bzw. `haus_bereiche.py` im Dienst.
- **Statusmeldungen an SignalBot (Entscheidung des Hausherrn 24.11.2026), ab Werk aus:** Im Reiter Einstellungen gibt es den Block „Meldungen an SignalBot“. Eingeschaltet meldet das Plugin unter `haus/meldung/dashboard` an das Plugin SignalBot (gemeinsames Modul `meldung.php`), wenn der Dienst die Verbindung zum Miniserver verliert und wenn sie wieder steht, und wenn sich eine benannte Tafel länger als 5 Minuten nicht meldet und wenn sie sich wieder meldet – je Wechsel einmal, je Anlass abwählbar. Dieselbe Meldung höchstens einmal in der eingestellten Sperrzeit (ab Werk 60 Minuten), insgesamt höchstens 10 je Stunde. Nötig ist SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“; der Knopf „Testmeldung senden“ prüft den Weg.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 0.9.51

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 0.9.50

- **Neu – Kachel „Textbefehl“ (Alexa NG, ab Werk aus):** Eine Kachel ohne Loxone-Baustein, im Designer über den Knopf „+ Textbefehl“ angelegt (wie die Szene, Vorgabegröße 2x1). Ein Tippen auf „Auslösen“ lässt Alexa NG auf diesem LoxBerry einen dort freigegebenen Textbefehl ausführen (Alexa NG ab 1.0.20, `aktion=textbefehl`), als hätte jemand den Satz zum Echo gesagt. Die Kachel trägt `textbefehl` (den Namen aus der Liste „Freigegebene Textbefehle“ von Alexa NG: Kleinbuchstaben, Ziffern und `_`, höchstens 40 Zeichen) und wahlfrei `geraet` (einen Echo aus der Geräteliste von Alexa NG; leer heißt Standardgerät von Alexa NG). Der Designer bietet beides als Auswahlliste an, gelesen aus Alexa NG; ohne Alexa NG sagt er das in einem Satz und nimmt Name und Echo als Text.
- **Neu – Einstellung „Textbefehle von Alexa NG auf Kacheln erlauben“ (ab Werk aus):** Ohne den Haken geht nichts an Alexa NG, und die Kachel zeigt „Textbefehle sind ausgeschaltet“. In Alexa NG muss zusätzlich „Textbefehle aus Loxone annehmen“ eingeschaltet sein.
- **Wie gesendet wird:** Das Tablet ruft den Endpunkt des Dashboards auf (`aktion=textbefehl&seite=…&kachel=<Nr>` mit dem Tafel-Token; Schalten muss erlaubt sein, die PIN der Seite gilt – wie bei der Szene). Der LoxBerry liest bei jedem Druck Aktionstoken, Freigabeliste, den Haken „Textbefehle aus Loxone annehmen“ und die Geräteliste aus den Dateien von Alexa NG (der Ordner aus der Plugin-Datenbank, so wie die Plugins mit Sprachmodul einander finden) und sendet per POST an `http://127.0.0.1:<Webport>/plugins/<ordner>/index.php`, das Token im Rumpf, nie in einer Adresse. Das Token steht nie in der Antwort an das Tablet, in einer Nutzlast, im Designer, im Protokoll, in `seiten.json` oder in der Sicherung. Fehlt Alexa NG, fehlt ihr Aktionstoken, sind Textbefehle dort aus oder ist der Name nicht freigegeben, wird nichts gesendet.
- **Rückmeldung auf dem Tablet:** eine Blase mit „Alexa NG hat den Textbefehl ausgeführt.“ oder dem Grund in Klartext (zum Beispiel Stundengrenze, nicht bei Amazon angemeldet, unbekannter Echo, gesperrt, Alexa NG fehlt, ausgeschaltet). Derselbe Textbefehl an denselben Echo binnen 5 s geht nicht ein zweites Mal hinaus („Eben schon gesendet“); läuft gerade ein anderer, wird der zweite abgewiesen statt zu warten, und die Kachel nimmt bis zur Antwort keinen zweiten Druck an. Antwortet Alexa NG nicht binnen 25 s, sagt die Blase, dass offen ist, ob der Textbefehl ausgeführt wurde. Leitet der Webserver des LoxBerry auf https um, sendet diese Fassung nicht und sagt es.
- **Speichern:** Ist Alexa NG da und nimmt Textbefehle an, muss der Name freigegeben sein und ein angegebener Echo in ihrer Geräteliste stehen; sonst weist der Designer die Kachel ab, markiert das Feld, und nichts wird gespeichert. Fehlt Alexa NG, ist ihre Konfiguration unlesbar, sind Textbefehle dort aus, fehlt ihr Aktionstoken, hat sie ihre Geräteliste noch nicht geholt oder ist der Haken hier aus, wird gespeichert, und je Lage nennt ein Satz alle betroffenen Kacheln.
- **Reiter Test:** neue Prüfzeile „Textbefehle über Alexa NG?“: aus (grau); Alexa NG fehlt, unlesbar, ohne Aktionstoken, ausgeschaltet, Textbefehle dort aus, keiner freigegeben oder eine Kachel nennt einen nicht freigegebenen Namen (Kreuz); sonst Haken mit der Zahl der freigegebenen Textbefehle. Sie liest nur Dateien und löst nichts aus.
- **Geändert – fremde Schlüssel einer Seite und eines Szenenschritts werden genannt statt still entfernt:** wie bei den Kacheln verworfen und in demselben einen Satz genannt („Schlüssel nicht übernommen, weil diese Fassung sie nicht kennt: Seite „A“: …; Seite „A“, Kachel 1, Schritt 1: …“). Bekannt sind bei der Seite `schluessel`, `name`, `spalten`, `pin` und `kacheln`, beim Schritt `uuid` und `befehl`.
- **Geändert – unbekannte Schlüssel einer Kachel werden genannt statt still entfernt:** Trägt eine Kachel einen Schlüssel, den diese Fassung für ihre Kachelart nicht kennt, wird er verworfen und mit Seite, Kachel und Namen gemeldet; die Kachel und alle übrigen Angaben werden gespeichert. Das gilt für jede Kachelart gleich, auch für die Kachel Abfahrt. Bekannt sind `uuid`, `titel`, `kachel`, `groesse`, `sichtbar` und `symbol`, bei der Szene dazu `schritte`, bei der Kachel Textbefehl `textbefehl` und `geraet`. Bis 0.9.49 fiel ein solcher Schlüssel bei Baustein-Kacheln und Szenen ohne Hinweis weg, und eine Kachel Abfahrt mit einem fremden Schlüssel wurde abgewiesen, ohne dass etwas gespeichert wurde. Eine ältere `seiten.json` und die Sicherung einer Vorfassung bleiben damit speicherbar und zurückspielbar.
- **Unverändert:** Ein ungültiger Wert eines bekannten Schlüssels weist die Seite weiter ab, und nichts wird gespeichert, etwa die Größe `9x9` oder eine UUID an einer Kachel Abfahrt.
- **Wo die Meldung erscheint:** im Designer nach dem Speichern oben in der Meldung, in einem Satz für alle betroffenen Seiten, Kacheln und Schritte („Schlüssel nicht übernommen, weil diese Fassung sie nicht kennt: Seite „…“, Kachel 2: …“). Beim Zurückspielen einer Sicherung, aus einer Datei oder aus dem Sicherungsverlauf, steht derselbe Satz in der Meldung des Zurückspielens, und zwar nur, wenn zurückgespielt wurde. Werte werden nie genannt. Ins Protokoll kommt der Satz nicht. Beim Lesen der Seiten (Tablet, Reiter Dashboards, Öffnen des Designers) erscheint keine Meldung; ein solcher Schlüssel bleibt bis zum nächsten Speichern im Designer in `seiten.json` stehen und wird dann einmal genannt.
- **Berichtigt – Angabe zu 0.9.49:** Der Reiter Dashboards prüft keine Kacheln; er ändert nur Name, Spalten und PIN einer Seite und lässt die Kacheln, wie sie sind. Die Seitenprüfung läuft im Designer und beim Zurückspielen.
- Gemessen auf dem Arbeitsrechner unter PHP 7.4 und 8.4: die Seitenprüfung je Kachelart, das Zurückspielen einer Sicherung mit fremdem Kachelschlüssel und das Lesen, jede Korrektur einzeln zurückgebaut, jede ihre Prüfzeile rot (5 Rückbauten). Für die Kachel Textbefehl und die Seiten- und Schrittschlüssel: Speichern, Auslösen gegen eine nachgebildete Alexa NG und gegen die echte Alexa NG 1.0.21 ohne Amazon-Anmeldung (in WSL unter PHP 8.3), der Endpunkt, die Prüfzeile und die Daten des Designers, 44 Prüfzeilen je Fassung, 13 Korrekturen einzeln zurückgebaut, jede machte genau ihre Zeilen rot. Nicht gemessen: Designer und Tafel im Browser (das Skript ist nur auf Syntax geprüft), am Gerät, ein Textbefehl an einem echten Echo mit Amazon-Anmeldung, der Weg über https.

## Neu in 0.9.49

- **Neu – Kachel „Abfahrt“ (Haus-Themen):** Eine Kachel ohne Loxone-Baustein, im Designer über den Knopf „+ Abfahrt“ angelegt (wie die Szene, Vorgabegröße 2x1). Sie zeigt groß die Minuten bis zur empfohlenen Abfahrt aus `haus/abfahrt/in_min` (−1 „keine Abfahrt geplant“, 0 „jetzt losfahren“), darunter Strecke und Bedarf (`strecke_km`, `bedarf_km`) und je Fahrzeug aus `haus/abfahrt/fahrzeuge` (höchstens vier) eine Zeile mit Name, Reichweite aus `haus/fahrzeug/<name>/reichweite_km` (nur, solange der Zähler dieses Fahrzeugs frisch ist) und „reicht“, „reicht nicht“ oder „ohne Aussage“. Meldet `haus/abfahrt/ladewarnung` 1, ist die Kachel orange umrandet. Einen Termintitel zeigt sie nicht; die Haus-Themen tragen keinen. Die Kachel passt zu jedem Fahrzeug-Plugin, das unter `haus/fahrzeug/` sendet.
- **Neu – Einstellung „Haus-Themen für die Kachel Abfahrt lesen“ (ab Werk aus):** Eingeschaltet hält der Dienst eine eigene Leseverbindung zum Broker (`bin/haus_mqtt.py`, Bauart der Tafel-Verbindung: MQTT 3.1.1, Zugang aus der `general.json`, Kennwort nur im Anmeldepaket, Neuversuch nach 5 s bis 120 s) und abonniert `haus/abfahrt/in_min`, `zaehler`, `strecke_km`, `bedarf_km`, `ladewarnung`, `fahrzeuge` sowie `haus/fahrzeug/+/reichweite_km` und `haus/fahrzeug/+/zaehler`. Er sendet nichts und räumt nichts ab. Zurückbehaltene Werte nimmt er an. Der Stand liegt in `data/plugins/dashboard/haus.json` (0600). Ausgeschaltet läuft kein Leser, und die Kachel sagt „Haus-Themen sind ausgeschaltet“. Der Haken wird gesichert und zurückgespielt wie die übrigen; eine Sicherung bis 0.9.48 kennt ihn nicht, dann behält er seinen geltenden Wert und wird genannt. Ein geänderter Haken startet den Dienst beim Speichern neu.
- **Frische:** Werte gelten nur, solange sich der Zähler der Quelle (`haus/abfahrt/zaehler`, für die Reichweite `haus/fahrzeug/<name>/zaehler`) binnen 120 s live ändert. Gerechnet wird bei jeder Anfrage auf dem LoxBerry mit dessen Uhr, nicht auf dem Tablet. Schweigt der Zähler länger, zeigt die Kachel „Quelle schweigt seit …“ und keinen alten Wert. Ein zurückbehaltener Zähler zählt nicht als Lebenszeichen.
- **Seitenprüfung:** Designer, Reiter Dashboards und Zurückspielen nehmen die Kachel Abfahrt ohne UUID an und weisen eine Kachel Abfahrt mit UUID oder mit anderen Schlüsseln als Titel, Kachelart, Größe, Sichtbarkeit und Symbol ab; die Meldung nennt die Schlüssel, gespeichert wird nichts. Im Designer bietet die Auswahl der Kachelart einer Baustein-Kachel keine Abfahrt an und einer Abfahrt nur die Abfahrt.
- **Reiter Test:** Neue Prüfzeile „Haus-Themen für die Abfahrts-Kachel?“: aus (grau), frisch (Haken, mit Zählerstand und Alter), schweigt oder nie live gekommen (Kreuz), dazu Dienst, Verbindung zum Broker und je empfangenem Fahrzeug die Lage.
- Gemessen auf dem Arbeitsrechner: der Leser gegen einen nachgebildeten Broker (MQTT 3.1.1) unter Windows (Python 3.14) und WSL (Python 3.12, dort auch die Rechte 0600), Nutzlast und Seitenprüfung unter PHP 7.4 und 8.4; jede Korrektur einzeln zurückgebaut, jede ihre Prüfzeile rot (10 Rückbauten). Nicht gemessen: gegen den Abfahrts-Assistenten, gegen einen echten Broker, am Gerät, die Darstellung auf einem Tablet und der Designer im Browser.

## Neu in 0.9.48

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruht jetzt der Minutentakt, bevor irgendetwas angelegt wird. Bis 0.9.47 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postinstall.sh` und legte im Datenordner `befehle/` neu an. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.

## Neu in 0.9.47

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (1 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 0.9.46

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 0.9.45 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 0.9.45 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 0.9.45

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe „Einstellungen sichern“ und „Einstellungen zurückspielen“ arbeiten jetzt mit demselben Sicherungsmodul wie die übrigen Plugins dieser Reihe. Für den Anwender ändert sich:
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen des Plugins (`_plugin`, `dashboard`) und die Fassung (`_fassung`); die beiden Teile heißen `seiten` und `zugang`. Sicherungen von 0.9.25 bis 0.9.44 trugen den Kopf `_` und die Teile `_seiten` und `_zugang`; sie werden erkannt, weiter angenommen, und die Meldung sagt das. Das gilt auch für die Einträge im Sicherungsverlauf. Eine Datei eines anderen Plugins wird als Ganzes abgewiesen. Sicherungen bis 0.9.24 hatten gar keinen Kopf; sie lassen sich von einer fremden Datei nicht sicher unterscheiden und werden seit dieser Fassung abgewiesen (bis 0.9.44 wurden sie angenommen und ließen Seiten und Zugang stehen).
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und in den Blöcken (Seiten, Zugang). Die übrigen Einstellungen werden zurückgespielt. Bis 0.9.44 wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, und alle Beanstandungen werden genannt; Seiten und Kacheln prüft dieselbe Prüfung wie der Designer. Aktionstoken und Zugang samt Kennwort gehören in die Datei. Vor dem Zurückspielen liegt der bisherige Stand im Sicherungsverlauf. Danach wird der Dienst nachgezogen, und die Meldung sagt es. Eine Zweitschrift neben dem Konfigordner führt das Plugin weiterhin nicht (ein Sicherungsverfahren: `preupgrade.sh` und `postinstall.sh`).
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul 1.1.0 und sind in allen Plugins dieser Reihe gleich.
- **Gemeinsames Sicherungsmodul 1.2.0:** Das Modul kann jetzt, was einzelne Plugins dieser Reihe bisher selbst darum herum gebaut haben (Entscheidung „Einheitlichkeit“). Scheitert vor dem Zurückspielen ein Vorschritt (eine beschädigte Einrichtungsdatei ohne Abschrift oder der Eintrag im Sicherungsverlauf), nennt die Meldung nur diesen Grund, nicht zusätzlich „Die Einstellungen ließen sich nicht schreiben“. Die Hinweise der Seitenprüfung und die Einstellungen, die eine ältere Sicherung noch nicht kannte, nennt die Meldung in der gemeinsamen Form des Moduls.
- **Gemeinsames Sicherungsmodul 1.2.1:** Ein Vermerk, der nie aus einer Sicherungsdatei kommt (etwa, dass ein Sprechtoken aus einem Nachbar-Plugin übernommen wurde), behält beim Zurückspielen seinen geltenden Wert. Dieses Plugin führt keinen solchen Vermerk; an ihm ändert sich nichts.
- **Gemeinsames Sicherungsmodul 1.2.2:** Fehlt eine Einstellung in der Sicherung und setzt das Plugin ihren Wert nach einer eigenen Übergangsregel (etwa aus einer verwandten Einstellung derselben Sicherung), bleibt dieser Wert beim Zurückspielen, und die Meldung nennt ihn als nach einer Übergangsregel abgeleitet – nicht als Werkseinstellung und nicht als bisherigen Wert. An diesem Plugin ändert sich dadurch nichts.
- **Verhalten geändert – fehlende Einstellung behält ihren Wert:** Fehlt in einer Sicherung einer älteren Fassung eine der Einstellungen `pin_frei`, `tafel_mqtt`, `tafel_mqtt_praefix`, `mqtt_ein`, `befehle_mqtt_ein`, `endpunkt_ein`, `ansage_ein`, `ansage_frist` oder `ansage_gong`, behält sie beim Zurückspielen den geltenden Wert statt der Werkseinstellung und wird in der Meldung genannt – wie die übrigen später hinzugekommenen Einstellungen und wie in den anderen Plugins dieser Reihe (Entscheidung „Ja, behalten“).
- Gemessen mit einem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen der Fassungen 0.9.44, 0.9.35 und 0.9.25; am Gerät nicht gemessen.

## Neu in 0.9.44

- **Verbindung zum Miniserver wie LoxBerry:** Im Reiter *Einstellungen* steht statt des Hakens „Verschlüsselt verbinden“ die Auswahl *Verbindung zum Miniserver* mit *wie LoxBerry*, *unverschlüsselt* und *verschlüsselt (TLS)* (Schlüssel `tls` in `dashboard.json`: `"auto"`, `0`, `1`; jeder andere Wert wird abgewiesen, im Formular wie beim Zurückspielen einer Sicherung). *Wie LoxBerry* verbindet verschlüsselt, wenn `general.json` den Miniserver mit `Preferhttps` 1 oder `Transport` `https` führt, und nimmt dann `Porthttps` (fehlt er oder ist er ungültig: 443), sonst `Port` (fehlt er: 80); beim abweichenden Zugang gilt der dort eingetragene Port. Das gilt für den WebSocket und für jede HTTP-Abfrage des Dienstes (`jdev/cfg/api`, öffentlicher Schlüssel, HTTP-Rückfall), weil beide aus demselben Client-Objekt kommen. Eine Änderung startet den Dienst neu.
- Neue Installationen beginnen mit *wie LoxBerry*. Eine bestehende Einstellung *unverschlüsselt* (`tls` 0) bleibt nach dem Update stehen; führt der LoxBerry den Miniserver mit https, ist die Zeile *Verbindung zum Miniserver* in der Übersicht und die Zeile *Passt die Verbindungsart zum LoxBerry?* im Reiter *Test* rot, mit dem Rat, auf *wie LoxBerry* zu stellen, und das Protokoll nennt den Widerspruch einmal je Lauf.
- Leitet der Miniserver auf https um, schreibt der Dienst das einmal je Lauf als eigene Zeile ins Protokoll („Der Miniserver verlangt eine verschluesselte Verbindung (Umleitung auf https) …“), dazu in den Zustand, den der Reiter *Test* liest. Anlass: nach dem Update der Miniserver-Firmware auf 17.3.11.10 am 11.11.2026 leitete der Miniserver `ws://…:80` und `http://…:80` mit 308 auf `https://…dyndns.loxonecloud.com` um; websockets folgte und brach mit „isn't a valid URI: scheme isn't ws or wss“ ab, der HTTP-Rückfall kam ebenfalls nicht an.
- Geprüft im Selbsttest des Dienstes und in einem Prüfstand auf dem Arbeitsrechner (nachgebildete `general.json` wie am Gerät gemessen); am Gerät ist die neue Fassung noch nicht gemessen.

## Neu in 0.9.43

- **Konfiguration wird nach einem Update vervollständigt:** Fehlen in `dashboard.json` Einstellungen, die eine neuere Fassung mitbringt, trägt das Plugin sie jetzt einmal in die Datei ein – beim Start des Dienstes, bevor er die Konfiguration zum ersten Mal liest, und am Ende einer Aktualisierung in `postupgrade.sh`. Geschrieben wird über das neue Kommandozeilenstück `bin/db_vervollstaendigen.php` und damit über die Bibliothek der Oberfläche (`db_config_vervollstaendigen()` in `webfrontend/html/db_lib.php`), mit denselben Rechten (0600) wie beim Speichern im Formular. Das Protokoll `dashboard.log` nennt die ergänzten Namen in einer Zeile, keine Werte. Anlass: am LoxBerry fehlten nach dem Update am 11.11.2026 `ansage_ein`, `ansage_frist` und `ansage_gong` in der Datei; das Plugin las sie bisher nur im Speicher mit ihrer Vorgabe.
- Geschrieben werden die Werte aus der Datei, wie sie dort stehen, plus die fehlenden Vorgaben; Schlüssel, die das Plugin nicht kennt, bleiben stehen. Was Oberfläche und Dienst aus der Konfiguration lesen, ändert sich dadurch nicht (für die Ansagen auf den Tafeln heißt das weiterhin „an“, bis jemand sie abschaltet). Nicht angefasst werden eine fehlende oder unlesbare `dashboard.json`, eine ohne gültiges Aktionstoken und jede Datei, solange die Marke „Aktualisierung läuft“ liegt. Weil `postinstall.sh` den Dienst bei einem Update noch mit liegender Marke startet, übernimmt dort `postupgrade.sh` das Vervollständigen.
- Gemessen im Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, einschließlich eines Aufrufs der Startfunktion des Dienstes und eines Laufs von `postupgrade.sh` in einem nachgebildeten LoxBerry-Baum; am Gerät ist es noch nicht gemessen.

## Neu in 0.9.42

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.

## Neu in 0.9.41

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 0.9.40

**Ansagen und Signale der Plugins erscheinen jetzt auf den offenen Tafeln.** Plugins mit Sprachmodul ab 1.4.0 geben sie hier ab; bis dahin ändert sich nichts. Ab Werk an. Ausschalten: Reiter *Einstellungen*, Haken „Ansagen der Plugins auf den offenen Tafeln annehmen“. Ein gespeichertes Aus bleibt.

* **Am Tablet:** einmal auf „Ton einschalten“ tippen, nach jedem Neuladen wieder. Dann kommen Gong und Sprache, auch Stunden später ohne Berührung. Ohne Ton erscheint der Text trotzdem groß, und die Tafel sagt offen, dass der Ton gesperrt ist.
* **Bildschirm dunkel oder Seite verborgen:** Es kommt nichts an. Eine Ansage gilt 60 Sekunden (einstellbar, 10 bis 300) und kommt danach beim Aufwachen nicht mehr.
* **Regeln:** Nachtruhe, Wiederholsperre und der Schalter „Ansagen aus“ gelten im sendenden Plugin.
* **Einzelne Tafeln:** Im sendenden Plugin lassen sich Tafelnamen eintragen; leer heißt alle offenen.
* **Reiter *Test*:** zeigt je Tafel „Ton frei“ oder „Ton gesperrt“ und das Ergebnis der letzten Ansage; dazu ein Knopf für eine Testansage. Keine neuen MQTT-Themen.
* **Gemessen** am iPad 10. Generation (iPadOS 27.0.1) über `http://` mit einer Testseite; gebaut nach diesen Messungen, die fertige Tafel an einem iPad noch nicht.
* **Bild im Reiter *Einbindung* neu:** Es zeigt jetzt die beiden neuen Eingänge dashboard_tafeln_zahl und dashboard_tafeln_aus. Die Anordnung der Bausteine ist noch vorläufig und kann vom Musterprojekt zum Herunterladen abweichen.

## Neu in 0.9.39

* **Eine Tafel einzeln ansprechen.** Eine Tafel bekommt ihren Namen in der Adresse: `tafel.php?token=…&tafel=flur`. Erlaubt sind a bis z, Ziffern und Unterstrich, vorn ein Buchstabe, höchstens 24 Zeichen. Befehle an sie gehen über die Befehlsbrücke (`<Präfix>/befehl/tafel/<name>/seite`, `wecken`, `hell`, `ruhe`) oder den Endpunkt (`&aktion=tafel&tafel=<name>&…`). Es gelten dieselben Prüfungen wie für alle, dazu zwei neue Gründe: `TAFEL_UNGUELTIG` und `TAFEL_UNBEKANNT`. **Befehle ohne Namen wirken unverändert auf alle Tafeln.**
* **Tafelliste im Reiter Dashboards.** Jede offene Tafel meldet sich jede Minute (`aktion=melden`): Name, letzte Meldung, aktive Seite, Stand des Wake Lock. Ohne Namen steht sie als „unbenannt“ darin und fällt nach einer Stunde Stille heraus. Keine IP-Adressen. Höchstens 24 benannte und 16 unbenannte Tafeln; die Liste übersteht ein Update.
* **Ausfall über MQTT, nie retained.** `tafeln/zahl`, `tafeln/aus` und je benannte Tafel `tafel/<name>/ok` (1 meldet sich, 0 länger als 5 Minuten still, -1 aus der Liste genommen). Unter Gateway V2 gehören sie angehakt, mit Noncached; die Prüfzeile im Reiter Test nennt, was fehlt. Die Vorlage „MQTT-Befehle“ führt je benannte Tafel ihre Befehle hinter den bestehenden. Die Zustandszeile des HTTP-Endpunkts bleibt, wie sie ist.
* **Reiter Einbindung:** Abschnitt zum Zusammenspiel mit dem fremden Plugin [LOXi2DO](https://github.com/BastyJuice/LOXi2DO) (nur Android 11 oder neuer): LOXi2DO weckt das Display und öffnet die Tafel als Webseite, der Dashboard-Designer zeigt an. Davon ist hier nichts enthalten.
* **Bildschirm wach halten.** Ohne `navigator.wakeLock` brach die Tafel bisher still ab. Jetzt sagt sie es, meldet es in ihrer Rückmeldung, die Liste zeigt es, und der Reiter Test sagt, was zu tun ist: automatische Sperre des Tablets auf „Nie“. Am iPad gilt außerdem: dunkler Bildschirm heißt, die Seite läuft nicht.
* **Nachzüge:** `?selftest=0` und `?selftest=` gelten nicht mehr als Selbsttest. Eine stillgelegte `cron.err` hält den Wächter nicht mehr an. Auf der Tafel heißt die Konfiguration nicht mehr `$cfg`, weil das LoxBerry-SDK dieses Feld überschreibt.

**English:** A display can now be addressed on its own: its name is part of its address (`&tafel=hall`), commands go via `<prefix>/befehl/tafel/<name>/…` or the endpoint with `&tafel=<name>`, with the same checks as for all displays. Commands without a name still act on all displays. The Dashboards tab lists every open display: name, last report, active page, wake lock state, no IP addresses. Failure of a named display goes out over MQTT, never retained: `tafeln/zahl`, `tafeln/aus`, `tafel/<name>/ok`. The Integration tab has a short section on working together with the third-party plugin LOXi2DO (Android 11 or newer only). Without a wake lock (no HTTPS) the display now says so, and the Test tab says what to do: set the tablet's auto-lock to “Never”. On an iPad a dark screen means the page is not running.

## Neu in 0.9.38

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung an Werten, Themen
und Befehlen:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung, bisher 1.0.0): `stop` legt als root nichts mehr an,
  `befehle_start.log` wird gekappt, eine leere Uhr startet den Dienst nicht, der Befehlsordner ist nur für
  das Plugin lesbar (0700). Die Vorlage der MQTT-Befehle baut das Plugin selbst; sie hatte schon
  Windows-Zeilenenden (CRLF). Ein Neuimport ist nicht nötig.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste, der dort nicht
  angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt (`ok`, `bausteine`, `seiten`, `kacheln` und `alter` brauchen es, `status/zaehler` nicht).
  Unter Gateway V1 und bei ausgeschalteter MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.
* Die Zeile liest die Fassung des Gateways selbst (`general.json`, `Mqtt.Gatewayversion`); bisher las das
  Plugin sie nirgends.

## Neu in 0.9.37

* **Zustand über MQTT:** Der Dienst sendet jede Minute `ok`, `bausteine`, `seiten`, `kacheln`, `alter` (-1 = noch
  keine Werte) und das Lebenszeichen `status/zaehler` (0–999) über den UDP-Eingang des MQTT-Gateways – nie retained,
  auch im HTTP-Notnagel und zwischen zwei Verbindungsversuchen (`bin/status_mqtt.py`, Haken „Zustand über MQTT
  senden“, ab Werk an, auch beim Update). Beim geordneten Anhalten einmal `ok 0`. Dieselbe Regel wie die
  Zustandszeile; der Reiter Test rechnet sie nach. Abo-Datei für das Gateway V1 (`mqtt_subscriptions.cfg`).
* **Tafeln über die Befehlsbrücke:** `<präfix>/befehl/seite` (Schlüssel oder Nummer), `wecken`, `hell` (0–100) und
  `ruhe` (1/0), Haken „Befehle über MQTT annehmen“ (ab Werk aus). Dieselbe Prüfung wie der HTTP-Endpunkt
  (`db_tafel_steuern()`), auch die Erlaubnis „Loxone darf die Anzeigeseite steuern“; Quittung je Befehl. Vorlage
  „MQTT-Befehle“ im Reiter Einbindung. Ein Präfix für alles (bisher „Präfix der Tafelthemen“, jetzt „MQTT-Präfix“).
* **HTTP-Endpunkt:** `aktion=status` und `aktion=tafel` nur noch mit „Loxone-Abruf über HTTP annehmen“ (beim Update
  an, wenn ein gültiges Aktionstoken steht; neu aus). Der Tablet-Weg (`tafel.php`, alle anderen Aktionen) ist
  unverändert. Der alte Weg `<präfix>/tafel/alle/…` bleibt hinter seinem Haken.
* **Korrekturen:** Miniserver-Zugang aus der LoxBerry-Konfiguration über `Admin_raw`/`Pass_raw` bzw. URL-Dekodierung
  statt Base64-Raten (Kennwörter mit Sonderzeichen meldeten 401; die Anzeige verfälschte Benutzernamen); Archivkopien
  lesen und schreiben nicht mehr die Anlage (Bibliothek, Dienst, `dienst.sh`); Schieberegler und Wertwahl zeigen ihre
  echten Grenzen; ein abgebrochenes Update verliert keine Einstellungen mehr an einen Stand nur mit Token; keine
  feste Datei unter `/tmp` mehr; Ordnernamen-Schranke vor jedem Löschen.
* Neu benötigt: `mosquitto-clients` (kommt über dpkg/apt). Bausteinlisten und Bilder der Seiten „Dashboard“ und „Dashboard
  Steuerung“ zeigen das umgestellte Musterprojekt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät gemessen.

## Neu in 0.9.36

* **Einbindung in Loxone, Seite „Dashboard“:** Die Hinweise zu Nr. 9/10 (Meldung) und Nr. 11 (Alter der
  Werte) wiederholten Meldetext, Statuszeilen und Verzögerung aus der Tabelle. Sie sagen jetzt nur noch, was
  die Tabelle nicht sagt (ein Neustart meldet nicht, die Benachrichtigung sendet nur beim Wechsel auf Ein;
  Nr. 11 ist wahlweise und braucht Zeilen). Schritt 4 verweist für den Meldetext auf die Tabelle. Die Tabelle
  selbst ist unverändert und wortgleich mit dem Musterprojekt.
* Kein Neuimport nötig, Vorlagen und Dienst sind unverändert; im eigenen Projekt ändert sich nichts.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.35

* **Einbindung in Loxone, Seite „Dashboard Steuerung“:** Text zu Nr. 2 „Türklingel (eigene Quelle)“
  berichtigt. Als eigene Quelle für den Platzhalter nennt die Tabelle jetzt den Digitaleingang des
  Klingeltasters oder den Klingelausgang der eigenen Türstation (bisher „Intercom-Plugin“ – Loxone ruft das
  Intercom-Plugin auf, nicht umgekehrt). Wortgleich mit dem Musterprojekt.
* Kein Neuimport nötig, Vorlagen und Dienst sind unverändert; im eigenen Projekt ändert sich nichts.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.34

* **Einbindung in Loxone:** Eingang En der Analogwertvalidierung (#16 „LoxBerry antwortet nicht“) nicht
  negieren (Hinweis zu #14 bis #16 und neues Bild der Seite „Dashboard“). Config legt den Eingang negiert an;
  die Konstante 1 kam dann als 0 an, und ohne diese Korrektur löste die Ausfallmeldung nie aus. Wer die
  Seite schon gebaut hat: im Eigenschaftsfenster der Analogwertvalidierung unter Parameter den Haken bei
  „En“ entfernen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.33

Textberichtigungen der Einbindungstabelle (Reiter „Einbindung in Loxone“, Schritt 5, Seite „Dashboard“),
wortgleich mit der Baustein-Liste des
[LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt). Keine
Leitung, keine Vorlage und kein Verhalten ändert sich.

* **#1 bis #3:** Typ „Virtueller HTTP-Eingang (Vorlage „Dashboard-Designer“)“ (bisher „Virtueller Eingang
  aus der Vorlage …“); die Spalte der Eingänge zeigt „—“ wie bei #12 bis #14.
* **#10 „Meldung Dashboard gestört“:** Typ „Benachrichtigung“ (bisher „Benachrichtigungsbaustein“); der
  Meldetext steht jetzt in der Tabelle (bisher „Push-Nachricht oder Mail“).
* **#11 „Alter der Dashboard-Werte“:** die Statuszeilen stehen jetzt in der Tabelle (bisher nur
  „Einheit `<v.0>` s“).
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.32

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) mit zwei Bildern und
Schritt-für-Schritt-Anleitung.

* **Reiter Einbindung in Loxone, Schritt 5:** zwei Baustein-Listen statt einer (34 statt 11 Zeilen) –
  „Dashboard“ (Überwachung: Dienst, Werte, Struktur und jetzt auch ein stehender LoxBerry; der Status
  „Dashboard-Zustand“ sagt in Klartext, was fehlt und welcher Knopf im Plugin hilft) und „Dashboard
  Steuerung“ (Klingel zeigt die Haustürseite, Heimkehr weckt die Tablets, Abwesenheit legt das Ruhebild
  auf, Helligkeit aus der App) –, je mit Kasten „So übernehmen Sie diese Seite“, Hinweisen und dem Bild
  der Seite aus dem Musterprojekt.
* **Neues Feld `ZEIT` (Lebenszeichen):** Zustandszeile (`aktion=status`) und Vorlage „Dashboard-Designer“
  tragen zusätzlich `ZEIT`, die Zeit der Antwort in Unix-Sekunden; sie ändert sich bei jeder Abfrage.
  Steht der LoxBerry selbst, behält ein Virtueller Eingang in Loxone seine letzten Werte – OK und ALTER
  melden dann nichts, die Analogwertvalidierung auf `DASHBOARD_ZEIT` schon. **In Loxone:** Wer die
  Vorlage schon importiert hat, legt den Befehl `DASHBOARD_ZEIT` von Hand am vorhandenen Eingang an
  (Befehlserkennung `\i;ZEIT=\i\v`, analog, Min 0, Max 2147483647); ein neuer Import legt alles doppelt
  an, und die Leitungen hängen am alten Eingang. Der Reiter meldet „Vorlage neu importieren“, weil sich
  die Vorlage geändert hat. Die Vorlage der Steuerbefehle bleibt unverändert.
* **Textberichtigungen:** `wach=1` weckt die Bildschirme, beendet den Eco-Modus und hebt eine Helligkeit
  aus Loxone auf – die Nachtabsenkung bleibt; `wach=0` hat keine Wirkung (bisher hieß es, wach hebe die
  Nachtabsenkung auf und wach=0 gebe sie wieder frei). Die Erläuterung zur Liste nennt die Schwelle
  300 s jetzt bei #5 (bisher „Zu #2“) und die Abfragezeit von 60 Sekunden (bisher „Takt zwei
  Sekunden“). Statuszeilen für „Alter der Dashboard-Werte“ und ein Meldetext für „Meldung Dashboard
  gestört“ stehen in den Hinweisen; Schritt 4 nennt die Grenze von ALTER.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.31

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei.

* Unter der Baustein-Liste (Schritt 5) steht das Bild der Seite „Dashboard“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste, Zeile 6** so, wie sie im Musterprojekt in Loxone Config gebaut ist: Baustein
  „Gleich“ statt „Vergleicher“, Parameter „zweiter Eingang offen (= 0)“, Eingang `I1 = #3`.
  Wirkung wie bisher: der Ausgang geht auf Ein, wenn die Bausteinzahl 0 ist.
  **In Loxone:** nichts zu tun – ein schon gebauter Vergleicher auf „gleich 0“ wirkt gleich.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.30

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone, Schritt 5):** Die Spalte „Eingänge verbinden mit“
  nennt die Quellen in fester Form: `#1` statt „I ← #1“ (Ausgang von #1 auf den Eingang),
  `I1 = #4, I2 = #5` statt „I1 ← #4, I2 ← #5“, am Statusbaustein `V1 = #2`. Gleiche Bausteine,
  gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.29

Markierte Felder, Port-Prüfung, Baustein-Liste nach A4 (Nachzug B: X-2, A4, Nr. 19).
Gemessen am Prüfstand unter PHP 7.4 und 8.5
(Windows, `php -S`); nicht am Gerät.

* **Beanstandete Felder sind am Feld markiert:** Nach einer Beanstandung tragen die betroffenen Felder in den
  Einstellungen und in der Seitenliste zusätzlich die Klasse `sm-beanstandet` und `aria-invalid="true"`;
  Vorleseprogramme sagen damit, welches Feld nicht stimmt. Der rote Rahmen bleibt wie bisher.
* **Port des eigenen Miniserver-Zugangs wird immer geprüft:** Bisher wurde er nur geprüft, wenn eine eigene
  Adresse eingetragen war; ein Port wie `99999` ging bei leerer Adresse ohne Meldung durch. Jetzt wird er
  beanstandet, die eingetippten Werte stehen markiert wieder im Formular, und es wird nichts gespeichert.
  Ein leeres Portfeld ohne Adresse bleibt erlaubt, ebenso 80. Ein anderer gültiger Port ohne eigene Adresse
  (z. B. `8080`) wird jetzt beanstandet („gilt nur zusammen mit einer eigenen Adresse“) – bisher wurde er ohne
  Meldung verworfen, weil ohne Adresse der Zugang des LoxBerry gilt.
* **Baustein-Liste im Reiter „Einbindung in Loxone“:** Die drei Störungswege (Dienst tot, Werte alt, Struktur
  leer) laufen jetzt über zwei ODER mit je zwei Eingängen (#7 und #8) statt über ein ODER mit drei Eingängen;
  die folgenden Zeilen rücken um eins (#9 Einschaltverzögerung, #10 Benachrichtigung, #11 Status).
  **In Loxone:** nichts zu tun – wer die Liste schon nachgebaut hat, darf sein ODER mit drei Eingängen stehen
  lassen; es wirkt gleich.

## Neu in 0.9.28

Verbesserung aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen unter PHP 7.4
und 8.5 sowie mit einer JavaScript-Laufzeit am Designer-Skript; nicht im Browser
und nicht am Gerät.

* **Ein abgewiesener Aufbau geht im Designer nicht mehr verloren.** Bis 0.9.27
  zeigte der Designer nach einer Beanstandung wieder den gespeicherten Stand –
  alle Änderungen waren weg. Jetzt steht der abgeschickte Aufbau als Entwurf da,
  die beanstandeten Seiten, Kacheln und Felder sind rot umrandet, und ein
  Hinweis nennt die Fehler. Gespeichert bleibt der vorige Stand, bis der Entwurf
  berichtigt und erneut gespeichert ist. Der Verweis „Entwurf verwerfen“ oder ein
  erneuter Aufruf des Reiters lädt den gespeicherten Stand.
* Der Entwurf reist nur mit der Einmalmeldung (0600, 120 s), nie im
  Seitenordner; eine PIN reist nie mit. Über 1 MB oder bei unerwarteter Form gibt
  es keinen Entwurf, und die Seite sagt es.

## Neu in 0.9.27

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen unter PHP 7.4,
8.3 und 8.5 sowie an einem nachgebauten Broker; nicht am Gerät.

* **Tablets ohne PIN:** eine Liste von Absender-Adressen, die für Seiten mit
  PIN keine PIN brauchen – auch nicht während einer Sperre. Ab Werk leer.
  Entschieden wird nur über die tatsächliche Absenderadresse, nie über
  Kopfzeilen wie `X-Forwarded-For`; hinter einem Reverse Proxy gilt eine
  Freigabe deshalb für alle, die über ihn kommen.
* **Tafeln über MQTT (ab Werk aus):** `<Präfix>/tafel/alle/seite`
  (Seitenschlüssel oder Nummer) und `…/wecken` (1), zusätzlich zum virtuellen
  Ausgang. Zurückbehaltene Befehle wirken nie; fällt der Broker aus, schaltet
  der virtuelle Ausgang weiter, und der Reiter Test sagt es. Aus Loxone über
  das MQTT-Gateway mit `publish`.
* **„Vorlage neu importieren“:** Der Reiter „Einbindung in Loxone“ zeigt den
  Hinweis, sobald die zuletzt heruntergeladene Vorlage nicht mehr zur aktuellen
  passt (neue Seite, neue Fassung, neues Token, anderer Sprache). Für Vorlagen,
  die vor dieser Fassung geladen wurden, steht ein grauer Satz.
* Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular
  (Einstellungen, Dashboards); Kennwörter und PINs nie.
* „Einstellungen sichern“ warnt gelb, wenn das Zurückspielen die Datei abweisen
  würde. Sicherungen aus 0.9.26 bleiben zurückspielbar; die neuen Einstellungen
  stehen dann auf Werk und werden genannt.

## Neu in 0.9.26

**Sicherungsverlauf.** Unter *Einstellungen → Sicherung* behält das Plugin die
letzten 20 Sicherungen auf dem LoxBerry — neben dem Konfigurationsordner, damit
sie jedes Update überstehen, mit den Rechten 0600, weil sie Zugangsdaten
tragen. Jeder Eintrag lässt sich herunterladen, zurückspielen und löschen
(beides mit Haken). Vor jedem Zurückspielen sichert das Plugin den Ist-Stand
automatisch in den Verlauf; gelingt das nicht, wird nicht zurückgespielt. Ist
der Ist-Stand beschädigt, wird trotzdem zurückgespielt: der beschädigte Stand
liegt dann als `.kaputt` daneben, und die Meldung sagt es. Zurückgespielt wird
über dieselbe Prüfung wie beim Hochladen einer Datei.

**Symbole aus LoxoneIcons.** Ist das Plugin LoxoneIcons installiert, lassen
sich seine Symbole im Designer je Kachel wählen, mit Suche und Vorschau. Die
Tafel zeigt sie als Bild; ein Skript in einer SVG-Datei läuft nicht.
Ausgeliefert wird nur aus dem Symbolordner und nur mit gültigem Token. Ohne
LoxoneIcons sagt der Designer es, alles andere bleibt wie bisher.

## Neu in 0.9.25

Durchgang vom 29./30.09.2026 mit vier Prüfern (Code, Oberfläche, Installer,
HTTP-Weg zu Loxone). Gemessen an Attrappen für Miniserver, Tafel und Installer;
ein echter Miniserver war nicht angeschlossen. Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Dashboard_BEFUNDE_UND_VERBESSERUNGEN.md`.

**Nach einem Update bitte einmal tun:** im Reiter *Einbindung in Loxone* die
Vorlage für die virtuellen Eingänge neu erzeugen und importieren. Die
Suchtexte beginnen jetzt mit einem Semikolon, `ALTER` darf −1 sein, und alle
Werte sind analog. Die alten Eingänge bleiben in Loxone Config daneben stehen.

**Dienst**

* **Beim Systemstart liefen oft zwei Dienste.** Holt cron nach einem Uhrsprung
  verpasste Minuten nach, starten zwei Wächter in derselben Sekunde. Gemessen:
  9 von 10 Läufen mit zwei Diensten und damit zwei Anmeldungen am Miniserver.
  Jetzt nimmt jeder Start zuerst eine Sperre; ein zweiter Dienst beendet sich
  sofort, und der Wächter beendet überzählige Dienste.
* „Anmeldung prüfen“, „Struktur holen“ und die übrigen Einmalläufe warten
  nicht mehr neben einem laufenden Dienst; sie sagen dann, dass der Dienst
  läuft, statt eine zweite Anmeldung zu öffnen.
* Speichern mit geänderten Verbindungswerten und jedes Zurückspielen starten
  einen laufenden Dienst neu, damit die Änderung gilt, und sagen das.

**Zugangsdaten und Dateien**

* Oberfläche und Dienst schrieben `zugang.json` und `seiten.json` ohne
  gemeinsame Sperre. Gemessen: bei gleichzeitigem Schreiben gingen Passwort und
  Visualisierungs-Passwort verloren, und kurzzeitig lag eine lesbare Kopie mit
  dem Miniserver-Token herum. Jetzt: gemeinsame Sperre, Nebendatei mit
  Prozessnummer, Rechte vor dem Inhalt, Länge geprüft.
* Eine beschädigte `zugang.json`, `seiten.json` oder `dashboard.json` wird
  nicht mehr überschrieben oder still durch ein neues Token ersetzt. Sie bleibt
  als `.kaputt` liegen, die Oberfläche meldet es.
* `dashboard.json`, `seiten.json` und die Zweitschriften haben die Rechte 0600.

**Tafel und Endpunkt**

* **PIN:** Nach fünf Fehlversuchen ist die PIN einer Seite fünf Minuten
  gesperrt, jede weitere Sperre dauert doppelt so lang. Bisher ließen sich
  10 000 PINs in knapp zwei Minuten durchprobieren. Die PIN steht nur noch als
  Prüfwert in `seiten.json`; eine alte Klartext-PIN gilt unverändert weiter und
  wird beim ersten Lesen umgewandelt.
* Eine Sicherung mit dem Token als Liste öffnete Endpunkt und Tafel für
  `token=Array`. Beim Zurückspielen wird jetzt jeder Wert wie beim Speichern
  geprüft; die Sicherung enthält jetzt auch die Seiten und die Zugangsdaten.
* `OK` geht auf 0, wenn das Abbild älter ist als das Dreifache des Takts.
  Ohne Abbild antwortet `aktion=status` mit 503. Nach einem Verbindungsabriss
  oder dem Anhalten des Dienstes steht nicht mehr `ok=1` im Abbild. Die Tafel
  dunkelt veraltete Werte ab und sagt es.
* Ein Wert mit HTML-Auszeichnung konnte auf der Tafel Skript ausführen, und ein
  Bausteinname mit `<!--<script>` ließ alle Kacheln verschwinden. Beides ist
  geschlossen.
* Zwei Tafelbefehle kurz nacheinander (Seite wechseln, Wecken) überschreiben
  sich nicht mehr.
* Die Tafel spricht die Sprache des LoxBerry, auch auf der Seite „Kein Zugang“.
* Der HTTP-Notnagel fragt nur noch die Bausteine ab, die auf einer Seite
  liegen: gemessen 18 statt 1276 Abfragen je Runde.

**Oberfläche**

* Jedes Formular leitet nach dem Absenden um; ein Neuladen der Seite würfelt
  kein neues Token mehr.
* Designer und Reiter *Dashboards* weisen ungültige Eingaben ab und benennen
  sie, statt sie still zurechtzubiegen.
* Der Reiter *Test* zeigt jetzt: Cron-Eintrag, Endpunkt über HTTP,
  Formularschutz und ob die Konfiguration heil ist; zwei gleichzeitig laufende
  Dienste werden als Fehler gezeigt.
* „Logdatei leeren“ braucht einen Haken.

**Installation**

* Eine Neuinstallation spielt keine Sicherung einer früheren Installation mehr
  ein und startet keinen Dienst (neu: `preinstall.sh`, Reste nach `.alt`).
* Eine halb angelegte Python-Umgebung wird entfernt; der Dienst läuft dann mit
  dem System-Python.
* `uninstall.sh` im Wurzelordner entfällt; LoxBerry ruft nur
  `uninstall/uninstall` auf. Die Deinstallation räumt auch `.alt`-Reste ab.

## Neu in 0.9.24

**Die Suche nach der LoxBerry-Wurzel verlangt jetzt `config/system/general.json`.**
Wird ein Skript des Plugins ohne `LBHOMEDIR` und ohne die Argumente des
Installers aufgerufen, sucht es die Wurzel vom eigenen Ablageort aufwärts.
Bis 0.9.23 galt dabei jedes Verzeichnis mit `config/plugins` und
`data/plugins` (Dienst und Oberfläche: `config/plugins` und `webfrontend`) als
Wurzel. Solche Ordner liegen auf einem Prüfrechner auch außerhalb eines
LoxBerry, etwa als Reste früherer Prüfläufe. In WSL Ubuntu nachgestellt
(18.09.2026, `Pruefung-Dashboard-0.9.24`, Fälle F1 bis F8) — in einem solchen
Baum ohne `general.json`:

* `bin/dienst.sh start` legte `data/plugins/dashboard` und `log/plugins/dashboard` an, `stop` löschte `soll_laufen`;
* `preupgrade.sh` legte die Marke und die Zweitschriften an und meldete Erfolg;
* `postinstall.sh` legte die Plugin-Ordner an;
* `uninstall/uninstall` und `uninstall.sh` löschten Zweitschrift und `.upgrade_sicherung`;
* der Dienst und die Oberfläche hielten den Baum für die Wurzel und hätten dort gelesen und geschrieben.

Alle sieben Suchen prüfen jetzt zusätzlich `config/system/general.json` — ein
LoxBerry hat sie immer. In der installierten Lage (mit `general.json`) finden
alle sieben die Wurzel weiterhin, auch ohne `LBHOMEDIR` und aus `/` aufgerufen
(Fälle G1 bis G7). Ein gesetztes `LBHOMEDIR` und die Argumente des Installers
gelten unverändert (Fälle U1 bis U4). Am Gerät ändert sich damit nichts.

## Neu in 0.9.23

**Ein Seitenaufruf während der Aktualisierung kostete Aktionstoken und
Einstellungen.** Zwischen `preupgrade.sh` und `postinstall.sh` räumt der
Installer `config/plugins/dashboard/` ab; die neuen Dateien liegen dann schon
bereit (am Gerät knapp eine Minute gemessen). Wer in dieser Zeit die
Einstellungsseite öffnete, bekam ein neues Aktionstoken angelegt und in eine
frische `dashboard.json` gespeichert. `postinstall.sh` sah darin Inhalt, spielte
die Sicherung nicht zurück und räumte sie weg: das alte Aktionstoken und alle
Einstellungen waren fort, und jede Adresse, die der Miniserver mit dem alten
Token aufruft, wurde abgewiesen. Dasselbe beim Speichern der Einstellungen in
dieser Zeit. In WSL Ubuntu nachgestellt (18.09.2026, `Pruefung-Dashboard-0.9.23`,
Fälle L2 und L5).

**Der Knopf „Dienst starten" startete während der Aktualisierung einen Dienst,
der vorher bewusst angehalten war** — und der Minutentakt hielt ihn danach am
Leben (Fall L3).

Seit dieser Fassung legt `preupgrade.sh` als Erstes die Marke
`data/plugins/dashboard.upgrade_laeuft` an (neben dem Datenordner, darin
löschte der Installer sie mit). Solange sie höchstens eine Stunde alt ist,
startet `bin/dienst.sh` den Dienst nicht — auch ohne lesbare Uhr nicht —, und
die Einstellungsseite zeigt nur einen Hinweis, liest und schreibt nichts.
`postinstall.sh` startet einen vorher laufenden Dienst wieder und entfernt die
Marke erst **danach**: fällt sie vorher, startete der Minutentakt in 27 von 30
Durchläufen einen zweiten Dienst neben dem eigenen (gemessen mit einem auf
0,3 s verbreiterten Startfenster; bei normaler Geschwindigkeit 0 von 60 in
beiden Reihenfolgen). Eine Marke, die älter als eine Stunde, aus der Zukunft
oder unlesbar ist, gilt nicht — eine abgebrochene Installation legt nichts auf
Dauer still; der Reiter Test nennt sie dann mit Pfad. Beide Deinstallationsskripte
räumen sie weg. Die Anzeigeseiten für das Tablet sperren nicht: sie schreiben
keine Einstellungen (gemessen, Fall L6).

**Kein zweiter Dienst nach dem Update** (in derselben Messung nachgesehen): ein
Dienst ohne PID-Datei wird schon von `preupgrade.sh` beendet, auch ohne altes
`dienst.sh`, und einen Dienst, der das Update trotzdem überlebt, findet der
Wiederanlauf in `postinstall.sh` über `/proc` und startet keinen zweiten
daneben (Fälle G2a bis G2c).

## Neu in 0.9.22

**Eine abgeschnittene Konfiguration wurde nicht zurückgespielt — und die
Sicherung danach gelöscht.** `postinstall.sh` entschied bis 0.9.21 nach der
Größe (`[ ! -s ]`, dazu die Vergleiche mit `{}` und `{"seiten":[]}`), ob eine
Konfigurationsdatei aus der Sicherung zurückgeholt wird, und räumte die
Sicherung anschließend ohne jede Bedingung weg. Eine abgeschnittene Datei ist
weder leer noch `{}`: sie galt als vorhanden, wurde nicht ersetzt, und die
einzige heile Abschrift war danach fort. In WSL Ubuntu gemessen (18.09.2026,
`Bestand-2026-09-18/klasse-C`, Fall 15, und `Pruefung-Dashboard-0.9.22`,
Fälle 1 bis 4) — für `dashboard.json`, `seiten.json` (die geordneten Kacheln)
und `zugang.json` (Benutzer und Kennwort des Miniservers). Jetzt wird nach
**Inhalt** entschieden: die Datei muss sich lesen lassen, ein Objekt sein und
etwas enthalten (`seiten.json` mindestens eine Seite). Zurückgespielt wird nur,
wenn die vorhandene Datei nachweislich nichts trägt und die Sicherung
nachweislich etwas; weggeräumt wird die Sicherung nur, wenn die Konfiguration
danach Inhalt trägt. Sonst bleibt sie liegen, und das Installationsprotokoll
nennt sie mit Pfad.

**Die Sicherung konnte beim zweiten Update-Anlauf überschrieben werden.**
`preupgrade.sh` kopierte die Konfiguration ohne Prüfung über eine vorhandene
Sicherung. Bricht ein Update zwischen `preupgrade` und `postinstall` ab, liegt
die heile Sicherung des ersten Anlaufs noch da; der zweite Anlauf ersetzte sie
durch die inzwischen beschädigte Datei (gemessen, `Pruefung-Dashboard-0.9.22`,
Fall 8). Jetzt bleibt eine vorhandene Sicherung unverändert, wenn die
Konfiguration keinen Inhalt trägt. Gibt es noch gar keine, wird weiterhin
gesichert, was da ist.

**`dienst.sh` rechnete Wurzel und Ordnernamen aus dem eigenen Ablageort und
legte das Ergebnis an — bei jedem Aufruf.** Bis 0.9.21 kamen Wurzel und
Ordnername allein aus dem Verzeichnis, in dem `dienst.sh` liegt; ein gesetztes
`LBHOMEDIR` wurde überschrieben, und ein `mkdir -p` auf oberster Ebene legte
den errechneten Daten- und Protokollordner an, auch bei `status`. Gemessen
(`Pruefung-Dashboard-0.9.22`, Fälle 12 bis 14): ein `status` aus einem
Prüfordner unter `<LoxBerry-Wurzel>/pruefung/dashboard/bin` legte in der
**laufenden** Installation `data/plugins/bin` und `log/plugins/bin` an; aus
einem ausgepackten Archiv mit gesetztem `LBHOMEDIR` galt der laufende Dienst
der Installation als „gestoppt"; und nach dem Abräumen des Datenordners durch
den Installer legte schon ein `status` ihn wieder an. Jetzt wird die Wurzel
zuerst aus `LBHOMEDIR` gelesen und erst danach aufwärts gesucht, der
Ordnername zuerst aus `LBPPLUGINDIR`. Passen Wurzel und Ordnername nicht
zusammen, endet der Aufruf mit einer Fehlermeldung, bevor etwas angelegt wird.
Angelegt wird nur noch beim Starten und wenn der Wächter neu startet.

**`postinstall.sh` von Hand aufgerufen legte Ordner an beliebiger Stelle an.**
Ohne Argumente fiel das Skript auf „zwei Ebenen über mir" zurück, ohne zu
prüfen, ob dort eine LoxBerry-Wurzel liegt (gemessen, Fall 16). Es sucht jetzt
wie `preupgrade.sh` und die beiden Deinstallationsskripte aufwärts nach einem
Verzeichnis mit `config/plugins` und `data/plugins` und bricht sonst ab, ohne
etwas anzulegen. Beim Aufruf durch den Installer ändert sich nichts: der
übergibt die Wurzel.

## Neu in 0.9.21

**Ein fremder Prozess konnte als Dienst gelten — und wurde beendet.** Wer der
Dienst ist, wurde bis 0.9.20 mit
`grep -qa "dashboard_dienst.py" /proc/<nummer>/cmdline` entschieden, also über
eine Teilzeichenkette der ganzen Befehlszeile. Das trifft jeden Prozess, in
dessen Befehlszeile der Dateiname irgendwo vorkommt: einen Editor mit der
Datei offen, ein Sicherungsskript, das den Ordner durchsucht, und den
Einmallauf der eigenen Oberfläche.

In WSL Ubuntu gemessen (18.09.2026,
`Bestand-2026-09-18/klasse-F-nachmessung/Befundliste-Nachmessung.md`, Zeile 8):
für den fremden Prozess `tail -f <dienstpfad>`, dessen Nummer in der PID-Datei
stand, meldete `dienst.sh status` wörtlich `laeuft 9000`, und nach
`dienst.sh stop` war er tot.

Geändert an drei Stellen:

- **`bin/dienst.sh`** erkennt den eigenen Dienst jetzt argumentweise
  (Regeln/03): argv[0] ist ein Python, argv[1] ist genau der eigene
  Dienstpfad (mit `readlink -f`-Gegenprobe), ein drittes Argument gibt es
  nicht — damit gelten die Einmalläufe `--selbsttest`, `--einmal`,
  `--entwurf`, `--anmeldeprobe`, `--httpprobe` und `--visuprobe`
  ausdrücklich **nicht** als Dienst. Gesucht wird über `/proc` mit
  Benutzerfilter, damit auch ein Dienst **ohne** PID-Datei mitgeht: die liegt
  im Datenordner, und `purge_installation` räumt den bei jedem Upgrade ab.
  `stop` beendet **alle** eigenen Treffer, sucht vor **jedem** Signal neu —
  auch vor dem `kill -9` — und meldet „angehalten" erst nach einer
  Nachkontrolle; sonst nennt es die übrig gebliebenen Nummern und gibt 1
  zurück. `status` meldet die gefundenen Nummern statt des Inhalts der
  PID-Datei.
- **`preupgrade.sh`** prüft im Rückfallweg ohne `dienst.sh` schon vor dem
  **ersten** Signal, wem die Nummer gehört (bisher erst vor dem harten), sagt
  es, wenn die Nummer einem fremden Vorgang gehört, und beendet zusätzlich
  einen eigenen Dienst ohne PID-Datei.
- **`webfrontend/html/db_lib.php`** entscheidet in der neuen Funktion
  `db_ist_dienst()` nach denselben Regeln. Vorher hielt `db_dienst_pid()`
  jeden Prozess mit passender Teilzeichenkette für den Dienst — die Kachel
  meldete „Dienst läuft", und der Knopf *Logdatei leeren* verweigerte sich.

Prüfstand: `Pruefung-Dashboard-0.9.21/` — 39 Fälle in zehn Lagen, vorher **20
Fehlschläge**, nachher **0**. Eichung: sieben Rückbauten, jeder einzeln, jeder
macht genau die vorhergesagten Zeilen rot. **Am Dienst selbst ändert sich
nichts.**

## Neu in 0.9.20

**Das Installationsprotokoll behauptete, einen Dienst angehalten zu haben, der
gar nicht lief.** Die Zeile stand unbedingt hinter dem Aufruf von `dienst.sh
stop`, obwohl `LIEF_VORHER` zwei Zeilen darüber längst ermittelt wird und die
Frage beantwortet. Jetzt hängt die Meldung daran.

Dasselbe im **Rückfallweg** ohne `dienst.sh`: dort stand sie hinter
`rm -f "$PID"` und damit außerhalb der Prüfung, ob der Prozess lebte — eine
liegengebliebene PID-Datei genügte.

Geprüft mit `Werkzeuge/preupgrade_meldung_pruefen.py`: gegen 0.9.20 grün, gegen
0.9.19 rot. **Am Verhalten ändert sich nichts.**

## Neu in 0.9.14

- **Das Auswahlfeld hatte gar keinen Pfeil.** Die eigene Feldregel dieser
  Seite setzte `background: #fff` — die Kurzform löscht das
  Hintergrundbild, mit dem die LoxBerry-Oberfläche den Pfeil zeichnet.
  Übrig blieb ein Feld, das aussieht wie ein Textfeld; wer nicht
  hineinklickt, erfährt nicht, dass eine Auswahl dahintersteht. Am
  05.09.2026 im Browser gegen die Rahmen-CSS des Geräts gemessen (LoxBerry 4.0.0.15)
  und behoben: die Seite zeichnet den Pfeil jetzt selbst
  (`Regeln/04`). Sonst ist an dieser Fassung nichts geändert.

### Der Dienst konnte sein Protokoll verlieren, ohne dass es auffiel

`log/plugins` liegt auf einer Ramdisk (`/dev/zram0`). Wird sie geleert — beim
Neustart, durch LoxBerrys `log_maint`, oder von Hand —, ist die Datei fort. Ein
`RotatingFileHandler`, der sie beim Start **einmal** geöffnet hat, schreibt
danach bis zum nächsten Neustart in einen gelöschten Inode: keine
Fehlermeldung, keine Datei, kein Hinweis. Auch die Rotation greift dann nicht
mehr.

Diese Fassung benutzt deshalb `WachsameRotation` in `bin/dashboard_dienst.py` — einen
umlaufenden Handler, der vor jeder Zeile Gerätenummer und Inode vergleicht und
nötigenfalls neu öffnet. Die Standardbibliothek hat für den einen Fall den
`WatchedFileHandler` und für den anderen den `RotatingFileHandler`, aber
nichts, was beides kann; deshalb die eigene Klasse.

Auf dem LoxBerry geeicht, vier Prüfungen und in beide Richtungen: schreiben,
nach dem Löschen weiterschreiben, Umlauf bei Überlänge, nach dem Umlauf erneut
löschen. Mit dem alten Handler ist die Zeile nach dem Löschen verloren und
bleibt es, mit dem neuen steht sie in der wieder angelegten Datei. Auf einem
Windows-Arbeitsplatz lässt sich das nicht messen — dort kann eine offene Datei
gar nicht gelöscht werden.

Aufgefallen ist die Bauart am Heimkino-Plugin, dessen Dienst sieben Stunden
ohne Protokolldatei lief, und am laufenden Gerät belegt: der
Midea2Lox-Dienst hielt `midea2lox.log (deleted)` offen, während unter
demselben Namen längst eine neue Datei fortgeschrieben wurde — von außen sah
das Plugin gesund aus. Elf Linien tragen dieselbe Bauart; alle elf sind am
06.09.2026 nachgezogen worden.


## Warum ein Dienst dazwischen hängt

    Miniserver ──WebSocket (ws/rfc6455)──> Dienst auf dem LoxBerry
                                              │
                                       Zwischenspeicher
                                              │
                          Tablet 1 ── Tablet 2 ── Tablet 3 ── …

Der Miniserver lässt **31 Clients gleichzeitig** Zustandsänderungen empfangen
(„Communicating with the Miniserver", Seite 9). Jedes Tablet mit eigener
Verbindung würde einen dieser Plätze verbrauchen — und dazu Benutzername und
Kennwort im Browser brauchen. Deshalb hält **ein** Dienst **eine** Verbindung
und bedient damit beliebig viele Tablets.

## Aufbau

    bin/lox_client.py        Miniserver-Client: Token, WebSocket,
                             Ereignistabellen, HTTP-Rückfall
    bin/dashboard_dienst.py  Dienst: Verbindung halten, Abbild schreiben,
                             Befehlswarteschlange, Selbsttest, Proben
    bin/entwurf.py           Erstentwurf aus der Struktur
    bin/tafel_mqtt.py        Tafelbefehle über MQTT (ab Werk aus)
    bin/haus_mqtt.py         Haus-Themen für die Kachel Abfahrt lesen (ab Werk aus)
    bin/dienst.sh            Start, Stopp, Wächter, Proben
    cron/cron.01min          minütlicher Wächter
    dpkg/apt                 die beiden Debian-Pakete, von LoxBerry als
                             root installiert
    templates/kacheln.json   Zuordnung Bausteintyp → Kachel — EINE Datei
                             für Dienst, Designer und Anzeigeseite
    webfrontend/htmlauth/    Oberfläche (sechs Reiter) + Designer
    webfrontend/html/        Endpunkt, Anzeigeseite (tafel.php), Bibliothek
    preinstall.sh            legt bei einer Neuinstallation Sicherungen
                             einer früheren Installation nach .alt, statt
                             sie einzuspielen
    uninstall/uninstall      hält den Dienst an und räumt die Sicherungen
                             mit den Zugangsdaten weg, samt .alt — LoxBerry
                             ruft bei der Deinstallation nur dieses Skript
                             auf; ein uninstall.sh im Wurzelordner gibt es
                             seit 0.9.25 nicht mehr

## Was am Miniserver benutzt wird

Alles aus der offiziellen Dokumentation, nichts geraten:

| Schritt | Aufruf | Beleg |
|---|---|---|
| Erreichbarkeit | `jdev/cfg/api` | K, S. 8 |
| Öffentlicher Schlüssel | `jdev/sys/getPublicKey` | K, S. 26 |
| Sitzungsschlüssel | `jdev/sys/keyexchange/{RSA(key:iv)}` | K, S. 9 |
| Salt-Wechsel | `nextSalt/{prev}/{next}/{cmd}` | K, S. 8 |
| Anmeldedaten | `jdev/sys/getkey2/{user}` → key, salt, hashAlg | K, S. 29 |
| Token holen | `jdev/sys/getjwt/…` (**muss** verschlüsselt sein) | K, S. 30 |
| Wiederanmeldung | `authwithtoken/{hash}/{user}` mit dem hashAlg des Benutzers | K, S. 15, 31 |
| Struktur | `data/LoxAPP3.json` | K, S. 24 |
| Zustände einschalten | `jdev/sps/enablebinstatusupdate` | K, S. 18 |
| Schalten | `jdev/sps/io/{uuid}/{befehl}` | K, S. 13 |

K = *Communicating with the Miniserver*, Fassung 17.0 vom 31.03.2026.
S = *Structure File*, Fassung 17.0 vom 31.03.2026.
Beide frei abrufbar unter loxone.com/enen/kb/api/.

### Der Schlüsseltausch

Der Sitzungsschlüssel geht **roh** über den WebSocket, nicht URI-kodiert. Das
Dokument unterscheidet drei Stellen und kodiert nur zwei davon:

| Stelle | Dokument |
|---|---|
| Sitzungsschlüssel im HTTP-Aufruf (`?sk=`) | „URI-Component-Encode the {session-key}" |
| Verschlüsselter Befehl über WebSocket (`jdev/sys/enc/…`) | „URI-Component-Encode the {cipher}" |
| Sitzungsschlüssel über WebSocket (`jdev/sys/keyexchange/…`) | **keine Kodierung genannt** |

Bis 0.9.6 wurde auch die dritte Stelle kodiert. Gemessen an Firmware
17.1.7.27: URI-kodiert antwortet der Miniserver mit **401**, roh mit **200**.
Die 401 ist dabei keine Anmeldefrage — an dieser Stelle ist noch kein Kennwort
im Spiel; der Miniserver bekommt schlicht kein entschlüsselbares Paket, und
darauf antwortet er laut Dokument mit 401.

**Zustände kommen als binäre Ereignistabellen**, nicht als Text `uuid:wert` —
das steht in vielen Gemeinschaftsbeschreibungen falsch. Vor jeder Nachricht
steht ein 8-Byte-Kopf, der sagt, was folgt; Wert-Einträge sind je 24 Byte
(16 Byte UUID + 8 Byte Double), Text-Einträge variabel mit Füllbytes auf ein
Vielfaches von vier (K, S. 19–22).

## Der Erstentwurf

Nach der Installation baut das Plugin aus Räumen und Bewertungen sofort
brauchbare Seiten — je Raum eine, Favoriten und höher bewertete Bausteine
zuerst. Ausgelassen werden Bausteine mit leerem Typ (die Strukturdatei sagt
dazu: *„an empty string as type indicates a control that should not be
visualized"*) und solche, deren `restrictions`-Bit 0 oder 4 gesetzt ist.

Ein erneuter Entwurf **ergänzt nur**: bestehende Seiten und jede Handarbeit
bleiben unangetastet.

## Welche Bausteine bedient werden

Bausteine mit eigenem Bedienelement: `Switch`, `Pushbutton`, `Dimmer`,
`LightControllerV2`, `LightController` (V1, eigene Szenenkachel), `Jalousie`
(mit Schieberegler), `Gate`, `IRoomControllerV2`, `IRoomController`,
`TimedSwitch`, `Radio`, `Slider`, `ValueSelector`, `Alarm`, `SmokeAlarm`
(eigene Kachel), `ColorPickerV2` und `ColorPicker` (V1).

Die Farbkachel bedient Farbton, Sättigung, Helligkeit und den Weißton. Welchen
Weißbefehl sie sendet, entscheidet die Befehlsliste des Bausteins:
`temp(Helligkeit,Kelvin)` beim ColorPickerV2, `lumitech(Helligkeit,Kelvin)`
beim älteren ColorPicker — beides belegt in *Structure File*, Abschnitte
*ColorPickerV2* und *ColorPicker*. Die Grenzen des Weißtons kommen aus den
Details `TWMin`/`TWMax` des Bausteins, nicht aus einer festen Annahme; steht
dort `pickerType: TunableWhite`, entfallen Farbton und Sättigung. Der
ColorPickerV2 kennt laut Dokument **kein** `off` — die Kachel schaltet ihn
über die Helligkeit 0 aus.

Anzeigekacheln für `InfoOnlyAnalog`, `InfoOnlyDigital`, `InfoOnlyText`,
`TextState`, `Meter`, `Hourcounter`, `PresenceDetector`, `Webpage`, dazu
`WeatherServer` (aktuelle Lage und 24 Stunden Vorhersage) und `Daytimer`
(Tagesbalken mit den geschalteten Zeiträumen).

Der Wetterdienst steht in der Strukturdatei **nicht unter `controls`**,
sondern als eigener Abschnitt `weatherServer`; das Plugin baut daraus einen
Eintrag, sonst wäre er unauffindbar.

Dazu die **Szene**: mehrere Befehle auf einen Druck, im Designer aus
Baustein und Befehl zusammengestellt.

Jeder andere Typ bekommt eine schlichte Kachel mit seinen Zuständen — **aber
keinen Schaltknopf**. Welcher Befehl für einen unbekannten Typ richtig wäre,
weiß hier niemand, und ein geratener Befehl an eine Alarmanlage ist schlimmer
als ein fehlender Knopf.

**Gesicherte Bausteine** (`isSecured` in Loxone Config) tragen ein Schloss.
Sie lassen sich schalten, wenn **beides** eingerichtet ist: der Haken
*Gesicherte Bausteine schalten dürfen* und ein hinterlegtes
Visualisierungs-Passwort. Beides fehlt ab Werk; fehlt eines, bleibt die Kachel
gesperrt und sagt, was fehlt.

Der Weg dahin steht in *Communicating with the Miniserver*, Abschnitt
*Secured Commands*: `jdev/sys/getvisusalt/{user}` liefert `key`, `salt` und
`hashAlg`, daraus wird `hashAlg("{visuPw}:{salt}")` in Großbuchstaben gebildet,
darüber `HMAC(…, key)`, und gesendet wird
`jdev/sps/ios/{hash}/{uuid}/{command}`.

Das Passwort liegt in `zugang.json` mit Rechten 0600 und **verlässt den
LoxBerry nicht** — der Dienst bildet den Hash, gesendet wird nur der. Der
Reiter *Test* prüft es über `jdev/sps/checkuservisupwd`, also **ohne etwas
auszulösen**; diesen Dienst gibt es laut Loxone erst ab Firmware 16.0, und
auf älterer sagt die Meldung das, statt „Passwort falsch" zu behaupten.

**Abwägung, die dazugehört:** wer das Passwort hinterlegt, nimmt genau die
Rückfrage weg, für die er es in Loxone Config gesetzt hat. Wer den Schutz am
Tablet behalten will, setzt eine **PIN auf die Seite**, auf der die Kachel
liegt.

Für Bausteine, die in Loxone auf „nur lesen" stehen, gilt das nicht: sie
tragen ein Auge und haben keine Knöpfe.

## Die Anzeigeseite

`tafel.php` ist **eine Datei ohne fremde Bibliotheken**: kein Framework, keine
Schrift aus dem Netz. Ein Wandtablet soll auch dann funktionieren, wenn das
Haus kein Internet hat — und genau darum geht es bei diesem Plugin.

Sie holt einmal ihre Struktur und danach nur noch Werte — im Takt oder,
wahlweise, geschoben (Server-Sent Events). Kommt der Schub nicht durch, fällt
sie auf die Abfrage zurück **und zeigt das an**; sonst würde aus dem Ersatz
unbemerkt der Normalfall.

Dazu kommen, alle **ab Werk abgeschaltet**: Seitenrotation, Nachtabsenkung mit
Zeitplan, Verlaufskurve auf den Kacheln, das Ruhebild (siehe unten), und die
Steuerung der Anzeige durch Loxone (Seitenwechsel, Wecken, Helligkeit,
Ruhebild) über einen virtuellen Ausgang.

**Tafeln über MQTT** (Einstellung *Tafeln zusätzlich über MQTT steuern*, ab Werk
aus): Der Dienst abonniert dann `<Präfix>/tafel/alle/seite` (Schlüssel der Seite
oder ihre Nummer, 1 = erste Seite) und `<Präfix>/tafel/alle/wecken` (1) am
Broker des LoxBerry (Zugang aus der `general.json`) und legt den Befehl auf
demselben Weg ab wie der virtuelle Ausgang — er wirkt auf alle Tafeln. Präfix
ab Werk `dashboard`. Zurückbehaltene (retained) Befehle wirken nie, sonst
sprängen die Tafeln nach jedem Neustart des Dienstes. Fällt der Broker aus,
bleibt es beim virtuellen Ausgang, und der Reiter *Test* sagt es. Aus Loxone
geht der Befehl über das MQTT-Gateway des LoxBerry (UDP-Eingang, `publish`).

Der Reiter *Einbindung in Loxone* merkt sich beim Herunterladen die Kennung
jeder Vorlage und sagt danach **„Vorlage neu importieren“**, sobald das Plugin
eine andere erzeugen würde (neue Fassung, neues Token, neue Seite,
Tafelsteuerung an). Datum und Rechnername zählen dabei nicht mit.

Die Ausfallmeldung und die Steuerung der Tablets aus den zwei Baustein-Listen desselben Reiters stehen
fertig verbunden auf den Seiten „Dashboard“ und „Dashboard Steuerung“ im [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

### Der Ambient-Modus

Uhrzeit, Datum und Wetter stehen **dauerhaft** über den Kacheln, das
Hintergrundbild liegt dahinter — und die Kacheln bleiben stehen und bleiben
bedienbar. Über einem Bild bekommen sie so viel Deckung, dass sie auch auf
einem hellen Foto lesbar sind.

Dem **Ambient-Modus** der Loxone-App nachempfunden. Nachgebaut ist das
*Verhalten*; eine Schnittstelle dafür gibt es bei Loxone nicht, und dieses
Plugin spricht keine an.

**Nicht zu verwechseln mit dem Ruhebild darunter.** Der Ambient-Modus
*gestaltet* die Tafel, das Ruhebild tritt an ihre *Stelle* — bei Loxone heißt
das Bildschirmschoner. Beide sind einzeln schaltbar, beide ab Werk aus, und
beide benutzen dasselbe Hintergrundbild und dieselbe Wetterquelle.

### Das Ruhebild

Nach einer einstellbaren Zeit ohne Berührung tritt die Bedienung zurück. Es
bleiben Uhrzeit, Datum, die aktuelle Wetterlage und bis zu zwölf Werte —
lesbar aus einigen Metern, dunkler als die Tafel, wahlweise über einem eigenen
Hintergrundbild. Jede Berührung holt die Tafel zurück, und **diese eine
Berührung schaltet nichts**: ein Griff im Vorbeigehen soll kein Fehlgriff
werden.

Es ist dem **Bildschirmschoner** der Loxone-App nachempfunden — nicht dem
Ambient-Modus darüber, der die Tafel *gestaltet*, statt an ihre Stelle zu
treten. Nachgebaut ist das *Verhalten*; beides sind Betriebsarten der App (ab
App und Config 14.x, nur Querformat, mindestens 1024×700), keine
Schnittstellen. Dieses Plugin spricht keine an und benutzt ausschließlich die
eigenen Werte.

Die Wetterzeile kommt aus einer von **zwei** Quellen (siehe unten); fehlt der
Klartext zu einer Wetterlage in der Anlage, steht die Zahl da und keine
erfundene Beschreibung. Je Kachel steht **ein** Wert — der
Hauptzustand aus der Kacheltabelle, nicht irgendeiner. Solange das Ruhebild
aufliegt, blättert die Seitenrotation nicht weiter, und eine Nachtabsenkung
wirkt zusätzlich.

### Der Eco-Modus

Die dritte Absenkung — und die einzige, die nach der **Berührung** geht statt
nach der Uhr. Nach einer einstellbaren Zeit ohne Berührung wird die Anzeige
dunkler, und die **Kacheln bleiben dabei stehen** und bleiben ablesbar. Jede
Berührung und jeder Tastendruck hebt ihn sofort wieder auf.

Damit hat das Plugin dieselben drei Dinge wie die Loxone-App, und getrennt wie
dort:

| | Loxone | dieses Plugin |
|---|---|---|
| die Tafel **gestalten** | Ambient-Modus | `ambient` |
| an ihre **Stelle** treten | Bildschirmschoner | Ruhebild (`ruhe_nach`) |
| sie **absenken**, Kacheln bleiben | Eco-Modus | `eco_nach` |

Alle drei sind einzeln schaltbar und ab Werk aus, und alle drei können
nebeneinander laufen. Trifft der Eco-Modus mit der **Nachtabsenkung**
zusammen, gilt der **dunklere** von beiden — beide sagen „jetzt soll es dunkel
sein", und die schärfere Aussage gewinnt. Ein **Helligkeitsbefehl aus Loxone**
ist etwas anderes, nämlich eine Ansage, und steht über beiden.

Steht die Helligkeit auf 0, wird der Bildschirm schwarz; die erste Berührung
weckt ihn dann, **ohne etwas zu schalten** — dasselbe Versprechen wie beim
Ruhebild.

### Die Wetterzeile: zwei Quellen, nie gemischt

Die Zeile unter der Uhr — im Ambient-Modus wie im Ruhebild — kann aus zwei
Quellen kommen:

1. **Loxones eigener Wetterdienst** (Ereignistabelle Kennung 7). Das ist die
   Vorgabe. Hat die Anlage keinen, bleibt die Zeile leer.
2. **Drei selbst gewählte Bausteine** — Lage, Temperatur und eine dritte
   Angabe. Wer eine eigene Station betreibt (Ecowitt, Weather4Loxone, ein
   Fühler am Haus), hat deren Werte längst als gewöhnliche Bausteine in
   Loxone. Das Plugin liest sie ohnehin schon: **kein MQTT, keine zweite
   Schnittstelle.**

**Sobald einer der drei gesetzt ist, gilt ausschließlich diese Auswahl.**
Gemischt stünden zwei Messungen nebeneinander in einer Zeile, ohne dass
jemand sieht, welche woher kommt — eine Temperatur vom Dach neben einer aus
der Wolke.

Zur Auswahl stehen alle Bausteine, die eine **Zahl oder einen Text** tragen;
eine Jalousie ist keine Wetterangabe. Ein Baustein, den es nicht mehr gibt,
wird beim Speichern **abgewiesen** statt stillschweigend geleert — sonst wäre
eine gelöschte Wahl ein stiller Rückfall auf die andere Quelle.

Nach dem Speichern steht unter der Auswahl, **was die gewählten Bausteine
gerade tragen** — der rohe Wert, noch nicht so formatiert wie auf der Tafel.
Das ist nicht Zierde: an einer echten Anlage gemessen liefert Weather4Loxone seinen
Baustein `Wetter aktuell` leer, während `Wetter Heute samt Wettertyp` den
Text trägt. Wer das erst am Tablet merkt, sucht lange.

## Sicherheit

- Endpunkt und Anzeigeseite liegen im unangemeldeten Bereich (damit ein
  Wandtablet ohne Anmeldung offen bleiben kann) und sind durch ein langes
  Zufallstoken geschützt; verglichen wird mit `hash_equals`.
- **`?selftest=1`** beantwortet, ob das Token noch stimmt, **ohne dass etwas
  passiert** — kein Gerätekontakt, kein Schreibzugriff. Ein falsches Token
  bekommt dieselbe Abweisung wie sonst auch.
- Je Seite ist eine PIN möglich. Geprüft wird die PIN **der Seite, von der der
  Druck kam** — deshalb ist `&seite=` bei jedem schaltenden Aufruf Pflicht.
  Die PIN steht nur als Prüfwert (`password_hash`) in `seiten.json`; eine
  Klartext-PIN aus einer älteren Fassung wird beim ersten Lesen umgewandelt
  und gilt unverändert weiter. Nach fünf Fehlversuchen ist die PIN der Seite
  fünf Minuten gesperrt, jede weitere Sperre dauert doppelt so lang
  (höchstens einen Tag); jeder Fehlversuch steht gebremst mit Absender im
  Protokoll, nie mit der PIN.
- **Tablets ohne PIN:** Im Reiter *Einstellungen* lässt sich eine Liste von
  Absender-Adressen eintragen, die für Seiten mit PIN keine PIN brauchen, auch
  nicht während einer Sperre (ab Werk leer). Maßgeblich ist allein die Adresse
  der Verbindung (`REMOTE_ADDR`); Kopfzeilen wie `X-Forwarded-For` werden nie
  gelesen. Hinter einem Reverse Proxy sieht der LoxBerry nur den Proxy — eine
  Freigabe seiner Adresse gilt dann für jeden, der über ihn kommt.
- Geschaltet werden kann **nur, was auf einer Seite steht**, und nur mit den
  Befehlen, die die Kacheltabelle für genau diesen Bausteintyp nennt. Bei einer
  Szene wird **jeder Schritt einzeln** geprüft — sie ist keine Abkürzung an der
  Prüfung vorbei. Beides wird zweimal geprüft: am Endpunkt und im Dienst.
- Zugangsdaten liegen in `zugang.json` mit Rechten 0600 — nie in der
  angezeigten Konfiguration, nie auf der Kommandozeile, nie in der Adresse.
  `dashboard.json` (sie trägt das Aktionstoken) und `seiten.json` (sie trägt
  die PIN-Prüfwerte) haben ebenfalls die Rechte 0600.
  Der Wert eines Kennworts wird nirgends angezeigt, auch nicht verkürzt.
- Eingaben, die nicht zum Muster passen, werden **abgelehnt und benannt**, nie
  stillschweigend zurechtgebogen.
- **Kachel Textbefehl (seit 0.9.50, ab Werk aus):** Das Aktionstoken von Alexa NG
  liest nur der LoxBerry, bei jedem Druck aus der Datei von Alexa NG, und schickt es
  allein an `127.0.0.1` im Rumpf eines POST. Es steht in keiner Antwort an das Tablet,
  keiner Nutzlast, keinem Protokoll, nicht in `seiten.json` und nicht in der Sicherung.
  Ein Textbefehl wirkt, als hätte jemand den Satz zum Echo gesagt – freigegeben wird
  er in Alexa NG, und nur dort freigegebene Namen gehen hinaus.

## Was ungeprüft bleibt

Ob die Token-Anmeldung auf **Ihrer** Firmware durchgeht und wie flüssig sich
das Dashboard bei Ihrer Anzahl Bausteine anfühlt. Anmeldung und Kachel-Befehle
sind an *einer* Anlage gemessen (07.09.2026, 17.2.8.28) — das ist keine
Zusage für jede. Für beide Fragen gibt es im Reiter *Test* je einen Knopf, der
sie an Ihrer Anlage **misst** statt sie zu vermuten.

Namentlich ungeprüft und deshalb hier genannt:

- **`jdev/sps/io/{uuid}/state`** als HTTP-Notnagel steht in keinem der beiden
  Loxone-Dokumente. Der Knopf *HTTP-Notnagel messen* probiert es an einem
  Baustein Ihrer Anlage aus.
- **Die Wetter- und Zeitschaltuhr-Kachel** ist aus den Binärstrukturen des
  Dokuments gebaut (Kennung 7 und 4) und gegen eine Attrappe gemessen, die
  ihre Pakete ebenfalls aus dem Dokument packt — aber nie gegen einen echten
  Wetterdienst. Insbesondere die Zuordnung der Zahl in `weatherType` zum
  Klartext kommt aus `weatherTypeTexts` Ihrer Anlage; fehlt dort ein Eintrag,
  steht die Zahl da statt einer erfundenen Beschreibung.
- **Der Weg für gesicherte Bausteine** ist aus dem Dokument gebaut und gegen
  eine Attrappe gemessen, die den erwarteten Hash ebenfalls aus dem Dokument
  rechnet — nicht aus diesem Quelltext. Am Gerät geprüft ist er nicht.
- **Tafeln über MQTT** sind gegen einen nachgebauten Broker auf `127.0.0.1`
  gemessen (MQTT 3.1.1, mit und ohne Retain-Merkmal), nicht gegen den
  Mosquitto eines LoxBerry und nicht mit dem MQTT-Gateway.
- **Der Entwurf im Designer:** Weist das Plugin einen Aufbau ab, steht er
  danach als Entwurf im Designer, die beanstandeten Stellen rot umrandet;
  gespeichert bleibt der vorige Stand, eine PIN reist nie mit. Das Skript des
  Designers ist dafür mit Node.js an einer nachgebauten Seitenstruktur
  gemessen, nicht in einem Browser.
- **Die Kachel Textbefehl** (neu in 0.9.50) ist gegen eine nachgebildete Alexa NG und
  gegen die echte Alexa NG 1.0.21 ohne Amazon-Anmeldung gemessen – bis zu deren Antwort
  „nicht angemeldet“. Ob ein Echo den Satz ausführt, ist nicht gemessen, ebenso wenig
  der Weg, wenn der Webserver des LoxBerry auf https umleitet (dann sendet diese
  Fassung nicht und sagt es).
- **Die Marke „Aktualisierung läuft"** (neu in 0.9.23) ist in WSL mit einem
  nachgestellten Installer-Ablauf gemessen, nicht an einem LoxBerry. Der
  Benutzerwechsel auf `loxberry` und Apache sind dabei nicht nachgebildet.

## Grundlage

*Communicating with the Miniserver* **17.0** und *Structure File* **17.0**
(beide 31.03.2026, `1700_Communicating-with-the-Miniserver.pdf` und
`1700_Structure-File.pdf`, frei abrufbar unter loxone.com/enen/kb/api/).

Bis 0.9.5 war gegen Fassung 16.0 gebaut. Der Abgleich auf 17.0 hat drei
Stellen geändert:

- **Alarm** — `nextLevelDelay` und `sensors` sind seit Config 13.0
  abgekündigt; an ihre Stelle treten `nextLevelAt` und `armedAt`, beides
  Unix-Zeitstempel. Die Kachel zeigt daraus die laufende Verzögerung.
- **Radio** — die Namen der Ausgänge stehen in den Details unter `outputs`,
  die Beschriftung für „nichts gewählt" unter `allOff`. Vorher standen dort
  fest die Knöpfe 1, 2 und 3: bei einem Baustein mit acht Ausgängen waren
  fünf nicht erreichbar. `next` und `prev` gibt es seit 13.3.1.10.
- **Meter** — `totalDay` und `totalWeek` gibt es seit 13.01.

Ausdrücklich **unverändert richtig**: der Raumregler V2 (alle sieben
Zustände und beide Befehle stehen so im Dokument), die Anmeldung, die
Ereignistabellen und die Kopfstruktur. Die Neuerungen der Fassung 17.0
selbst (Remote Connect, neue Adresse zur Auflösung der externen Adresse,
Fancoils am Raumregler, Präsenz-Befehle) berühren dieses Plugin nicht: es
spricht den Miniserver im eigenen Netz an und schaltet keine Fancoils.

Die Änderungen je Fassung stehen in der Commit-Nachricht und auf der
GitHub-Release-Seite zum jeweiligen Tag — nicht hier. Eine dritte Kopie
derselben Aussage läuft zwangsläufig aus dem Takt; genau das war der README
bis 0.9.5 passiert, die noch 0.9.1 beschrieb.

**Und es ist wieder passiert.** Unter diesem Absatz stand bis 0.9.12 ein
Abschnitt „Fassung 0.9.12 — der Stat-Zwischenspeicher", also genau die
vierte Kopie, gegen die der Absatz darüber sich ausspricht; die Kopfzeile
dieser Datei nannte gleichzeitig noch die Fassung 0.9.7 und behauptete, das
Plugin sei am Miniserver ungeprüft — fünf Fassungen und eine Messung am
Gerät später. Der Abschnitt ist entfernt, der Inhalt steht auf der
Release-Seite zu `v0.9.12`. Eine Regel, die man im selben Text bricht, ist
keine.
