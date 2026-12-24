# VertragsWerk: API für die mobilen Apps (v1)

Diese Seite beschreibt die lesende API, die VertragsWerk für Klienten ohne Weboberfläche anbietet, vor allem für die mobilen Apps. Sie nennt die Stellen, an denen die API etwas anderes tut, als ein Feldname vermuten lässt.

## Zugang

- Basis: `https://<instanz>/apps/contractmanager/api/v1` (bei Instanzen ohne Pretty URLs `https://<instanz>/index.php/apps/contractmanager/api/v1`)
- Anmeldung: HTTP Basic mit dem Nextcloud-Konto und einem **App-Passwort** (Anmeldung per Login Flow v2).
- Jeder Aufruf braucht den Kopf `OCS-APIRequest: true`. Ohne ihn antwortet Nextcloud mit `412 CSRF check failed`, noch bevor die API etwas prüft.
- Das Konto braucht eine VertragsWerk-Rolle (Admin, Bearbeiter oder Leser). Ohne Rolle antwortet die API mit `403` und `FORBIDDEN`. Nur `GET /capabilities`, `GET /license/status` und `POST /license/store/refresh` antworten jedem angemeldeten Konto.
- Datenaufrufe brauchen außerdem einen freigeschalteten **Handy-Zugang**: Firmenlizenz, laufender 30-Tage-Test oder ein eigenes Handy-Abo (siehe unten). Sonst antworten sie mit `403` und `MOBILE_ACCESS_REQUIRED`.
- Die API liest nur. Sie zeigt genau die Verträge, die das Konto auch in der Vertragsliste sieht: private Verträge nur ihren Beteiligten, nie Verträge aus dem Papierkorb.

| Aufruf | Zweck |
|---|---|
| `GET /capabilities` | Version und Funktionen |
| `GET /contracts` | Verträge suchen und seitenweise lesen |
| `GET /contracts/{id}` | ein Vertrag mit allen Angaben |
| `GET /contracts/{id}/document` | die Datei des Hauptdokuments |
| `GET /deadlines` | anstehende Fristen |
| `GET /costs` | laufende Kosten |
| `GET /license/status` | Stand des Handy-Zugangs |
| `POST /license/store/binding` | Kennung für einen Kauf |
| `POST /license/store/refresh` | Handy-Zugang neu prüfen |

Dieselben Angaben liefert `GET /ocs/v1.php/cloud/capabilities` unter dem Schlüssel `contractmanager`.

## Antworten und Fehler

- Listen (`/contracts`, `/deadlines`) sind ein **nacktes JSON-Array**. Die Gesamtzahl aller Treffer steht im Kopf `X-Total-Count`.
- Einzelne Objekte kommen ohne Umschlag.
- Felder heißen in camelCase, Daten in `JJJJ-MM-TT`, Zeitpunkte als ISO 8601.
- Fehler haben die Form `{"error": "<Text in der Sprache des Kontos>", "code": "<CODE>"}`. Klienten entscheiden nach `code`, nie nach dem Text.

| Status | `code` | Wann |
|---|---|---|
| 400 | `VALIDATION_FAILED` | ein Parameter ist nicht lesbar; `errors` ordnet jedem Feld einen Text zu |
| 401 | – | keine oder ungültige Anmeldung; die Antwort stammt von Nextcloud selbst (`{"message": …}`), Klienten entscheiden nach dem Status |
| 403 | `FORBIDDEN` | das Konto hat keine VertragsWerk-Rolle |
| 403 | `MOBILE_ACCESS_REQUIRED` | kein Handy-Zugang; geprüft nach Anmeldung und Rolle |
| 404 | `CONTRACT_NOT_FOUND` | den Vertrag gibt es nicht, er liegt im Papierkorb oder das Konto darf ihn nicht sehen (die API unterscheidet das bewusst nicht) |
| 404 | `DOCUMENT_NOT_FOUND` | der Vertrag hat keine Datei, die dieses Konto lesen darf |
| 429 | – | zu viele Aufrufe (120 je Minute und Konto; `binding` und `refresh` je 10) |

## Capabilities

```json
{
  "version": "1.18.0",
  "apiVersion": 1,
  "features": ["api_v1", "contracts_search", "deadlines", "document", "costs", "deadline_notifications", "mobile_subscription"]
}
```

Ein Klient prüft `features`, nicht die Versionsnummer. `version` steht nur in der Antwort für angemeldete Konten, nicht in der anonym lesbaren Capabilities-Liste von Nextcloud. Fehlt ein Schlüssel, ist die Funktion in dieser Version nicht vorhanden.

