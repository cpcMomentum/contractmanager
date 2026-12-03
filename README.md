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

Claude (claude.ai, Claude Desktop, Claude Code) kann VertragsWerk als Connector nutzen.
Die Anmeldung läuft per OAuth als die jeweilige Nextcloud-Person. Claude sieht und darf
genau das, was diese Person in VertragsWerk sieht und darf. Der Zugang ist Teil von
WerkPlus (Flag `vw_mcp`). Ohne Lizenz weist der Endpunkt jede Anfrage ab, die
Einstellungen bleiben gespeichert.

Werkzeuge: `list_contracts`, `get_contract`, `list_categories`, `upcoming_deadlines`,
`create_contract`, `update_contract`, `set_cancellation`. Löschen, Papierkorb, Archiv,
Übertragen, Einstellungen und Berechtigungen gibt es über MCP nicht. Die Sichtbarkeit
„privat“ lässt sich beim Anlegen setzen, über MCP aber nicht ändern.

### Einrichten

Voraussetzungen: die App **OpenID Connect Provider** (`oidc`) ab 2.5, ein verteilter Cache
(`memcache.distributed`) und für das Protokoll die App **Auditing / Logging** (`admin_audit`).
Die Bearer-Prüfung von `user_oidc` (`oidc_provider_bearer_validation`) bleibt aus.

```bash
URL="https://cloud.example.com/apps/contractmanager/mcp"   # mit /index.php, falls die Instanz keine Pretty-URLs hat
occ config:app:set contractmanager mcp_resource_url --value="$URL"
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
