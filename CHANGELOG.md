# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- **Fristen-Erinnerung in der Nextcloud-Glocke**: Neben E-Mail und Talk meldet VertragsWerk anstehende Kündigungsfristen und Vertragsenden jetzt als Nextcloud-Benachrichtigung. Die Meldung verschwindet, sobald sie nicht mehr stimmt (Papierkorb, Archiv, beendet, gekündigt, Frist verstrichen, kein Zugriff mehr). Jedes Konto schaltet sie unter Einstellungen, Benachrichtigungen ein (oder per API über `notificationReminder`); sie ist standardmäßig aus
- **API v1 für mobile Apps** (nur lesend): Capabilities, Vertragsliste mit Suche und Seiten, Vertrag mit Hauptdokument, Fristen und laufende Kosten (Gesamtsumme; nach Kategorie mit WerkPlus) unter `/apps/contractmanager/api/v1`, dazu `contractmanager` in den Nextcloud-Capabilities. Beschrieben in `docs/api.md`
- **Zugang für die Handy-App**: Die API v1 liefert Daten nur mit Firmenlizenz, im 30-Tage-Test oder mit einem eigenen Handy-Abo der Person. Oberfläche im Browser und KI-Zugriff bleiben unverändert. `occ contractmanager:seat:reset` setzt den gespeicherten Abo-Stand eines Kontos zurück (#618)

## [1.18.0] - 2026-12-24

### Added
- **Link zum Quellcode**: Unten in der Navigation führt „Quellcode (AGPL)“ zum Quellcode der installierten Version (#608)

### Changed
- **KI-Zugriff für eine ganze Person sperren (WerkPlus)**: Die Sperre in der Verwaltung gilt jetzt für alle Schlüssel und verbundenen Werkzeuge einer Person, auch für später angelegte. Die Knöpfe heißen „Person sperren“ und „Person entsperren“. Ein Widerruf hebt eine Sperre nicht auf.
- Für KI-Schlüssel gibt es keine Fehlversuchsbremse mehr. Ein gültiger Schlüssel hinter einem gemeinsamen Proxy bleibt dadurch nutzbar, auch wenn von derselben Adresse falsche Schlüssel kommen.
- Wer die VertragsWerk-Rolle verliert, kann die eigenen KI-Schlüssel weiter widerrufen, auf der Seite „Kein Zugriff auf VertragsWerk“.
- Wartung: nc-app-tooling 1.33.0. Das Release liefert die PHP-Bibliotheken aus dem geprüften Stand im Git aus und prüft sie vorher auf bekannte Sicherheitslücken.

### Security
- Die Bibliotheken für PDF-Berichte und für das Auslesen von PDF-Dateien sind aktualisiert (tcpdf 7, pdfparser 2.15) und schließen bekannte Sicherheitslücken. Sie liegen jetzt in einem eigenen Namensraum und kommen anderen Apps mit denselben Bibliotheken nicht mehr in die Quere (#596)
- axios 1.23.0 und semver 7.8.6 schließen bekannte Lücken in der Oberfläche

## [1.17.3] - 2026-12-11

### Fixed

- Die Vertragsanalyse über OpenAI funktioniert mit den neuen Modellen. VertragsWerk schickt die Längengrenze der Antwort jetzt so, wie OpenAI sie für diese Modelle verlangt. War ein neues Modell eingetragen, scheiterte die Analyse bisher mit der Meldung „Unsupported parameter: 'max_tokens'“. Andere OpenAI-kompatible Server wie Ollama, LM Studio oder Mistral bekommen wie bisher eine feste Grenze von 2048 Tokens.

### Changed

- Ist bei OpenAI kein Modell eingetragen, nimmt VertragsWerk jetzt `gpt-6-luna`. OpenAI schaltet `gpt-4o` am 14. Januar 2027 ab und nennt `gpt-6-luna` als Nachfolger. Wer `gpt-4o` oder ein anderes älteres Modell ausdrücklich eingetragen hat, sollte es in der Verwaltung unter KI-Vertragsanalyse ändern. Bei Modellen, die weniger als 16.000 Tokens antworten dürfen, meldet OpenAI jetzt einen Fehler.

## [1.17.2] - 2026-12-08

### Added
- **Erinnerung vor dem Auslaufen gekündigter Verträge**: Ein gekündigter Vertrag mit aktiver Erinnerung meldet sich jetzt vor dem Datum „Gekündigt zum“ (oder vor dem Vertragsende), per E-Mail, in Talk und im Kalender-Abo. So lässt sich rechtzeitig entscheiden, ob der Vertrag doch verlängert werden soll. Liegt das Datum beim Update schon im Erinnerungsfenster, kommt die Erinnerung beim nächsten Lauf der Hintergrundaufgabe; ist es schon vorbei, kommt keine (#587)
- **Fertige Befehle für KI-Werkzeuge**: Nach dem Erzeugen eines Schlüssels unter Einstellungen › KI-Zugriff zeigt VertragsWerk die Befehle für Claude Code, OpenCode und Cursor mit dem neuen Schlüssel zum Kopieren. OpenCode ist neu dabei (#589)

### Changed
- Die Verwaltung des KI-Zugriffs über MCP trennt Empfehlungen (etwa Audit-Log) von dem, was den Endpunkt sperrt, und zeigt bei eingeschaltetem Endpunkt den nächsten Schritt. Die Anmeldung über claude.ai mit oidc steht in einem eigenen, eingeklappten Bereich. Die Anleitung in der README beginnt mit den Schritten ohne occ (#589)

### Fixed
- War der MCP-Endpunkt schon vor 1.16 eingeschaltet, blieb er nach dem Update geschlossen, weil die Endpunkt-URL fehlte. VertragsWerk setzt sie jetzt beim Öffnen der Verwaltung (#589)

## [1.17.1] - 2026-12-08

### Fixed
- KI-Vertragsanalyse über den Nextcloud-Assistenten: Die Abfrage einer laufenden Analyse ist jetzt gegen Anfragen von fremden Seiten geschützt. Ein Browser-Tab, der beim Update noch offen war, meldet bei der Analyse einen Fehler, bis er neu geladen wird (#565)
- Wird das Formular während der Dateiauswahl geschlossen und wieder geöffnet, startet die alte Auswahl keine Analyse mehr im neuen Formular (#565)
- Text aus gescannten Dokumenten kann die Anweisungen an die KI nicht mehr über abgewandelte Markierungen umgehen (#565)

## [1.17.0] - 2026-12-06

### Added
- **Ende von WerkPlus melden**: Endet WerkPlus (Ablauf, Kündigung oder Sperre), bekommen die Administratoren einmal eine Nextcloud-Benachrichtigung, welche Funktionen von VertragsWerk jetzt aus sind, mit Link zum Verlängern. Auch ohne Verbindung zum Lizenzserver; nicht beim Ende eines Testzeitraums oder einer freien Lizenz, auch wenn diese erst nach Ablauf gesehen wird (#573)
- **Sichtbarkeit für weitere Personen und Gruppen (WerkPlus)**: Ein eingeschränkter Vertrag kann zusätzlich für ausgewählte Personen und Nextcloud-Gruppen sichtbar gemacht werden, sofern diese eine Rolle in VertragsWerk haben. Ohne WerkPlus lassen sich keine neuen Freigaben anlegen; gespeicherte bleiben erhalten, wirken aber nicht, und der Vertrag ist wie bisher nur für Ersteller, Zuständige und Administratoren sichtbar. Freigaben gelöschter Konten und Gruppen werden entfernt (#304)
- **Einnahmen erfassen**: Ein Vertrag kann statt Kosten eine Einnahme sein, etwa eine Vermietung. Im Formular gibt es dafür den Schalter „Einnahme statt Kosten“. Die Liste zeigt Einnahmen grün mit Plus, die Kachel „Monatliche Kosten“ zählt nur Kosten und nennt die Einnahmen darunter. Die Kostenübersicht weist Kosten, Einnahmen und Saldo getrennt aus. Wer bisher negative Beträge eingetragen hat, sieht diese Verträge jetzt als Einnahmen; dadurch steigt die Kachel „Monatliche Kosten“, weil Einnahmen nicht mehr von den Kosten abgezogen werden. In CSV-Exporten bleiben Einnahmen negative Beträge (#411)

### Changed
- Der Schalter „Privater Vertrag (nur für mich sichtbar)“ heißt jetzt „Eingeschränkter Vertrag“ und nennt darunter, wer den Vertrag sieht. Die Bezeichnung war schon vorher ungenau, weil auch Zuständige und Administratoren private Verträge sehen (#304)

### Fixed
- Liste, Filter, Suche und Formular zeigen bei einer zuständigen Gruppe deren Anzeigenamen statt der Kennung; lange Namen werden im Feld „Zuständig“ nicht mehr abgeschnitten (#571)
- Die Personensuche im Feld „Zuständig“ findet Personen jetzt auch über ihre Kennung, nicht nur über den Anzeigenamen. Gruppen, die nicht zum Suchtext passen, werden nicht mehr vorgeschlagen (#304)

## [1.16.0] - 2026-12-05

### Added
- **Gruppe als Verantwortliche (WerkPlus)**: Statt einer Person kann eine Nextcloud-Gruppe für einen Vertrag zuständig sein. Alle Mitglieder erhalten die Erinnerungen, sehen den Vertrag auch wenn er privat ist und zählen als Betreuer. Ohne WerkPlus lassen sich keine neuen Gruppen zuweisen; gespeicherte Gruppen bleiben erhalten, wirken aber nicht, und die Erinnerungen gehen an den Ersteller des Vertrags. Gelöschte Gruppen werden aus den Verträgen entfernt (#536)
- **KI-Zugriff per App-Schlüssel (WerkPlus)**: Unter Einstellungen › KI-Zugriff lässt sich ein persönlicher Schlüssel für KI-Werkzeuge wie Claude Code erzeugen, lesend oder mit Schreibrecht, mit Ablaufdatum und jederzeit widerrufbar. Die Verwaltung legt die Laufzeit fest, sieht die Zugriffe und kann einzelne sperren (#561)
- **KI-Analyse über den Nextcloud-Assistenten**: Die Vertragsanalyse kann wahlweise einen eigenen KI-Anbieter oder den Nextcloud-Assistenten nutzen. Bestehende Installationen bleiben auf der eigenen Eintragung (#565)

### Changed
- Kontaktadresse im App Store ist jetzt support@werkwolke.de (#557)
- Wartung: nc-app-tooling 1.28.0, dompurify 3.5.1, Reihenfolge in info.xml an das App-Store-Schema angepasst

## [1.15.0] - 2026-12-03

### Added
- **KI-Zugriff über MCP (WerkPlus)**: Claude (claude.ai, Claude Desktop, Claude Code) kann VertragsWerk als Connector nutzen. Die Anmeldung läuft per OAuth über die App „OpenID Connect Provider“ als die jeweilige Person. Claude sieht und ändert nur, was diese Person auch in VertragsWerk sieht und ändern darf: Verträge auflisten und lesen, Kategorien, anstehende Fristen, Verträge anlegen und ändern, Kündigung eintragen. Löschen, Archivieren, Übertragen und Einstellungen bleiben der Oberfläche vorbehalten. Jede Änderung steht im Audit-Log. Einrichtung unter Verwaltung › KI-Zugriff über MCP, Anleitung im README (#539)

### Fixed
- **KI-Vertragsanalyse mit Claude**: Ohne eingetragenes Modell schlug die Analyse fehl, weil die Vorgabe auf einen ungültigen Modellnamen zeigte. Vorgabe ist jetzt `claude-sonnet-5-5`. Neuere Claude-Modelle werden korrekt ausgewertet. Unbekanntes Modell, Ablehnung oder abgeschnittene Antwort ergeben eine verständliche Meldung (#555)

### Security
- XML-Parser (fast-xml-parser) auf 5.12.1 aktualisiert (GHSA-7cfw-w2rf-f3jc)

### Changed
- Wartung: nc-app-tooling 1.26.0, cross-spawn 7.1.2

## [1.14.1] - 2026-12-02

### Security
- PDF-Textauslesung (smalot/pdfparser) auf 2.14.0 aktualisiert. Die Vorversion ließ sich mit einer präparierten PDF-Datei lahmlegen (GHSA-4w9h-57gf-h3px)

### Fixed
- **Eigener KI-Server im lokalen Netz**: Eine API-URL mit lokaler Adresse (z. B. `http://192.168.1.10:1234/v1` für LM Studio oder Ollama) wurde beim Speichern still durch die Vorgabe ersetzt und wäre ohnehin vom Nextcloud-HTTP-Client blockiert worden. Sie wird jetzt gespeichert und erreicht. Lokaler Zugriff gilt nur für tatsächlich lokale Ziele und dann ohne Weiterleitungen. Bei eigener URL ist der API-Schlüssel optional, ohne Schlüssel wird kein Auth-Header gesendet. Eine ungültige URL meldet die Verwaltung mit einem Hinweis, statt sie zu verwerfen (#544)
- Erinnerungen zum WerkPlus-Testzeitraum verschwinden, sobald sie überholt sind: „7 Tage vorher“ ab der 1-Tag-Stufe, beide nach Testende oder wenn ein gekaufter Schlüssel aktiv ist (#532)

### Changed
- Wartung: vue 3.5.46, nc-app-tooling 1.25.0, GitHub Actions aktualisiert; Tests zu Erinnerungen und Kalenderfristen laufen mit festem Stichtag

## [1.14.0] - 2026-11-18

### Added
- **WerkPlus in der Verwaltung**: Unter Verwaltung › WerkPlus lässt sich WerkPlus 30 Tage testen oder ein Schlüssel eintragen. Angezeigt werden Tarif, Laufzeit, Testzeitraum und letzte Prüfung. Der Schlüssel gilt für die ganze Nextcloud und wird mit den anderen Werk-Apps geteilt. Zum Lizenzserver gehen nur Schlüssel, Instanz-ID und App-Versionen, nie Vertrags- oder Personendaten. Alles, was VertragsWerk bisher konnte, bleibt frei (#523)
- **Berichte (WerkPlus)**: Vertragsspiegel, Kostenübersicht und Fristenvorschau (3, 6 oder 12 Monate) als PDF und CSV. Ein Bericht enthält nur Verträge, die die Person auch in der Liste sieht. Ohne WerkPlus nennt das Fenster WerkPlus als Grund und verlinkt die Freischaltung (#521)
- **Erinnerungen zum Testzeitraum**: Admins bekommen 7 Tage und 1 Tag vor Ende des WerkPlus-Testzeitraums und einmal danach eine Nextcloud-Benachrichtigung. Sind mehrere Werk-Apps installiert, kommt jede Erinnerung nur einmal (#519)
- **Leitwährung**: Persönliche Einstellung unter Einstellungen › Betragsangabe. Die Kachel „Monatliche Kosten“ summiert in dieser Währung, neue Verträge starten mit ihr. Andere Währungen werden ohne Umrechnung gesondert gezählt (#522)

### Changed
- Links zu Funktionen, Preisen und Testzeitraum führen auf werkwolke.de (#519)
- „Netto/Brutto“ als Vorgabe für neue Verträge wirkt sofort, ohne die Seite neu zu laden (#522)
- Wartung: vite und @vitejs/plugin-vue aktualisiert; `composer.lock` wird mitgeführt, ausgeliefert werden nur die benötigten TCPDF-Schriften

## [1.13.0] - 2026-11-13

### Added
- **Anrede nach Sprache**: Wer in Nextcloud „Deutsch“ eingestellt hat, wird geduzt, mit „Deutsch (Förmlich: Sie)“ gesiezt. Für „English (UK)“ gibt es eine eigene Übersetzung. Bisher zeigte die App bei diesen beiden Sprachen die Browsersprache. Erinnerungs-Mail und Talk-Erinnerung kommen jetzt in der Sprache des Empfängers statt in der Standardsprache des Servers (#503)
- Vertragstyp-Filter: „Unbefristet“ ist auswählbar. „Festlaufzeit“ heißt dort jetzt „Befristet“ wie im Vertragsformular (#487)

### Fixed
- **Status-Filter und Status-Anzeige passen zusammen**: Der Filter bietet genau die Begriffe an, die in der Liste stehen (Geplant, Laufend, Kündigungsfrist endet, endet, Gekündigt, Beendet), und findet genau diese Verträge. „Abgelaufen“ ist in „Beendet“ aufgegangen. Die Kachel „Aktive Verträge“ zählt abgelaufene befristete Verträge nicht mehr mit, und der Kopf des Vertragsfensters zeigt denselben Status wie die Liste (#495)
- **Status-Filter**: Das Feld ist beschriftet, einzeilig und so hoch wie die übrigen Filter. Mehrere Status lassen sich nacheinander an- und abwählen (#493)
- **Fristtag und Endtag**: Am Tag der Kündigungsfrist sprang die Liste schon auf die Frist des nächsten Jahres, und die Warnung „Kündigungsfrist endet“ verschwand. Frist- und Endtag gelten jetzt bis zum Tagesende als heute. Eine noch nicht verschickte Erinnerung kann auch am Fristtag selbst rausgehen (#501)
- **Datum in Zeitzonen westlich von UTC** (z. B. Amerika): Liste, Status und Filter zeigten Daten einen Tag zu früh (#499)
- **Erinnerungen und Statuswechsel kurz nach Mitternacht**: Die Hintergrundjobs bestimmen „heute“ in der Zeitzone des Empfängers bzw. des Servers statt in UTC. Bisher konnte zwischen 0 und 2 Uhr eine Erinnerung für eine schon abgelaufene Frist rausgehen, und Verlängerung, „Beendet“ und Archiv griffen bis zu zwei Stunden zu spät (#512)
- Vertragsliste: Beendete Verträge zeigen „Endete am“ statt „Läuft bis“. Der englische Chip „Notice period ending“ passt in die Statusspalte (#498)

### Changed
- Wartung: vue 3.5.45, sass 1.108, fast-xml-parser 5.12.0; neue CI-Prüfung gegen Kalendertage aus der UTC-Uhr (#515, #512)

**Hinweis zum Update:** Der Statuswechsel um Mitternacht richtet sich nach `default_timezone` in der `config.php`. Ohne diesen Eintrag rechnet der Server weiter in UTC. Erinnerungen nutzen die Zeitzone des jeweiligen Nutzers und sind davon unabhängig.

## [1.12.0] - 2026-11-07

### Added
- **Filter nach Frist und Kosten**: Die Filterleiste der Vertragsliste hat zwei neue Felder. „Frist / Ende in 30, 60, 90 oder 180 Tagen“ richtet sich nach dem Datum in der Spalte „Frist / Ende“, also nach der Kündigungsfrist bei Verträgen mit Verlängerung und sonst nach dem Laufzeitende. „Monatskosten ab“ vergleicht den auf den Monat umgerechneten Betrag, Einmalzahlungen fallen dabei heraus. Beide Filter werden wie die übrigen gespeichert, und die Kennzahlen folgen der gefilterten Liste (#64)

### Fixed
- **Laufzeitende im Vertragsfenster**: „Endet“ oben im Vertrag zeigt bei automatischer Verlängerung jetzt das aktuelle Laufzeitende und bei einer Kündigung das „Gekündigt zum“. Bisher stand dort das ursprünglich eingetragene Enddatum, auch wenn es längst vorbei war (#479)
- **Kündigen über den Status**: Wer den Status auf „Gekündigt“ stellt, bekommt bei leerem „Gekündigt am“ das heutige Datum eingetragen, „Gekündigt zum“ wird mit dem Laufzeitende vorbelegt. Bisher blieb der Vertrag ohne Datum, die Liste zeigte ein vergangenes Ende, und er wurde nie automatisch beendet. Solche Verträge zeigen in der Liste jetzt „Gekündigt“ statt fälschlich „Beendet“ (#479)
- **Status-Filter**: „Geplant“ und „Kündigungsfrist endet“ bleiben nach dem Neuladen ausgewählt (#483)
- Die Status-Pille oben rechts im Vertragsfenster überdeckt nicht mehr den Schließen-Knopf (#481)

### Changed
- Wartung: `@nextcloud/vue` 9.14.1, sass 1.107.0, follow-redirects 1.16.2 (#476, #478)

**Hinweis zum Update:** Verträge, die früher nur über den Status gekündigt wurden, haben kein „Gekündigt am“ und werden deshalb nicht automatisch beendet. Bitte dort „Gekündigt am“ nachtragen.

## [1.11.1] - 2026-10-31

### Fixed
- **Automatisches Backup in der Aktivität**: Die nächtliche Sicherung erscheint in der Aktivität jetzt als eigene Aktion („Sie haben … erstellt“) statt als „"Entferntes Konto" hat … erstellt“. Das gilt auch für das Löschen alter Sicherungen. Der Zeitstempel im Dateinamen folgt jetzt der eigenen Zeitzone statt UTC (#466)

### Changed
- Wartung: Sass-Funktion `nth()` auf `list.nth()` umgestellt, keine sichtbare Änderung

## [1.11.0] - 2026-10-30

### Added
- **Vertragspartner mit Kontakt verknüpfen**: Im Vertrag lässt sich unter dem Vertragspartner ein Kontakt aus den eigenen oder geteilten Adressbüchern auswählen. Der Vertrag merkt sich nur die Verknüpfung; E-Mail, Telefon und Adresse kommen beim Öffnen live aus dem Adressbuch, dazu ein Link „In Kontakte öffnen“. Wer das Adressbuch nicht sehen kann, bekommt statt der Daten einen Hinweis. Der Vertragspartner als Text bleibt Pflicht; ist er leer, wird er beim Auswählen aus dem Kontakt übernommen. Backup und Kontoumzug nehmen die Verknüpfung mit (#452)

### Fixed
- **Backup einlesen**: Schon vorhandene Verträge werden jetzt gegen alles geprüft, was man in VertragsWerk sieht, also auch gegen geteilte Verträge von Kollegen und archivierte Verträge. Liest ein Editor das Backup eines Kollegen ein, entstehen keine Kopien mehr. Verträge, die im Papierkorb liegen, werden übersprungen; die Vorschau zählt sie getrennt und verweist auf den Papierkorb. Private Verträge anderer bleiben beim Abgleich außen vor (#457)

### Security
- Abhängigkeiten mit Sicherheitsupdates aktualisiert, unter anderem dompurify (kritisch), postcss-selector-parser, follow-redirects und source-map-js (#463)

### Changed
- Wartung: `@nextcloud/vue` 9.14.0, `@nextcloud/dialogs` 7.6.0, vite 7.3.7, sass, happy-dom 21 (#468, #469)

**Hinweis zum Update:** Mit dieser Version kommt die neue Datenbankspalte für die Kontakt-Verknüpfung; die Migration läuft beim Update automatisch.

## [1.10.0] - 2026-10-15

### Added
- **Backup einlesen**: Sicherungsdateien von VertragsWerk (Auto-Backup, `occ contractmanager:export`, Nextcloud-Kontoumzug) lassen sich wieder einlesen, auch auf einer anderen Nextcloud. In den Einstellungen unter Auto-Backup wählt man die Datei aus den eigenen Dateien, sieht eine Vorschau mit den Zahlen und liest dann ein; nur für Administratoren und Editoren. Eigene Verträge mit gleichem Namen, Anbieter und Beginn werden übersprungen, sodass wiederholtes Einlesen nichts verdoppelt. Fehlende Kategorien werden angelegt, Verweise auf Ordner und Dokumente bleiben erhalten; die Vorschau zählt, welche davon hier nicht gefunden werden. Dazu der Befehl `occ contractmanager:import --user --file [--dry-run]` (#446)
- **Zahlweise „Wöchentlich“**: Verträge können wöchentlich bezahlt werden. Die Kachel „Monatliche Kosten“ rechnet den Wochenbetrag mit 52/12 (rund 4,33) auf den Monat um (#445)

### Changed
- Der Import beim Nextcloud-Kontoumzug (user_migration) nutzt dieselbe Logik wie „Backup einlesen“ und überspringt damit ebenfalls schon vorhandene Verträge. Eine Sicherung mit unbekanntem Format wird abgelehnt statt teilweise eingelesen (#446)

## [1.9.0] - 2026-10-02

### Added
- **Menü „Neuerungen“**: Unten in der Seitenleiste öffnet ein dauerhafter Eintrag das „Was ist neu?“-Fenster mit allen bisherigen Neuerungen, nach Version gruppiert. Das automatische Fenster nach einem Update bleibt unverändert; Nachlesen markiert nichts als gesehen (#427)
- **Feste Uhrzeit für das automatische Backup**: In den Backup-Einstellungen lässt sich zusätzlich zum Intervall eine volle Stunde wählen (00 bis 23 Uhr, in der eigenen Zeitzone). Die Sicherung läuft dann täglich, wöchentlich oder monatlich zu dieser Uhrzeit und wandert nicht mehr mit dem Zeitpunkt der letzten Sicherung mit, auch nicht über die Zeitumstellung. Ohne Uhrzeit bleibt alles wie bisher (#399)

### Changed
- **Papierkorb sichert Löschungen durch andere ab**: VertragsWerk merkt sich jetzt, wer einen Vertrag in den Papierkorb gelegt hat, und zeigt es dort als „Gelöscht von" an. Legt jemand einen fremden Vertrag in den Papierkorb, bekommt der Eigentümer (Zuständiger, sonst Ersteller) eine Nextcloud-Benachrichtigung; sie verschwindet von selbst, sobald der Vertrag wiederhergestellt oder endgültig gelöscht ist. Wiederherstellen darf jetzt, wer den Vertrag auch hätte löschen dürfen, dazu Ersteller und Zuständiger; der Papierkorb zeigt jedem genau diese Verträge. Endgültig nach 30 Tagen gelöscht werden nur noch Verträge, die ihr Eigentümer selbst gelöscht hat. Von anderen gelöschte Verträge bleiben, bis jemand sie wiederherstellt oder ein Administrator sie endgültig löscht (#438)
- **Hinweis zum Update:** Verträge, die schon vor diesem Update im Papierkorb lagen, werden nicht mehr automatisch gelöscht, weil nicht bekannt ist, wer sie gelöscht hat. Ein Administrator kann sie über „Papierkorb leeren" entfernen (#438)
- Wartung: nc-app-tooling auf v1.17.0; die Prüfung der `whatsnew.json` läuft jetzt zentral in der CI (#431). Abhängigkeiten aktualisiert (`@nextcloud/vue` 9.13.1, axios 1.20.0, dompurify 3.4.16, sass)

### Fixed
- **Zugriff nur mit Rolle**: Verträge, Archiv, Papierkorb, Vertragspartner und Kategorien liefert VertragsWerk nur noch an Konten mit einer Rolle (Administrator, Editor oder Betrachter). Bisher erhielt jedes Konto, für das die App freigeschaltet ist, auch ohne Rolle alle nicht-privaten Verträge. Das KI-Auslesen von PDFs setzt jetzt Bearbeitungsrechte voraus. Wer keine Rolle hat, sieht statt einer leeren App den Hinweis, sich an die Nextcloud-Administration zu wenden
- Der App-Name und die Version, die VertragsWerk an die Nextcloud-Oberflächenbibliothek meldet, stammen jetzt aus `package.json` und `appinfo/info.xml` statt aus festen Werten (bisher „CONTRACTMANAGER“ und „0.5.4“). Heute ohne sichtbare Wirkung, verhindert falsche Angaben, sobald ein Einstellungsdialog dazukommt (#428)

## [1.8.0] - 2026-09-25

### Added
- **„Was ist neu?"-Fenster**: Nach einem Update zeigt VertragsWerk einmalig, was sich geändert hat — einmal je Person und Version, wegklickbar per Knopf, X oder Escape. Die Inhalte liegen als Datei im App-Paket, es wird nichts nachgeladen. Bei einer Neuinstallation bleibt das Fenster aus, niemand wird mit einer Änderungsliste begrüßt. Fällt etwas aus, bleibt es ebenfalls aus und blockiert die App nie (#415)

### Changed
- Mindestversion auf **Nextcloud 33** angehoben (`min-version`; `max-version` bleibt 35). Ohne `<database>`-Deklaration begrenzte NC bei min-version 32 Bezeichnernamen auf die scharfen Oracle-11-Grenzen (30/27/22 Zeichen); seit NC 33 gilt stattdessen eine einheitliche Grenze von 63 Zeichen (nextcloud/server#51593), zudem korrigiert NC 33 die NOT-NULL-Boolean-Behandlung selbst. Oracle bleibt installierbar (kein `<database>`-Ausschluss). Nutzerinnen und Nutzer auf NC 32 erhalten kein Update mehr; die Produktivinstanzen laufen auf NC 34 (nc-app-tooling#15)

## [1.7.1] - 2026-09-21

### Changed
- VertragsWerk ist jetzt für Nextcloud 35 freigegeben (unterstützt werden NC 32 bis 35). Die Unit-Suite läuft grün gegen die OCP-Schnittstellen von NC 35. Keine der von der App genutzten APIs wurde entfernt oder geändert. Die PHP-Untergrenze der App bleibt bei 8.2. Nextcloud 35 selbst verlangt mindestens PHP 8.3; für Nextcloud 32 bis 34 ändert sich nichts (#414)

### Fixed
- Wartung: Der wöchentliche Kompatibilitäts-Wächter und die Unit-Test-Läufe scheiterten an einem neuen Nextcloud-Major, sobald dieses die PHP-Untergrenze anhob. Das geschah noch bevor ein einziger Test lief, gemeldet wurde es aber fälschlich als „API-Änderung". Die Test-Läufe wählen die geprüften Nextcloud-Versionen jetzt passend zur jeweiligen PHP-Version aus, und der Wächter benennt beide Fehlerursachen getrennt. Zusätzlich wird gegen PHP 8.5 getestet (#414)

## [1.7.0] - 2026-09-05

### Added
- Automatisches Backup: In den Einstellungen zeigt VertragsWerk jetzt, wann zuletzt gesichert wurde und wann die nächste Sicherung fällig ist. Ein Button „Jetzt sichern" löst eine Sicherung sofort aus, ohne auf den nächsten Intervall-Zeitpunkt zu warten (#397)

### Fixed
- Automatisches Backup: Der Sicherungsrhythmus wanderte Tag für Tag um bis zu einer Stunde nach hinten (z. B. rund 25 statt 24 Stunden bei täglicher Sicherung), weil als „zuletzt gesichert" der tatsächliche – durch die stündliche Prüfung leicht verspätete – Zeitpunkt gespeichert und zum neuen Ausgangspunkt wurde. Der Zeitplan wird jetzt an feste Intervalle verankert, sodass sich keine Verspätung mehr aufsummiert; verpasste Läufe (z. B. Server war aus) werden zu einer einzigen Nachhol-Sicherung zusammengefasst (#375)

## [1.6.0] - 2026-08-28

### Added
- Kalender-Abo: Vertragsfristen lassen sich als schreibgeschützter Kalender (ICS) in der Nextcloud-Kalender-App abonnieren. Pro Vertrag erscheint ein Ganztags-Termin an der Kündigungsfrist (bzw. dem Vertragsende). Enthalten sind nur die Verträge, für die man ohnehin Erinnerungen erhält, damit der Kalender nicht überläuft. Die Abo-URL wird in den Einstellungen erzeugt, trägt einen geheimen Token und lässt sich bei Bedarf neu erzeugen (invalidiert die alte) (#68)

## [1.5.0] - 2026-08-26

### Added
- Automatisches Backup: Auf Wunsch sichert VertragsWerk die eigenen Vertragsdaten regelmäßig als JSON-Datei in einen wählbaren Nextcloud-Ordner, damit der aktuelle Stand in jedem normalen Nextcloud-Backup landet, ohne jedes Mal einen vollen Account-Export anzustoßen. Aktivierbar in den Einstellungen (Ordner + Intervall täglich/wöchentlich/monatlich); es werden die letzten 30 Sicherungen behalten. Zusätzlich gibt es den Befehl `occ contractmanager:export` für Admin/Automatisierung. Das Serialisierungsformat ist identisch mit dem der Datenmigration (#296)

### Changed
- Zusatzfelder in den Administrator-Einstellungen haben jetzt ein echtes „aktiviert"-Flag statt der bisherigen Ableitung „Label leer = aus". Anhaken öffnet ein leeres Feld mit grauem Platzhalter (kein vorbefüllter Text mehr, den man erst löschen muss), Leerlöschen des Namens lässt das Feld offen, und ein abgehaktes Feld verschwindet aus dem Vertragsformular, behält aber seinen Namen fürs spätere Wiedereinschalten. Bestehende Konfigurationen bleiben unverändert (#368)
- Der Hinweis unter der Vorlaufzeit im Vertragsformular lautet jetzt schlicht „Standard: X Tage.“ statt „Leer lassen = Standard (X Tage).“. Das graue X im Feld ist nur ein Platzhalter, kein fester Wert; die alte Formulierung wirkte dadurch widersprüchlich, als ließe sich der voreingetragene Wert nicht löschen (#364)

## [1.4.0] - 2026-08-21

### Added
- Verträge lassen sich jetzt per Ziehen aus der Liste auf einen Kategorie-Eintrag in der Seitenleiste einer Kategorie zuordnen oder umsortieren. Ein Ziehen auf „Ohne Kategorie" entfernt die Zuordnung. Das Ziel wird beim Drüberziehen hervorgehoben. Das ist eine Ergänzung zum Bearbeiten-Formular, das die Kategorie weiterhin setzt (Touch- und Tastatur-Weg bleiben unverändert). Nur Bearbeiter können auf diesem Weg umsortieren (#359)

### Changed
- Die Administrator-Einstellungen speichern jetzt einheitlich: Erinnerungstage, Zusatzfeld-Angaben und der Nachfolger bei gelöschtem Konto werden automatisch beim Verlassen des Feldes gesichert, wie die übrigen Einstellungen. Der leicht zu übersehende Sammel-Button „Admin-Einstellungen speichern" entfällt dadurch. Die KI-Vertragsanalyse behält bewusst einen eigenen „KI-Einstellungen speichern"-Schritt, weil Provider, API-Key, URL und Modell nur als vollständiger Satz sinnvoll sind, und zeigt darüber klar an, ob sie aktiv ist oder mangels API-Key nur konfiguriert aussieht (#151)

### Fixed
- Auf Nextcloud 34 legte sich der Titel des Vertragsfensters („Neuer Vertrag", „Vertrag bearbeiten", „Vertragsdetails") quer über die Suchleiste im Kopfbereich. Ursache war nicht die App: Nextcloud hat die Suchleiste in die Mitte verschoben, wo das Fenster seinen Titel zeichnete. Der Titel wird jetzt nicht mehr sichtbar dort dargestellt; das Fenster trägt seine Kopfzeile ohnehin selbst. Für Vorlesesoftware bleibt es benannt (#337)
- Auf Nextcloud 34 kamen alle Benachrichtigungen von VertragsWerk ohne Symbol und ohne anklickbaren Link an, und im Server-Log stapelte sich im Minutentakt eine Verfallswarnung. Ursache: Das Symbol wurde mit einer relativen Adresse gesetzt, die Nextcloud 34 nicht mehr annimmt — der abgewiesene Wert brach die Aufbereitung ab, bevor der Link gesetzt war. Das Symbol wird jetzt als vollständige Adresse gesetzt; Symbol und Link erscheinen wieder, und die Log-Warnung entfällt (#357, #358)
- Meldungen des Servers erschienen auf Englisch, auch wenn die App auf Deutsch lief: „Name is required" statt „Name ist erforderlich", „Contract not found" statt „Vertrag nicht gefunden". Betroffen waren 29 Texte aus der Vertragsprüfung, der Rechteprüfung und der Dokumentenerkennung sowie 18 weitere, die gar nicht übersetzbar angelegt waren. Sie sind jetzt durchgängig deutsch und in beiden Sprachen hinterlegt. Ursache war eine Umstellung vom März, die die Texte ins Englische übersetzte, ohne die Übersetzungsdateien nachzuziehen — die deutschen Fassungen lagen seither unerreichbar daneben (#340)

### Changed
- Die Übersetzungsprüfung der CI sieht jetzt auch den Serverteil der App und nicht mehr nur die Oberfläche. Zusätzlich läuft sie bereits beim Commit statt erst im Pull Request. Der bisherige Prüfer meldete „in Ordnung", während die 29 englischen Meldungen ausgeliefert wurden (#340)

## [1.3.0] - 2026-08-11

### Changed
- Anzeigename der App auf „VertragsWerk" umgestellt (App-ID bleibt `contractmanager`)

### Security
- Die mitgelieferte Bibliothek dompurify wurde auf 3.4.13 gehoben. Die Vorversion konnte unter bestimmten Umständen Schadcode in einem abgetrennten Teilbaum ausführbar lassen. Der Bump allein hätte nicht gereicht: dompurify steckt im ausgelieferten JavaScript, deshalb wurde es neu gebaut

### Fixed
- Ein archivierter Vertrag ließ sich nicht mehr ansehen: Der Klick darauf öffnete ein leeres Formular. Das Archiv zeigt Verträge jetzt wieder vollständig an, allerdings nur noch lesend. Wer einen archivierten Vertrag ändern will, stellt ihn vorher wieder her. Die Einträge „Duplizieren“ und „Bearbeiten“ sind dort entfallen, sie waren ohnehin wirkungslos. „Wiederherstellen“ und „Löschen“ bleiben (#328)
- 41 Texte der Oberfläche waren nie in die Übersetzungsdateien eingetragen und erschienen deshalb in jeder Sprache auf Deutsch, darunter „Betrag“, „Gekündigt am“, „Aktive Verträge“ und die Beschriftungen der Einstellungen. Sie sind jetzt vollständig hinterlegt und übersetzt. Damit die Lücke nicht erneut entsteht, prüft die CI ab sofort bei jedem Pull Request, ob jeder übersetzbare Text in allen vier Übersetzungsdateien steht (#334)
- Eine leere Vertragsliste behauptet nicht mehr, es gebe noch keine Verträge, wenn in Wahrheit nur ein Filter, eine Kategorie oder die Suche greift. Sie nennt jetzt die Einschränkung als Ursache und bietet an, die Filter zurückzusetzen. Der Administratoren-Filter „Ohne aktiven Eigentümer“ wird außerdem nicht mehr dauerhaft gespeichert: Er ist ein Diagnosewerkzeug, das im Normalbetrieb fast immer null Treffer liefert, und filterte einmal angetippt über Monate stumm weiter. Er gilt nur noch für die laufende Ansicht (#332)
- Beim Duplizieren eines Vertrags werden Start- und Enddatum sowie die Kündigungsdaten nicht mehr aus dem Original übernommen. Bisher stand im Startdatum der Kopie das alte Datum, und der Kalender des Browsers öffnete sich deshalb im damaligen Monat, sodass man bis zum heutigen Tag vorblättern musste. Bei leeren Feldern öffnet er sich von selbst im aktuellen Monat. Die Kopie eines gekündigten Vertrags trägt außerdem nicht länger dessen Kündigungsdaten mit sich, sondern startet als laufender Vertrag. Alles Übrige, also Anbieter, Kategorie, Kosten, Kündigungsfrist, Erinnerungen und Notizen, wird weiterhin übernommen (#307)
- Beträge mit zwei Nachkommastellen bleiben erhalten: „10,50" wurde im Vertragsformular als „10,5" angezeigt und blieb auch nach dem Korrigieren und Speichern so. Das Feld nimmt jetzt auch die deutsche Komma-Schreibweise entgegen und zeigt Beträge einheitlich mit zwei Nachkommastellen (#305)
- Ein Betrag, der sich nicht als Zahl lesen lässt oder über 99.999.999,99 liegt, wird beim Speichern mit einem Hinweis abgewiesen, statt zu einem Serverfehler zu führen (#315)
- Das ausgelieferte JavaScript enthielt Entwicklungscode: Die App lädt jetzt ein kleineres Paket und läuft im Browser schneller. Fehlermeldungen der Oberfläche, die nur im Entwicklungsmodus auftraten, sind damit ebenfalls verschwunden (#306)
- Wird ein Nutzerkonto gelöscht, verlieren dessen Verträge nicht mehr stillschweigend ihren Eigentümer: Die Zuständigkeit geht an einen Nachfolger über, der per `occ config:app:set contractmanager deletion_successor --value=<Nutzer>` festgelegt wird. Ohne festgelegten Nachfolger bleibt alles unverändert. Verträge werden dabei nie gelöscht, auch nicht die im Papierkorb, und der Ersteller bleibt als Angabe erhalten. Verträge mit einem anderen Verantwortlichen sowie private Verträge bleiben unberührt (#299)
- Verträge im Papierkorb werden nicht mehr automatisch nach 30 Tagen endgültig gelöscht, wenn ihr Ersteller kein Konto mehr hat. Endgültig löschen kann sie damit nur noch ein Administrator (#299)

### Added
- Die eigenen Vertragsdaten lassen sich jetzt über Nextclouds App [user_migration](https://github.com/nextcloud/user_migration) mit exportieren und wieder einspielen: `occ user:export` legt sie ins Standard-Archiv, `occ user:import` spielt sie samt Kategorien zurück, ohne die vorhandene Kategorienliste zu verdoppeln. Verträge im Papierkorb bleiben außen vor, angehängte Dateien nimmt Nextcloud selbst mit (#273)
- Neue Administrator-Einstellung „Nachfolger bei gelöschtem Konto": Wer hier eingetragen ist, übernimmt die Zuständigkeit für die Verträge gelöschter Konten. Ohne Eintrag bleibt alles unverändert (#299)
- Administratoren werden benachrichtigt, wenn ein Konto gelöscht wurde, samt Anzahl der übertragenen Verträge und derer, die noch eine Zuordnung brauchen (#299)
- Neuer Filter „Ohne aktiven Eigentümer" in der Vertragsliste, nur für Administratoren: zeigt Verträge, deren Zuständiger beziehungsweise Ersteller kein Konto mehr hat, und macht sie über „Verträge übertragen" weiterreichbar (#299)

## [1.2.6] - 2026-07-23

### Added
- Neuer Status „Geplant" für Verträge, deren Startdatum noch in der Zukunft liegt: Sie werden in Liste und Formular als „Geplant" angezeigt statt „Laufend" und lassen sich gezielt filtern. Am Startdatum wechseln sie automatisch auf „Laufend" (#109)

### Fixed
- Ein gekündigter Vertrag wird ab seinem Wirksamkeitsdatum („Gekündigt zum") sofort als „Beendet" angezeigt, statt bis zum Folgetag noch als „Gekündigt" zu erscheinen (#288)

### Security
- Abhängigkeiten aktualisiert (axios, immutable, brace-expansion); `npm audit` meldet keine Schwachstellen mehr (#289, #290, #293)

## [1.2.5] - 2026-07-17

### Added
- Befristete Verträge zeigen jetzt einen eigenen Frühwarn-Chip „endet", wenn ihr Enddatum ins Erinnerungsfenster fällt — bisher gab es diesen Hinweis nur bei Verträgen mit Kündigungsfrist (#238)
- Status-Chips und Akzentbalken haben jetzt eigene Dark-Mode-Farben und bleiben im dunklen Nextcloud-Theme gut lesbar (#204)

### Changed
- Währungsbeträge werden jetzt in der Sprache/Region der Nextcloud-Oberfläche formatiert statt fest in deutschem Format (#204)
- Datumsangaben folgen jetzt ebenfalls der Sprache/Region der Nextcloud-Oberfläche statt fest im deutschen Format (Nachgang zu #204)

### Security
- Abhängigkeiten aktualisiert und alle offenen Sicherheitswarnungen behoben (u.a. dompurify, form-data, vite, esbuild, js-yaml, fast-xml-parser); `npm audit` meldet keine Schwachstellen mehr

## [1.2.4] - 2026-07-12

### Added
- Befristete Verträge sind in der Vertragsliste und im Formular jetzt auf einen Blick erkennbar: Der Status-Chip „Laufend" und der farbige Akzentbalken erscheinen bei ihnen in einem dunkleren Grün, ein Tooltip erklärt die Befristung (#277)

### Changed
- Das Datums-Label „Kündigen bis" heißt jetzt „Kündbar bis" — es beschreibt neutral, bis wann gekündigt werden kann, statt wie eine Aufforderung zu klingen. Gilt für die Vertragsliste und das Formular (dort auch „Kündbar bis (berechnet)") (#275)

## [1.2.3] - 2026-07-11

### Fixed
- Tab-Taste funktionierte in der gesamten App nicht mehr (seit 1.2.0): Die dauerhaft gemounteten, unsichtbaren Formular-Modals aktivierten ihre Fokus-Fallen schon beim Seitenladen und verschluckten jeden Tab-Druck. Die Modals werden jetzt erst beim Öffnen erzeugt; Esc schließt das Formular außerdem auch dann, wenn der Fokus in einem Eingabefeld steht (#266)
- Datumseingabe: Beim Ziffer-für-Ziffer-Eintippen wurde das Jahr auf 19XX umgeschrieben (z.B. 1906 statt 2026) und die laufende Eingabe zerstört. Das Jahr lässt sich jetzt normal eintippen (#258)

## [1.2.2] - 2026-07-10

### Fixed
- Gekündigte Verträge zeigten ihr „gekündigt zum"-Datum unter dem irreführenden Spaltenkopf „Kündigen bis". Jede Zeile der Vertragsliste trägt jetzt ein kleines Label, das benennt, welches Datum gezeigt wird („Gekündigt zum" / „Kündigen bis" / „Läuft bis"); der Spaltenkopf heißt neutral „Frist / Ende" (#252)
- Unbefristete Verträge ließen sich nicht anlegen, wenn (z.B. durch eine fehlerhafte Jahres-Eingabe) ein Enddatum im Feld stand: Bei Vertragstyp „Unbefristet" ist das Enddatum-Feld jetzt deaktiviert und wird nie gespeichert — ein versehentliches Enddatum kann das Anlegen nicht mehr blockieren. Bei befristeten Verträgen nennt die Fehlermeldung jetzt den Ausweg (Enddatum per ×-Symbol entfernen) (#257)

### Changed
- Release-Härtung: Die Composer-Runtime-Abhängigkeiten (`vendor/`, u.a. der PDF-Parser) werden jetzt wie das kompilierte CSS mit ausgeliefert und sind über einen Packaging-Guard gegen versehentliches Weglassen im Release-Paket abgesichert. Verhindert eine Wiederholung der 1.2.0-Regression (#249, Follow-up zu #245)
- Intern: Der automatische PR-Review-Workflow wurde gehärtet (Diff-Beschaffung, Berechtigungen, Abbruch-Verhalten) — keine Auswirkung auf die App selbst

## [1.2.1] - 2026-07-06

### Fixed
- Oberfläche seit 1.2.0 komplett ohne Styling (kaputtes Layout, Nextcloud-Hintergrund scheint durch): das kompilierte CSS-Bundle fehlte im Release-Paket. Das CSS wird jetzt wie das JavaScript mit ausgeliefert (#245)

## [1.2.0] - 2026-07-06

### Added
- „Gekündigt zum" wird beim Eintragen von „Gekündigt am" automatisch mit dem Enddatum des Vertrags vorbelegt und bleibt änderbar – das Datum muss nicht doppelt eingegeben werden (#213)

### Fixed
- Sortierung nach „Kündigen bis" berücksichtigt jetzt auch befristete Verträge: sie landeten zuvor am Listenende, obwohl die Spalte ihr Enddatum anzeigte (#217)
- Monatliche Kosten: Verträge mit automatischer Verlängerung, die mit ihrem ursprünglichen (abgelaufenen) Enddatum eingetragen sind, werden wieder eingerechnet (#215)

### Changed
- Status „Kündigung fällig" heißt jetzt einheitlich „Kündigungsfrist endet", passend zum gleichnamigen Filter (#216)
- Die Kennzahl „Monatliche Kosten" ist als grobe Orientierung gekennzeichnet („ca.", Untertitel „Grobe Orientierung"), da sie Netto/Brutto und unterjährige Effekte nur näherungsweise abbilden kann (#215)

## [1.1.0] - 2026-06-19

### Added
- Übersichts-Kennzahlen über der Vertragsliste: Anzahl aktiver Verträge, monatliche Gesamtkosten und anstehende Kündigungen auf einen Blick. Die Kennzahlen beziehen sich auf die aktuell gewählte Ansicht und passen sich Kategorie-Auswahl, Filtern und Suche an. Monatliche Kosten werden je Zahlweise auf den Monat umgerechnet; bei Fremdwährungen und gemischten Netto/Brutto-Beträgen wird das transparent ausgewiesen (#112, #170)

### Changed
- Überarbeitetes Oberflächen-Design: Vertragsliste als übersichtliche Tabelle, Vertrags-Dialog mit einheitlichen Eingabefeldern und der Detail-Übersicht oben, Einstellungen mit klarer zweispaltiger Navigation (#170, #198)
- Erinnerungs-Einstellungen im Vertrag verständlicher: ein globaler Schalter (gilt für alle Berechtigten) und ein persönlicher „nicht erinnern"-Schalter, jeweils mit kurzer Erklärung; die persönliche Vorlaufzeit zeigt den geltenden Standardwert (#198)
- Benutzer-Auswahlfelder (Zuständig, Verträge übertragen) zeigen Vorschläge bereits beim Öffnen, ohne dass man erst tippen muss (#205)

### Fixed
- Genauere Erkennung der Server-Adresse für Erinnerungs-Links (Normalisierung), dadurch weniger falsche Hinweise zu `overwrite.cli.url`; zusätzlich robustere Berechnung des Kündigungsdatums (#201)

## [1.0.4] - 2026-06-17

### Added
- Neues Feld „Kündigen zum" pro Vertrag (bei automatischer Verlängerung): „Tagesgenau" (wie bisher) oder „Zum Monatsende" – das Kündigungsdatum landet dann auf dem letzten Tag des Monats statt auf dem rückgerechneten Tag. Hilft bei Verträgen, die nur zum Monatsende kündbar sind (#159)
- Hinweis in den Administrator-Einstellungen, wenn die für Erinnerungs-Links genutzte Server-Adresse (`overwrite.cli.url`) fehlt oder vom tatsächlichen Zugriff abweicht – andernfalls führen Links in Erinnerungs-E-Mails zur falschen Adresse (#194)

## [1.0.3] - 2026-06-15

### Added
- Zuständigkeit pro Vertrag: neues Feld „Zuständig" – der effektive Eigentümer für Sichtbarkeit und „nur meine"-Erinnerungen ist die zuständige Person, der Ersteller bleibt als Nachweis erhalten (#173)
- Administratoren können Verträge von einem Nutzer auf einen anderen übertragen (mit Vorschau-Zähler); „Zuständig" steht zudem in Liste, Filter und Suche zur Verfügung (#174)

### Fixed
- Der Button in der Erinnerungs-Mail führt jetzt zuverlässig in die App und direkt zum betroffenen Vertrag – zuvor landete man auf der Startseite/dem Dashboard, weil der Link im Hintergrund-Versand nicht korrekt aufgebaut wurde (#187)
- Die Lese-Ansicht eines Vertrags war kaum lesbar (sehr blasse Felder); die Werte werden jetzt mit vollem Kontrast dargestellt (#187)

### Changed
- Aus der Erinnerungs-Mail öffnet sich der Vertrag direkt: bei Bearbeitungsrecht im Bearbeiten-Formular, sonst in der Lese-Ansicht (#187)
- Mail-Texte und der Nextcloud-Talk-Absender heißen jetzt „Verträge" statt „ContractManager" (#187)

## [1.0.2] - 2026-06-14

### Fixed
- Erinnerungen lassen sich pro Vertrag wieder dauerhaft deaktivieren; der Schalter „Erinnerung aktivieren" bleibt nach dem Speichern auch beim erneuten Öffnen aus (#180)
- Regulär ausgelaufene befristete Verträge werden jetzt automatisch ins Archiv verschoben, wie es bei gekündigten Verträgen bereits geschah (#176)

### Changed
- Das Listen-Badge „Kündigung naht" heißt jetzt „Kündigungsfrist endet" – treffender, da ohne aktive Kündigung nichts passiert (#179)

## [1.0.1] - 2026-06-14

### Added
- Persönliches Erinnerungs-Modell: Jeder Nutzer legt in den Einstellungen selbst fest, für welche Verträge er Erinnerungen erhält – alle sichtbaren, nur eigene oder keine (#157)
- Eigene Vorlaufzeit pro Nutzer; der vom Administrator eingestellte Wert dient nur noch als Standard für alle, die nichts Eigenes hinterlegen (#172)
- Erinnerungen wahlweise zusätzlich über einen persönlichen Nextcloud-Talk-Chat (pro Nutzer konfigurierbar)
- Opt-out pro Vertrag: einzelne Verträge gezielt von den eigenen Erinnerungen ausnehmen

### Changed
- Erinnerungen gehen nicht mehr nur an den Ersteller eines Vertrags, sondern an alle berechtigten Empfänger gemäß ihrem persönlichen Modus
- Nextcloud-Talk-Benachrichtigungen sind jetzt pro Nutzer statt admin-global; private Verträge erscheinen dadurch nicht mehr in einem geteilten Chat

### Fixed
- Jahresbasierte Kündigungsfristen über den 29. Februar werden korrekt berechnet (z. B. 29.02. minus 1 Jahr → 28.02.)

## [1.0.0] - 2026-05-27

### Changed
- Frontend komplett auf den aktuellen Nextcloud-Stack migriert: Vue 2 → Vue 3, webpack → Vite, Vuex → Pinia, @nextcloud/vue 8 → 9, Stores in TypeScript. Keine funktionalen Änderungen für Nutzer; die App ist damit technologisch auf aktuellem Stand und das Vue-2-EOL-Risiko entfällt (#150)

### Fixed
- Benutzer-/Gruppen-Suche in den Berechtigungs-Einstellungen lädt die Auswahl wieder (an @nextcloud/vue 9 angepasst)

## [0.5.4] - 2026-05-26

### Fixed
- Gekündigte Verträge mit automatischer Verlängerung wurden in der Liste falsch einsortiert und mit einem in die Zukunft gerollten Enddatum angezeigt. Gekündigte Verträge verlängern sich nicht mehr; ihr effektives Ende ist das „Gekündigt zum"- bzw. reguläre Enddatum (#145)
- Die beiden Kündigungs-Datumsfelder „Gekündigt am" und „Gekündigt zum" werden jetzt gleich breit dargestellt (#144)

## [0.5.3] - 2026-05-21

### Added
- Datumsfelder (Start, Ende) nutzen jetzt einen Kalender-Datepicker statt manueller TT.MM.JJJJ-Eingabe — einheitlich mit der Kontakte-App (#137)
- Kündigungs-Automatik: Neue Felder „Gekündigt am" und „Gekündigt zum" (z. B. bei Sonderkündigung). Gekündigte Verträge werden am Laufzeitende bzw. zum „Gekündigt zum"-Datum automatisch beendet und archiviert (#136)

## [0.5.2] - 2026-05-21

### Fixed
- Vertragsdialog: Die Buttons „Abbrechen" und „Speichern" bleiben auf kleinen Fensterhöhen als fixierte Fußleiste sichtbar; der Dialog nutzt die verfügbare Höhe adaptiv statt eines festen Limits (#134)

## [0.5.1] - 2026-05-21

### Security
- AI-API-URL wird beim Speichern gegen Schema und Host validiert: nur `https` oder `http` auf localhost/127.0.0.1/[::1]/*.local/*.localhost (#123)
- Schutz gegen Prompt-Injection in der KI-Extraktion: PDF-Text wird in `<document>`-Tags gekapselt, eingebettete schliessende Tags werden neutralisiert (#124)
- Weniger personenbezogene Daten in Logs: E-Mail-Adressen werden maskiert, Vertragsnamen aus Reminder-Logs entfernt, Erfolgs-Logs auf Debug-Level (#125)
- API-Key-Maske als einheitliche Konstante (Single Source of Truth) statt hartkodierter Werte an mehreren Stellen (#126)

## [0.5.0] - 2026-05-19

### Added
- Vertragspartner-Feld jetzt als Autocomplete mit Vorschlaegen aus bestehenden Vertraegen (#107)
- URLs in Notizen werden in der Leseansicht als anklickbare Hyperlinks gerendert (#108)

### Fixed
- Doppelte Erinnerungs-Mails: wenn beide Reminder-Fenster gleichzeitig aktiv sind, wird nur noch die finale Erinnerung verschickt (#111)
- Per-Vertrag `reminderDays`-Override wirkt jetzt korrekt auf die finale Erinnerung — kein verfruehter "letzter Hinweis" mehr wenn ein eigener Wert gesetzt ist (#116)

### Changed
- Screenshots im App Store aktualisiert (saubere Demo-Daten, Autocomplete sichtbar)

## [0.4.4] - 2026-04-29

### Added
- Aktive Sortierung wird im Sort-Button angezeigt (Feldname + Richtungspfeil), nach Nextcloud Tasks Pattern (#82)

### Fixed
- Kuendigungsdatum bei auto_renewal-Vertraegen springt jetzt automatisch zur naechsten Periode, wenn die Frist bereits abgelaufen ist (#80)
- Vertraege ohne Kuendigungsfrist (z.B. befristete Vertraege) werden bei Sortierung "Kuendigen bis" ans Ende sortiert statt an den Anfang (#93)

## [0.4.3] - 2026-04-14

### Fixed
- **KRITISCH (#86)**: App-Update und `occ app:enable` crashten auf Nextcloud 33, weil der Repair-Step die seit NC 11 deprecated und in NC 33 entfernte `OC_App::getAppPath()` nutzte. Betroffene User mussten die App disablen und auf v0.4.0 ausweichen. Fix nutzt jetzt die OCP-API `IAppManager::getAppPath()`.

## [0.4.2] - 2026-04-11

### Fixed
- Automatische Bereinigung von Extra-Dateien aus frueheren Releases via RepairStep

## [0.4.1] - 2026-04-11

### Fixed
- Integritaetspruefung: `test-results/` aus Tarball entfernt

## [0.4.0] - 2026-04-08

### Added
- Suchfeld in der Sidebar: Client-seitige Volltextsuche ueber Name, Vertragspartner, Notizen und Zusatzfelder (#60)
- Globale Nextcloud-Suche: Vertraege erscheinen in der einheitlichen NC-Suche (#60)
- Vertragstyp "Unbefristet": Enddatum ist kein Pflichtfeld mehr (#49, #67)
- Filter "Ohne Kategorie" in der Sidebar mit Counter (#71)
- Sortieroption "Kuendigen bis" in der Vertragsliste (#70)
- Archiv-Counter in der Sidebar
- Editoren koennen Vertraege in den Papierkorb verschieben (Soft-Delete)

### Fixed
- Kuendigungsdatum-Berechnung bei Monatsende korrigiert (z.B. 31.03 minus 1 Monat = 28.02 statt 03.03) (#72)
- Browser-Confirm-Dialoge durch Nextcloud NcDialog ersetzt (Archivieren, Wiederherstellen, Kategorie loeschen)
- NcDialog-Buttons nutzen buttons-Prop statt actions-Slot (verhindert Re-Trigger beim Schliessen)
- Papierkorb nutzt ContractListItem (konsistentes Layout mit Vertragsliste und Archiv)
- Erinnerung wird automatisch deaktiviert wenn Enddatum entfernt wird
- Datumsvalidierung: Ungueltige Eingaben werden geleert mit Fehlermeldung

### Changed
- Loeschen-Dialog zeigt Hinweis auf 30-Tage Auto-Cleanup

## [0.3.0] - 2026-03-30

### Added
- Benutzerdefinierte Zusatzfelder: Bis zu 3 admin-konfigurierbare Felder pro Vertrag (#58)
- Zahlweise (Zahlungsintervall): Monatlich, Quartalsweise, Halbjaehrlich, Jaehrlich, Einmalig (#59)
- Externer Link Button: Externe URLs als Vertragsdokument hinterlegen

### Changed
- Formular-Redesign: Zusatzfelder in Grunddaten integriert, Kuendigen-bis in Laufzeit-Zeile, Kosten/Dokumente/Erinnerung als 3-Spalten-Layout
- Vertragsdokument oeffnet im Nextcloud Viewer Overlay statt in neuem Tab
- File Picker statt Smart Picker fuer Dokumentauswahl (weniger irrelevante Optionen)

### Fixed
- Vertragsordner "Oeffnen" Button funktioniert wieder (fehlende Methode)
- Rote Pflichtfeld-Markierung bei leerem Formular entfernt (HTML5 required Bug)

## [0.2.6] - 2026-03-25

### Added
- Smart Picker fuer Vertragsdokument: Unterstuetzt jetzt externe URLs zusaetzlich zu Nextcloud-Dateien (#48)
- Automatische Statusaenderung: Abgelaufene befristete Vertraege werden taeglich auf "Beendet" gesetzt (#53)

### Fixed
- Falsche Datumsberechnung bei monatlichen Vertraegen aelter als ~8 Jahre durch Iterations-Limit (#51)

## [0.2.5] - 2026-03-16

### Fixed
- Vertragsdokument öffnet jetzt im Nextcloud Viewer als Overlay statt nur den Ordner anzuzeigen (#43)
- Fallback bei fehlendem Viewer nutzt File-ID (`/f/{id}`) statt Parent-Ordner
- "In Nextcloud öffnen" im Formular nutzt ebenfalls File-ID für zuverlässiges Öffnen
- AI-Extraktionshinweise werden jetzt auf Deutsch angezeigt statt Englisch
- Validierungsfehler (Enddatum) nutzt NcNoteCard statt schwer lesbarem eigenen Styling

### Changed
- Nextcloud Viewer wird auf der Verträge-Seite geladen (LoadViewer Event)

## [0.2.4] - 2026-03-12

### Fixed
- Fix "Extracted app has more than 1 folder" installation error caused by macOS metadata in tarball (#41, #38)

## [0.2.3] - 2026-03-08

### Fixed
- Fix app update error by repackaging with correct code signature (#38)

## [0.2.2] - 2026-03-06

### Fixed
- Repackaged release tarball to fix "Extracted app has more than 1 folder" update error (#38)

## [0.2.1] - 2026-03-03

### Added
- Support for fixed-term contracts without cancellation period (#28)
- Dynamic reminders: cancellation deadline for auto_renewal, expiry date for fixed contracts (#27)
- Code review documentation (docs/20260303_code-review.md)

### Changed
- Settings link moved to navigation footer (#1)
- Improved privacy toggle UX (#30)
- Cancellation period field only shown for auto_renewal contracts
- Email and Talk reminder messages now differentiate by contract type

### Security
- Added userId null-check in ContractController (H1)
- Added try-catch for DateTime parsing in validation (H2)
- Added noopener/noreferrer to all window.open() calls (M4)
- Added htmlspecialchars for email URLs (N1)

### Removed
- Unused CSS class .form-row--thirds (N3)

## [0.2.0] - 2026-02-27

### Added
- Filterable contract list with vendor, status, and contract type filters (#22)
- Sortable contract list with persistent user preference (#21)
- Duplicate contract action (#18)
- Folder icon in contract list to open contract folder (#15)

### Changed
- Display name renamed to "Verträge" (#17)
- Filter and sort preferences persist per user across page reloads
- Updated screenshots for App Store listing

### Fixed
- Categories now sorted alphabetically (#8)
- Invalid JSON in l10n translation files (#16)

## [0.1.5] - 2026-02-23

### Fixed
- FilePicker not opening on certain hosting providers due to extremely long webpack chunk filenames
- Selected folder/file name not visible after FilePicker selection (only in tooltip)

### Changed
- Nextcloud 33 compatibility added (max-version raised to 33)
- Webpack chunk filenames shortened to hash-based naming

## [0.1.4] - 2026-01-23

### Added
- Permission system with Editor/Viewer roles
- Trash functionality with 30-day auto-cleanup
- Private contracts (only visible to creator)
- Read-only contract view for users with Viewer permission
- Nextcloud Initial State API for admin detection

### Changed
- Improved E-Mail reminder texts with personal greeting
- Viewer users can now view contract details (read-only)
- "New Contract" button hidden for Viewer users

### Fixed
- Mount point conflict between header height and admin detection
- Permission dropdown now loads all users/groups on open

## [0.1.3] - 2026-01-20

### Added
- Internationalization (i18n) with German and English translations
- Error handling improvements

### Fixed
- Date timezone bug in contract dates
- Access control and data isolation vulnerabilities
- Table name length issues for PostgreSQL compatibility

### Security
- Fixed data isolation between users

## [0.1.2] - 2026-01-19

### Added
- Admin and User settings UI
- Talk integration for reminders (via ChatManager API)
- E-Mail reminders with HTML and plain text
- Two reminder timepoints (configurable: default 14 and 3 days before deadline)

### Changed
- Use Nextcloud-native access control instead of custom middleware

### Removed
- Nextcloud Notification (bell) - Talk and E-Mail are sufficient

## [0.1.1] - 2026-01-18

### Added
- Archive functionality with restore option
- Validation with ValidationException and ForbiddenException
- Date utilities (dateUtils.js, periodUtils.js)

### Fixed
- PostgreSQL compatibility: Use PARAM_INT instead of PARAM_BOOL
- Shortened table names to avoid index length issues

## [0.1.0] - 2026-01-17

### Added
- Initial release
- Contract CRUD operations (create, read, update, delete)
- Category management with sidebar filter
- Contract list with status badges
- File picker integration for contract documents
- German date format (DD.MM.YYYY)
- Structured cancellation period input

[Unreleased]: https://github.com/cpcMomentum/contractmanager/compare/v1.18.0...HEAD
[1.18.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.17.3...v1.18.0
[1.17.3]: https://github.com/cpcMomentum/contractmanager/compare/v1.17.2...v1.17.3
[1.17.2]: https://github.com/cpcMomentum/contractmanager/compare/v1.17.1...v1.17.2
[1.17.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.17.0...v1.17.1
[1.17.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.16.0...v1.17.0
[1.16.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.15.0...v1.16.0
[1.15.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.14.1...v1.15.0
[1.14.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.14.0...v1.14.1
[1.14.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.13.0...v1.14.0
[1.13.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.12.0...v1.13.0
[1.12.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.11.1...v1.12.0
[1.11.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.11.0...v1.11.1
[1.11.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.10.0...v1.11.0
[1.10.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.9.0...v1.10.0
[1.9.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.7.1...v1.8.0
[1.7.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.6...v1.3.0
[1.2.6]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.5...v1.2.6
[1.2.5]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.4...v1.2.5
[1.2.4]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/cpcMomentum/contractmanager/compare/v1.0.4...v1.1.0
[1.0.4]: https://github.com/cpcMomentum/contractmanager/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/cpcMomentum/contractmanager/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/cpcMomentum/contractmanager/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/cpcMomentum/contractmanager/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/cpcMomentum/contractmanager/compare/v0.5.4...v1.0.0
[0.5.4]: https://github.com/cpcMomentum/contractmanager/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/cpcMomentum/contractmanager/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/cpcMomentum/contractmanager/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/cpcMomentum/contractmanager/compare/v0.5.0...v0.5.1
[0.2.4]: https://github.com/cpcMomentum/contractmanager/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/cpcMomentum/contractmanager/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/cpcMomentum/contractmanager/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/cpcMomentum/contractmanager/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.5...v0.2.0
[0.1.5]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/cpcMomentum/contractmanager/compare/v0.1.0...v0.1.1
[0.5.0]: https://github.com/cpcMomentum/contractmanager/compare/v0.4.4...v0.5.0
[0.1.0]: https://github.com/cpcMomentum/contractmanager/releases/tag/v0.1.0
