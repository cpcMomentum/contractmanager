<!--
	SPDX-FileCopyrightText: 2026 cpcMomentum
	SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div v-if="visible" class="mcp-keys">
		<p v-if="!restricted" class="mcp-keys__hint">
			{{ t('contractmanager', 'Ein KI-Werkzeug wie Claude Code oder Cursor arbeitet mit deinem Schlüssel in deinem Namen. Es sieht und darf genau das, was du in VertragsWerk siehst und darfst. Löschen, Archivieren und Einstellungen bleiben der Oberfläche vorbehalten.') }}
		</p>

		<NcNoteCard v-if="loadError" type="error" :text="loadError" />

		<template v-if="list">
			<template v-if="!restricted">
				<NcNoteCard v-if="!list.licensed" type="info">
					<p>{{ t('contractmanager', 'Der KI-Zugriff über MCP ist Teil von WerkPlus. Ohne WerkPlus-Lizenz weist VertragsWerk jede Anfrage von KI-Werkzeugen ab.') }}</p>
					<WerkPlusUnlockLink />
				</NcNoteCard>
				<NcNoteCard v-else-if="!list.enabled" type="info" :text="t('contractmanager', 'Der KI-Zugriff ist noch nicht eingeschaltet. Bitte deine Administration, ihn in der Verwaltung freizugeben.')" />

				<div class="mcp-keys__block">
					<label class="mcp-keys__label" for="mcp-keys-url">{{ t('contractmanager', 'Server-Adresse') }}</label>
					<div class="mcp-keys__row">
						<NcTextField id="mcp-keys-url"
							:model-value="list.url"
							:label-outside="true"
							:label="t('contractmanager', 'Server-Adresse')"
							readonly />
						<NcButton :disabled="list.url === ''" @click="copyText(list.url)">
							{{ t('contractmanager', 'Kopieren') }}
						</NcButton>
					</div>
				</div>

				<h4 class="mcp-keys__subheading">
					{{ t('contractmanager', 'Neuen Schlüssel erzeugen') }}
				</h4>

				<NcNoteCard v-if="token !== ''" type="success">
					<p>{{ t('contractmanager', 'Kopiere den Schlüssel jetzt. Er wird nur dieses eine Mal angezeigt.') }}</p>
					<div class="mcp-keys__row">
						<NcTextField :model-value="token"
							:label-outside="true"
							:label="t('contractmanager', 'Neuer Schlüssel')"
							readonly />
						<NcButton @click="copyText(token)">
							{{ t('contractmanager', 'Kopieren') }}
						</NcButton>
						<NcButton @click="token = ''">
							{{ t('contractmanager', 'Schließen') }}
						</NcButton>
					</div>
					<p>{{ t('contractmanager', 'Fertige Befehle mit diesem Schlüssel:') }}</p>
					<div v-for="tool in tools" :key="tool.name" class="mcp-keys__command">
						<h5 class="mcp-keys__tool">
							{{ tool.name }}
						</h5>
						<div class="mcp-keys__row mcp-keys__row--top">
							<pre class="mcp-keys__code">{{ tool.text }}</pre>
							<NcButton class="mcp-keys__copy"
								:aria-label="t('contractmanager', 'Befehl für {tool} kopieren', { tool: tool.name })"
								@click="copyText(tool.text)">
								{{ t('contractmanager', 'Kopieren') }}
							</NcButton>
						</div>
					</div>
				</NcNoteCard>

				<NcNoteCard v-if="createError" type="error" :text="createError" />

				<div class="mcp-keys__block">
					<label class="mcp-keys__label" for="mcp-keys-name">{{ t('contractmanager', 'Name des Schlüssels') }}</label>
					<NcTextField id="mcp-keys-name"
						v-model="name"
						class="mcp-keys__name"
						:label-outside="true"
						:label="t('contractmanager', 'Name des Schlüssels')"
						:placeholder="t('contractmanager', 'z. B. Claude Code auf dem Laptop')"
						:maxlength="64"
						:disabled="busy"
						@keydown.enter="create" />
				</div>
				<NcCheckboxRadioSwitch v-model="readOnly" type="switch" :disabled="busy">
					{{ t('contractmanager', 'Nur lesen') }}
				</NcCheckboxRadioSwitch>
				<p class="mcp-keys__hint">
					{{ t('contractmanager', 'Das Werkzeug kann dann nichts ändern.') }}
				</p>
				<NcButton variant="primary" :disabled="busy || name.trim() === ''" @click="create">
					{{ t('contractmanager', 'Schlüssel erzeugen') }}
				</NcButton>
			</template>
			<NcNoteCard v-else type="info" :text="t('contractmanager', 'Du hast keinen Zugriff mehr auf VertragsWerk. Deine Schlüssel funktionieren deshalb nicht, würden aber wieder gelten, sobald du den Zugriff zurückbekommst. Hier kannst du sie widerrufen.')" />

			<h4 class="mcp-keys__subheading">
				{{ t('contractmanager', 'Deine Schlüssel') }}
			</h4>

			<p v-if="list.keys.length === 0" class="mcp-keys__hint">
				{{ t('contractmanager', 'Du hast noch keinen Schlüssel.') }}
			</p>
			<div v-else class="mcp-keys__scroll">
				<table class="mcp-keys__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('contractmanager', 'Name') }}
							</th>
							<th scope="col">
								{{ t('contractmanager', 'Läuft ab') }}
							</th>
							<th scope="col">
								{{ t('contractmanager', 'Zuletzt benutzt') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{ t('contractmanager', 'Aktionen') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="key in list.keys" :key="key.id">
							<th scope="row">
								{{ key.name }}
								<span class="mcp-keys__sub">{{ key.readOnly ? t('contractmanager', 'Nur lesen') : t('contractmanager', 'Lesen und schreiben') }}</span>
								<span class="mcp-keys__sub">{{ t('contractmanager', 'Erstellt') }} {{ formatUnixDate(key.createdAt) }}</span>
							</th>
							<td>
								<span v-if="key.expired" class="mcp-keys__expired">{{ t('contractmanager', 'Abgelaufen') }}</span>
								<template v-else>
									{{ formatUnixDate(key.expiresAt) }}
								</template>
							</td>
							<td>{{ key.lastUsedAt === null ? t('contractmanager', 'Noch nie') : formatUnixDate(key.lastUsedAt) }}</td>
							<td>
								<NcButton :disabled="busy" @click="revoking = key">
									{{ t('contractmanager', 'Widerrufen') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p v-if="!restricted" class="mcp-keys__hint">
				{{ n('contractmanager', 'Höchstens %n gültiger Schlüssel.', 'Höchstens %n gültige Schlüssel.', list.maxKeys) }}
				{{ n('contractmanager', 'Ein Schlüssel gilt %n Tag.', 'Ein Schlüssel gilt %n Tage.', list.keyDays) }}
			</p>

			<div v-if="!restricted" class="mcp-keys__setup">
				<h4 class="mcp-keys__subheading">
					{{ t('contractmanager', 'Werkzeug einrichten') }}
				</h4>
				<p class="mcp-keys__hint">
					{{ t('contractmanager', 'Erzeuge oben einen Schlüssel, dann erscheinen diese Befehle fertig mit Schlüssel. Hast du schon einen, ersetze {placeholder} durch ihn.', { placeholder: placeholderText }) }}
				</p>
				<div v-for="tool in placeholderTools" :key="tool.name" class="mcp-keys__command">
					<h5 class="mcp-keys__tool">
						{{ tool.name }}
					</h5>
					<pre class="mcp-keys__code">{{ tool.text }}</pre>
				</div>
				<h5 class="mcp-keys__tool">
					claude.ai
				</h5>
				<p class="mcp-keys__hint">
					{{ t('contractmanager', 'claude.ai verbindet sich ohne Schlüssel über die Anmeldung mit deinem Nextcloud-Konto, wenn deine Administration das eingerichtet hat.') }}
				</p>
			</div>
		</template>

		<NcDialog :open="revoking !== null"
			:name="t('contractmanager', 'Schlüssel widerrufen?')"
			size="normal"
			@update:open="revoking = null">
			<p v-if="revoking !== null">
				{{ t('contractmanager', 'Schlüssel „{name}“ widerrufen? Werkzeuge mit diesem Schlüssel verlieren sofort den Zugriff.', { name: revoking.name }) }}
			</p>
			<template #actions>
				<NcButton :disabled="busy" @click="revoking = null">
					{{ t('contractmanager', 'Abbrechen') }}
				</NcButton>
				<NcButton variant="error" :disabled="busy" @click="revoke">
					{{ t('contractmanager', 'Widerrufen') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import McpKeyService, { type McpKey, type McpKeyList } from '../services/McpKeyService'
import { PasswordConfirmationCancelled } from '../services/passwordConfirmation'
import { copyText } from '../utils/clipboard'
import { formatUnixDate } from '../utils/dateUtils.js'
import WerkPlusUnlockLink from './WerkPlusUnlockLink.vue'

const props = defineProps<{
	/** Auf der Seite ohne Zugriff: kein Fehlerkasten, nichts vor dem Laden. */
	quiet?: boolean
}>()

const list = ref<McpKeyList | null>(null)
const busy = ref(false)
const loadError = ref('')
const createError = ref('')
const name = ref('')
const readOnly = ref(false)
// Der Klartext lebt nur hier, bis er geschlossen wird.
const token = ref('')
const revoking = ref<McpKey | null>(null)

const restricted = computed(() => list.value !== null && !list.value.allowed)
const visible = computed(() => {
	if (props.quiet && (list.value === null || loadError.value !== '')) {
		return false
	}

	return !(restricted.value && list.value?.keys.length === 0)
})

const placeholderText = computed(() => t('contractmanager', 'DEIN_SCHLÜSSEL'))

interface ToolCommand {
	name: string
	text: string
}

function commandsFor(secret: string): ToolCommand[] {
	const url = list.value?.url ?? ''
	return [
		{ name: 'Claude Code', text: `claude mcp add --transport http vertragswerk ${url} --header "Authorization: Bearer ${secret}"` },
		{ name: 'OpenCode', text: `opencode mcp add vertragswerk --global --url ${url} --header "Authorization=Bearer ${secret}"` },
		{
			name: 'Cursor (~/.cursor/mcp.json)',
			text: JSON.stringify({ mcpServers: { vertragswerk: { url, headers: { Authorization: `Bearer ${secret}` } } } }, null, 2),
		},
	]
}

const tools = computed(() => commandsFor(token.value))
const placeholderTools = computed(() => commandsFor(placeholderText.value))

function errorOf(e: unknown): { status?: number, message?: string } {
	const response = (e as { response?: { status?: number, data?: { error?: string } } }).response
	return { status: response?.status, message: response?.data?.error ?? (e as Error).message }
}

async function load(): Promise<void> {
	try {
		list.value = await McpKeyService.list()
	} catch (e: unknown) {
		const { status, message } = errorOf(e)
		loadError.value = status === 403 && message
			? message
			: t('contractmanager', 'Der Stand des KI-Zugriffs konnte nicht geladen werden.')
	}
}

async function reload(): Promise<void> {
	try {
		list.value = await McpKeyService.list()
	} catch {
		showError(t('contractmanager', 'Die Liste konnte nicht aktualisiert werden.'))
	}
}

async function create(): Promise<void> {
	if (busy.value || name.value.trim() === '') {
		return
	}

	busy.value = true
	createError.value = ''
	try {
		const created = await McpKeyService.create(name.value.trim(), readOnly.value)
		token.value = created.token
		name.value = ''
		readOnly.value = false
		await reload()
	} catch (e: unknown) {
		const { status, message } = errorOf(e)
		if (e instanceof PasswordConfirmationCancelled) {
			createError.value = e.message
		} else if (status !== undefined && [400, 402, 403, 409].includes(status) && message) {
			createError.value = message
		} else {
			showError(t('contractmanager', 'Schlüssel konnte nicht erzeugt werden'))
		}
	} finally {
		busy.value = false
	}
}

async function revoke(): Promise<void> {
	const key = revoking.value
	if (busy.value || key === null) {
		return
	}

	busy.value = true
	try {
		await McpKeyService.revoke(key.id)
		revoking.value = null
		await reload()
	} catch {
		showError(t('contractmanager', 'Schlüssel konnte nicht widerrufen werden'))
	} finally {
		busy.value = false
	}
}

onMounted(load)
onBeforeUnmount(() => {
	token.value = ''
})
</script>

<style scoped>
.mcp-keys {
	min-width: 0;
	max-width: 100%;
}

.mcp-keys__tool {
	margin: 16px 0 4px;
	font-size: 13px;
	font-weight: 600;
}

.mcp-keys__hint {
	color: var(--color-text-maxcontrast);
	margin: 4px 0 12px;
	font-size: 13px;
}

.mcp-keys__block {
	margin-bottom: 12px;
}

.mcp-keys__label {
	display: block;
	font-weight: 600;
	margin-bottom: 4px;
}

.mcp-keys__row {
	display: flex;
	align-items: center;
	gap: 8px;
	max-width: 620px;
}

.mcp-keys__row--top {
	align-items: flex-start;
	max-width: none;
}

.mcp-keys__row--top .mcp-keys__code {
	flex: 1;
	min-width: 0;
	margin: 0;
}

.mcp-keys__row > :not(:first-child) {
	flex-shrink: 0;
}

.mcp-keys__name {
	max-width: 400px;
}

.mcp-keys__subheading {
	margin: 24px 0 8px;
	font-size: 14px;
}

.mcp-keys__scroll {
	overflow-x: auto;
}

.mcp-keys__table {
	width: 100%;
	border-collapse: collapse;
}

.mcp-keys__table th,
.mcp-keys__table td {
	padding: 6px 8px;
	text-align: start;
	vertical-align: middle;
}

.mcp-keys__sub {
	display: block;
	font-size: 13px;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.mcp-keys__expired {
	color: var(--color-error-text, var(--color-error));
}

.mcp-keys__code {
	padding: 8px 12px;
	white-space: pre-wrap;
	overflow-wrap: anywhere;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-background-dark);
	font-size: 13px;
}
</style>