## Handy-Zugang

Grundlage ist der Vertrag `store-entitlement-v2` (App `contractmanager`, Flag `vw_mobile`). Zugang gibt eine Firmenlizenz, der 30-Tage-Test der Nextcloud oder ein Abo, das eine Person in der Handy-App abschließt. Das Abo gilt nur für diese Person und nur für die Handy-App von VertragsWerk; im Browser und für KI-Werkzeuge ändert es nichts.

`GET /license/status` liest nur den gespeicherten Stand und antwortet nie mit einem Serverfehler:

```json
{ "mobile": { "contract": 1, "access": true, "state": "store", "via": "store", "until": "2027-01-30T10:00:00Z",
              "billingIssue": false, "storeActive": true, "canPurchase": false, "refreshDue": false } }
```

- `state` ist `werkplus`, `store`, `trial`, `none` oder `unreachable`. `unreachable` heißt: der Stand ließ sich nicht bestätigen. Eine Kaufseite zeigt der Klient nur bei `canPurchase: true`; ohne VertragsWerk-Rolle ist der Wert immer `false`.
- Bei `refreshDue: true` ruft der Klient `POST /license/store/refresh` auf. Der Aufruf fragt den Lizenzserver, höchstens 5 Sekunden lang, und antwortet wie `status`.
- `POST /license/store/binding` antwortet mit `{"binding": "<uuid>"}`. Der Klient fragt sie vor jedem Kauf und jedem Wiederherstellen neu ab. Sie gibt allein keinen Zugang. Ohne Rolle kommt `403 FORBIDDEN`. Ist der Lizenzserver nicht bereit, kommt `503` (etwa `STORE_UNAVAILABLE`, `UNREACHABLE`, `SERVER_ERROR`), ebenso bei gespeicherten Werten in unbekanntem Format (`SEAT_STORE_UNREADABLE`), bei zu vielen Aufrufen `429`, und wenn der Platz zu einer anderen Nextcloud gehört `409 SEAT_MOVED`. Ohne `binding` beginnt der Klient keinen Kauf, gleich welcher Fehler kommt.
- Die Datenaufrufe fragen den Lizenzserver nie. Ist der Stand `unreachable`, bleiben sie offen, wenn ein gültig signiertes Token der Person gespeichert ist oder eines der Firma, deren Lizenz sich gerade nicht bestätigen lässt, höchstens 7 Tage nach dem Ende seiner Karenz.
- Nach `MOBILE_ACCESS_REQUIRED` ruft der Klient `status` auf und richtet sich allein nach dieser Antwort.
- Meldet das Protokoll eine „Ablage in unbekanntem Format“, setzt `occ contractmanager:seat:reset <Konto>` die gespeicherten Werte einer Person zurück. Ein laufendes Abo geht dabei nicht verloren; die Person stellt es in der Handy-App mit „Käufe wiederherstellen“ wieder her.

## Verträge suchen

`GET /contracts` liefert ohne Parameter die aktuellen Verträge, die nächste Frist zuerst.

| Parameter | Bedeutung |
|---|---|
| `search` | Text in Name, Vertragspartner oder Kategorie; Groß-/Kleinschreibung zählt nicht; höchstens 200 Zeichen |
| `status` | Anzeigestatus: `active`, `planned`, `ending_soon`, `ending`, `cancelled`, `ended` |
| `categoryId` | nur diese Kategorie |
| `archived` | `true` listet das Archiv statt der aktuellen Verträge |
| `sort` | `deadline` (Standard: nächste Kündigungsfrist, sonst Vertragsende), `name`, `endDate`; Verträge ohne Datum stehen zuletzt |
| `limit`, `offset` | Ausschnitt; `limit` ab 1, Standard 50, ein größeres `limit` wird ohne Fehler auf 200 gekürzt; `offset` ab 0 |

- Mehrere Parameter gelten zusammen (UND).
- Kein Treffer ergibt eine leere Liste, kein `404`.
- Unbekannte Parameter werden ignoriert. Ein unlesbarer Wert eines bekannten Parameters ergibt `400`.
- `status` meint den **Anzeigestatus**, den auch die Liste zeigt, nicht das gespeicherte Feld `status`.

Eine Zeile:

