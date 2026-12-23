# VertragsWerk

Nextcloud App zur Vertragsverwaltung mit automatischen Kündigungserinnerungen.
Die App-ID bleibt `contractmanager`.

## Features

- Zentrale Vertragsverwaltung
- Automatische Erinnerungen vor Kündigungsfristen
- Kategorisierung von Verträgen
- Archiv für beendete Verträge
- Integration mit Nextcloud Files für Anhänge
- Export/Import der eigenen Vertragsdaten über Nextcloud [user_migration](https://github.com/nextcloud/user_migration)

## Datenexport und -import

Die Vertragsdaten eines Nutzers (inklusive Kategorien sowie Kündigungs- und
Erinnerungseinstellungen) lassen sich über den Standard-Mechanismus von Nextcloud
exportieren und wieder importieren – „Persönliche Einstellungen → Daten migrieren"
bzw. `occ user:export` / `occ user:import`. Dokument-Anhänge sind als Pfad-Referenzen
hinterlegt und werden vom Standard-Datei-Migrator mitgenommen.

**Voraussetzung:** Die offizielle App
[user_migration](https://github.com/nextcloud/user_migration) muss installiert sein.
Ohne sie ist der Migrator zwar registriert, wird aber nicht ausgelöst.

## KI-Zugriff über MCP

KI-Werkzeuge (Claude Code, OpenCode, Cursor, VS Code, claude.ai) können VertragsWerk als MCP-Server nutzen.
Die Anmeldung läuft entweder mit einem persönlichen App-Schlüssel oder per OAuth (oidc,
nur für claude.ai nötig), jeweils als die Nextcloud-Person. Claude sieht und darf
genau das, was diese Person in VertragsWerk sieht und darf. Der Zugang ist Teil von
WerkPlus (Flag `vw_mcp`). Ohne Lizenz weist der Endpunkt jede Anfrage ab, die
Einstellungen bleiben gespeichert.

Werkzeuge: `list_contracts`, `get_contract`, `list_categories`, `upcoming_deadlines`,
`create_contract`, `update_contract`, `set_cancellation`. Löschen, Papierkorb, Archiv,
Übertragen, Einstellungen und Berechtigungen gibt es über MCP nicht. Die Sichtbarkeit
„privat“ lässt sich beim Anlegen setzen, über MCP aber nicht ändern.

### In drei Schritten einrichten (ohne occ)

Für Claude Code, OpenCode, Cursor und VS Code reicht ein persönlicher Schlüssel.

1. Als Admin unter **Verwaltung › KI-Zugriff über MCP** den Endpunkt einschalten. Die
   Adresse trägt VertragsWerk dabei selbst ein. Dort lässt sich auch einstellen, wie viele
   Tage ein Schlüssel gilt (Standard 90), und Personen sperren. Eine Sperre gilt für die
   ganze Person: für alle ihre Schlüssel und verbundenen Werkzeuge, auch für später angelegte.
2. Jede Person mit VertragsWerk-Rolle erzeugt in VertragsWerk unter **Einstellungen › KI-Zugriff**
   einen Schlüssel (nur lesend oder mit Schreibrecht, höchstens 5 gültige). Er wird nur
   einmal angezeigt.
3. Direkt darunter stehen die fertigen Befehle mit diesem Schlüssel. Einen kopieren und im
   Terminal ausführen beziehungsweise in die Konfiguration übernehmen, zum Beispiel:

```bash
claude mcp add --transport http vertragswerk "https://cloud.example.com/apps/contractmanager/mcp" --header "Authorization: Bearer vwmcp_…"
opencode mcp add vertragswerk --global --url "https://cloud.example.com/apps/contractmanager/mcp" --header "Authorization=Bearer vwmcp_…"
```

```json
// Cursor: ~/.cursor/mcp.json
{ "mcpServers": { "vertragswerk": { "url": "https://cloud.example.com/apps/contractmanager/mcp", "headers": { "Authorization": "Bearer vwmcp_…" } } } }
```

Der Schlüssel handelt mit den Rechten der Person. Wer die VertragsWerk-Rolle verliert, kommt
nicht mehr durch, kann die eigenen Schlüssel aber weiter widerrufen (auf der Seite „Kein Zugriff“);
sie gelten wieder, sobald die Rolle zurück ist. Beim Löschen eines Kontos verschwinden seine
Schlüssel.

Empfehlungen wie das Audit-Log zeigt die Verwaltung unter dem Schalter an. Sie sperren den
Endpunkt nicht.

### Anmeldung über claude.ai

Nur nötig, wenn Personen sich aus claude.ai (Web, Desktop, Mobil) verbinden sollen; oidc
bleibt dafür eine Option neben den Schlüsseln. Voraussetzungen: die App **OpenID Connect Provider** (`oidc`) ab 2.5, ein verteilter Cache
(`memcache.distributed`) und für das Protokoll die App **Auditing / Logging** (`admin_audit`).
Die Bearer-Prüfung von `user_oidc` (`oidc_provider_bearer_validation`) bleibt aus.

```bash
URL="https://cloud.example.com/apps/contractmanager/mcp"   # mit /index.php, falls die Instanz keine Pretty-URLs hat
occ config:app:set oidc refresh_expire_time --value=2592000

# claude.ai, Desktop, Mobil
occ oidc:create "Claude VertragsWerk" https://claude.ai/api/mcp/auth_callback \
  -t confidential --token_type=jwt \
  --allowed_scopes="openid profile offline_access" --resource_url="$URL"
# Claude Code
occ oidc:create "Claude Code VertragsWerk" "http://localhost:*/callback" "http://127.0.0.1:*/callback" \
  -t public --token_type=jwt \
  --allowed_scopes="openid profile offline_access" --resource_url="$URL"

occ config:app:set contractmanager mcp_allowed_clients --value="<client-id-1>,<client-id-2>"
```

Danach unter **Verwaltung › KI-Zugriff über MCP** in VertragsWerk den Endpunkt einschalten.
Die Endpunkt-URL (`mcp_resource_url`) setzt VertragsWerk dabei selbst; per occ nur
überschreiben, wenn die Instanz hinter einem Proxy unter anderer Adresse erreichbar ist.
Fehlt noch etwas, steht es dort und unter **Verwaltung › Übersicht**.

In Claude Code:

```bash
claude mcp add --transport http vertragswerk "$URL" --client-id <client-id-2>
```

In claude.ai: Einstellungen › Connectors › Custom Connector, URL wie oben, unter
„Erweitert“ Client-ID und Client-Secret des ersten Clients.

Verbinden kann jedes aktive Konto mit einer VertragsWerk-Rolle (Admin, Bearbeiter,
Betrachter). Jede Änderung über MCP steht im Audit-Log als
`VertragsWerk MCP: <werkzeug> by <konto> on contract <id> via client <client-id>`,
ohne Inhalte. Grenzen je Person und Stunde: 1200 Lesezugriffe, 60 neue Verträge,
120 Änderungen.

Der MCP-Kern unter `lib/Mcp/Core/` kommt aus
[nc-app-tooling](https://github.com/cpcMomentum/nc-app-tooling) und wird nur mit
`npm run mcp:sync` erneuert; die CI prüft das mit `npm run mcp:check`.

## Anforderungen

- Nextcloud 32+
- PHP 8.2+
- Node.js 20+

## Installation

### Entwicklung

```bash
# Dependencies installieren
npm install
composer install

# Frontend bauen (Development)
npm run watch

# Frontend bauen (Production)
npm run build
```

### Deployment

1. `npm run build` ausführen
2. Ordner `contractmanager/` nach `/var/www/nextcloud/apps/` kopieren
3. App aktivieren: `php occ app:enable contractmanager`

## Lizenz

AGPL-3.0-or-later

VertragsWerk ist kostenlos und Open Source. Wer die Weiterentwicklung
unterstützen möchte, findet mit WerkPlus optionale Zusatzfunktionen für alle
Werk-Apps. Welche es für VertragsWerk gibt, steht auf
https://werkwolke.de/funktionen#vertragswerk

## Autor

cpcMomentum GmbH - https://cpcMomentum.com