```json
{
  "id": 11, "name": "Mobilfunk", "vendor": "Telekom",
  "status": "active", "displayStatus": "ending_soon",
  "categoryId": 1, "categoryName": "Telekommunikation",
  "contractType": "auto_renewal",
  "startDate": "2025-04-01", "endDate": "2027-03-31",
  "runsUntil": "2027-03-31", "nextCancellationDeadline": "2026-12-31",
  "cancelledOn": null, "cancelledTo": null,
  "cost": "39.90", "currency": "EUR", "costInterval": "monthly", "amountType": "netto", "monthlyCost": 39.9,
  "isPrivate": false, "archived": false, "hasDocument": false
}
```

- `runsUntil` ist der Tag, an dem der Vertrag ausläuft oder sich verlängert; bei einem automatisch verlängerten Vertrag mit vergangenem `endDate` ist es der Tag der laufenden Periode.
- `nextCancellationDeadline` gibt es nur für aktive Verträge mit automatischer Verlängerung und Kündigungsfrist.
- **`cost` ist ein Text**, so wie er gespeichert ist, `monthlyCost` eine Zahl: der Betrag auf einen Monat umgerechnet, oder `null` bei einmaligen und unregelmäßigen Zahlungen.
- Beträge sind **nicht** in eine gemeinsame Währung umgerechnet. Summen über mehrere Verträge bildet nur `/costs`, getrennt nach Währung und netto/brutto.

## Ein Vertrag

`GET /contracts/{id}` liefert die Felder einer Zeile und dazu:

| Feld | Bedeutung |
|---|---|
| `cancellationPeriod`, `renewalPeriod` | Texte wie `3 months`, `14 days` |
| `cancellationDeadlineType` | `normal` oder `month_end` |
| `reminderEnabled`, `reminderDays` | Erinnerung an/aus und die eigene Vorlaufzeit des Vertrags (`null` = Standard) |
| `notes` | Notizen |
| `customFields` | `[{ "label": "…", "value": "…" }]`, nur die in der Verwaltung eingeschalteten Felder |
| `responsibleUser`, `createdBy` | Konto-IDs |
| `createdAt`, `updatedAt` | ISO 8601 |
| `document` | das Hauptdokument, siehe unten |

## Das Hauptdokument

Das Hauptdokument ist entweder ein Weblink oder ein Pfad in den Dateien dessen, der es gewählt hat. `document.type` sagt, was der Klient damit tun kann:

| `type` | Bedeutung | Weitere Felder |
|---|---|---|
| `none` | kein Dokument | – |
| `url` | Weblink (nur `http`/`https`); der Klient öffnet ihn im Browser | `url` |
| `file` | Datei, die dieses Konto in den eigenen Nextcloud-Dateien lesen darf | `name`, `mimeType`, `size`, `fileId` |
| `unavailable` | ein Pfad ist hinterlegt, das Konto kann die Datei nicht lesen (nicht geteilt, verschoben, gelöscht) | `name` |

- Ein Pfad wird **immer in den Dateien des anfragenden Kontos** gelesen, nie in denen eines anderen. Welche Datei ein Konto bekommt, entscheiden damit Nextcloud-Freigaben, nicht VertragsWerk. Freigaben mit „Download verbergen“ und reine Ansichtsfreigaben liefert die API nicht aus (`unavailable`).
- Der Pfad gilt für jedes Konto in dessen eigenen Dateien: liegt dort unter diesem Pfad eine andere Datei, bekommt das Konto diese. Ein Klient zeigt sie deshalb als „Datei mit diesem Pfad in deinen Dateien“, nicht als geprüftes Vertragsdokument.
- `GET /contracts/{id}/document` liefert den Inhalt bei `type: "file"` und sonst `404 DOCUMENT_NOT_FOUND`. PDF, PNG und JPEG kommen mit ihrem Typ und `Content-Disposition: inline`; alles andere als `application/octet-stream` mit `attachment`. Die Antwort trägt `X-Content-Type-Options: nosniff` und `Cache-Control: private, no-store`.

## Anstehende Fristen

`GET /deadlines` listet, was in den nächsten Tagen fällig wird, früheste zuerst. Es sind dieselben Termine wie in der Vertragsliste und in den Erinnerungen.

| Parameter | Bedeutung |
|---|---|
| `days` | Fenster ab heute in Tagen, Standard 90, höchstens 366 |
| `limit` | höchstens so viele Zeilen, Standard 50, höchstens 200 |
| `offset` | so viele Zeilen überspringen, ab 0, Standard 0 |

```json
{ "contractId": 11, "name": "Mobilfunk", "vendor": "Telekom", "kind": "cancellation_deadline",
  "date": "2026-12-31", "daysLeft": 16, "cancellationPeriod": "3 months", "renewalPeriod": "12 months" }
```

- `kind`: `cancellation_deadline` ist der letzte Tag für die Kündigung eines automatisch verlängerten Vertrags, `renewal` der Tag, an dem er sich verlängert, `end` der Tag, an dem ein befristeter oder gekündigter Vertrag endet.
- Ein Vertrag kann zwei Zeilen haben (Kündigungsfrist und Verlängerung).
- Die Reihenfolge ist fest: Datum, Name, Vertrags-ID, Art. `X-Total-Count` zählt alle Zeilen des Fensters, nicht nur die der Seite; ein Klient blättert mit `offset`, bis er sie alle hat.
- „Heute“ ist der Kalendertag in der Zeitzone des Kontos. Heute fällige Termine haben `daysLeft: 0` und fallen erst nach Mitternacht heraus. Das Fenster endet **vor** dem Tag `heute + days`.
- Anders als die Erinnerungen ignoriert die Liste den Schalter „Erinnerung“ am Vertrag: sie zeigt alle Fristen der sichtbaren Verträge.

## Kosten

`GET /costs` summiert die laufenden Verträge mit Betrag. Verträge, die nicht mehr laufen, noch nicht begonnen haben oder archiviert sind, zählen nicht.

```json
{
  "today": "2026-12-15", "hasIncome": false, "irregularCount": 1,
  "totals": [{ "currency": "EUR", "amountType": "netto", "count": 3, "costs": 1248.15, "income": 0, "monthly": 1248.15, "yearly": 14977.8 }],
  "byCategoryAvailable": true,
  "byCategory": [{ "label": "Miete", "currency": "EUR", "amountType": "netto", "count": 1, "costs": 1200, "income": 0, "monthly": 1200, "yearly": 14400 }]
}
```

- Summen gibt es je Währung **und** je netto/brutto; sie werden nie vermischt oder umgerechnet.
- `monthly` ist die Summe auf einen Monat umgerechnet, `yearly` das Zwölffache. Negative Beträge sind Einnahmen und stehen in `income`.
- Die Aufteilung nach Kategorie gehört zu WerkPlus (`vw_reports`). Ohne WerkPlus ist `byCategoryAvailable` `false` und `byCategory` leer; `totals` gibt es immer.
- `label` ist der Kategoriename, `null` für Verträge ohne Kategorie.
- `irregularCount` zählt laufende Verträge mit einmaliger Zahlung oder ohne Zahlungsintervall; sie lassen sich nicht auf einen Monat umrechnen und stehen in keiner Summe.
- Die Aufteilung nach Vertragspartner gehört zu den WerkPlus-Berichten und steht hier nicht.

## Erinnerungen in der Nextcloud-Glocke

Zusätzlich zu E-Mail und Talk meldet VertragsWerk anstehende Fristen als Nextcloud-Benachrichtigung. Die mobilen Apps lesen sie über die Benachrichtigungs-API von Nextcloud (`/ocs/v2.php/apps/notifications/api/v2/notifications`). Eine Meldung der App hat `app: "contractmanager"`, `object_type: "contract"` und die Vertrags-ID in `object_id`.

- Wer sie bekommt und wann, bestimmen dieselben Regeln wie bei E-Mail und Talk (Modus, Vorlaufzeit, Abbestellen je Vertrag).
- Jedes Konto kann sie ein- oder ausschalten: `PUT /api/settings` mit `{"notificationReminder": true}`; `GET /api/settings` nennt den Stand. Standard ist aus (die Vorgabe steht an einer Stelle: `SettingsService::DEFAULT_NOTIFICATION_REMINDER`). In der Oberfläche steht der Schalter unter Einstellungen, Benachrichtigungen.
- Die Meldung verschwindet von selbst, sobald sie nicht mehr stimmt: der Vertrag liegt im Papierkorb oder im Archiv, ist beendet oder gekündigt worden, die Erinnerung ist am Vertrag ausgeschaltet, die Frist hat sich verschoben oder ist verstrichen, oder das Konto darf den Vertrag nicht mehr sehen. Sie kommt nicht zurück, wenn der Vertrag danach wieder gilt; die nächste Erinnerung (zweite Vorlaufzeit oder neue Laufzeit) erscheint wie gewohnt.
- Verantwortliche ohne VertragsWerk-Rolle bekommen keine Meldung in der Glocke, sondern wie bisher E-Mail und Talk.
- VertragsWerk selbst schickt keinen Push aufs Handy; die App holt die Meldungen ab. Hat die Person die Nextcloud-App auf dem Gerät angemeldet, kann Nextcloud die Meldung wie jede andere Benachrichtigung dorthin schicken, samt Vertragsname.
