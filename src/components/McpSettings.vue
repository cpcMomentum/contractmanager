<!--
	SPDX-FileCopyrightText: 2026 cpcMomentum
	SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="mcp">
		<p class="mcp__hint">
			{{ t('contractmanager', 'Claude kann VertragsWerk über MCP lesen und Verträge anlegen oder ändern, immer mit den Rechten der angemeldeten Person. Löschen, Archivieren und Einstellungen bleiben der Oberfläche vorbehalten.') }}
		</p>

		<NcNoteCard v-if="loadError" type="error" :text="loadError" />

		<template v-if="status">
			<NcNoteCard v-if="!status.licensed" type="info">
				<p>{{ t('contractmanager', 'Der KI-Zugriff über MCP ist Teil von WerkPlus. Ohne WerkPlus-Lizenz weist VertragsWerk jede Anfrage von Claude ab, die Einstellungen bleiben gespeichert.') }}</p>
				<WerkPlusUnlockLink />
			</NcNoteCard>

			<NcCheckboxRadioSwitch :model-value="status.switchedOn"
				:disabled="busy || (!status.licensed && !status.switchedOn)"
				type="switch"
				@update:model-value="toggle">
				{{ t('contractmanager', 'MCP-Endpunkt eingeschaltet') }}
			</NcCheckboxRadioSwitch>

			<NcNoteCard v-if="actionError" type="error" :text="actionError" />

			<NcNoteCard v-if="status.switchedOn && status.ready" type="success">
				<p>{{ t('contractmanager', 'Der Endpunkt ist eingerichtet. In Claude wird diese Adresse eingetragen:') }}</p>
				<p><code>{{ status.resourceUrl }}</code></p>
			</NcNoteCard>
			<NcNoteCard v-else-if="status.switchedOn && status.problems.length" type="warning">
				<p v-for="problem in status.problems" :key="problem" class="mcp__problem">
					{{ problem }}
				</p>
			</NcNoteCard>

			<p class="mcp__hint mcp__hint--small">
				{{ t('contractmanager', 'Für Schlüssel ist kein occ nötig: Die Endpunkt-URL wird beim Einschalten automatisch gesetzt, und die Nutzer erzeugen ihre Schlüssel selbst in VertragsWerk unter Einstellungen › KI-Zugriff. Nur die zugelassenen oidc-Clients für claude.ai werden weiterhin per occ eingetragen. Die Schritte stehen in der Anleitung.') }}
				<a class="mcp__link"
					href="https://github.com/cpcMomentum/contractmanager/blob/main/README.md#ki-zugriff-über-mcp"
					target="_blank"
					rel="noopener noreferrer">{{ t('contractmanager', 'Anleitung öffnen') }}</a>
			</p>

			<h4 class="mcp__subheading">
				{{ t('contractmanager', 'Gültigkeit neuer Schlüssel') }}
			</h4>
			<NcNoteCard v-if="daysError" type="error" :text="daysError" />
			<div class="mcp__row">
				<NcTextField id="mcp-key-days"
					v-model="days"
					class="mcp__days"
					type="number"
					:min="status.minKeyDays"
					:max="status.maxKeyDays"
					:label-outside="true"
					:label="t('contractmanager', 'Gültigkeit neuer Schlüssel (Tage)')"
					:disabled="busy" />
				<NcButton :disabled="busy || days === String(status.keyDays)" @click="saveDays">
					{{ t('contractmanager', 'Speichern') }}
				</NcButton>
			</div>
			<p class="mcp__hint mcp__hint--small">
				{{ t('contractmanager', 'Zwischen {min} und {max} Tagen. Gilt für Schlüssel, die danach erzeugt werden.', { min: String(status.minKeyDays), max: String(status.maxKeyDays) }) }}
			</p>

			<h4 class="mcp__subheading">
				{{ t('contractmanager', 'Zugänge') }}
			</h4>
			<p v-if="status.accesses.length === 0" class="mcp__hint">
				{{ t('contractmanager', 'Noch keine Verbindungen.') }}
			</p>
			<div v-else class="mcp__scroll">
				<table class="mcp__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('contractmanager', 'Person') }}
							</th>
							<th scope="col">
								{{ t('contractmanager', 'Seit') }}
							</th>
							<th scope="col">
								{{ t('contractmanager', 'Zuletzt benutzt') }}
							</th>
							<th scope="col">
								{{ t('contractmanager', 'Status') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{ t('contractmanager', 'Aktionen') }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="access in status.accesses" :key="access.id">
							<th scope="row">
								{{ access.displayName }}
								<span class="mcp__sub">{{ accessText(access) }}</span>
							</th>
							<td>{{ formatUnixDate(access.firstSeen) }}</td>
							<td>{{ formatUnixDate(access.lastUsed) }}</td>
							<td>
								<span v-if="access.blockedAt !== null" class="mcp__blocked">{{ t('contractmanager', 'Gesperrt') }}</span>
								<template v-else>
									{{ t('contractmanager', 'Aktiv') }}
								</template>
							</td>
							<td>
								<NcButton v-if="access.blockedAt !== null" :disabled="busy" @click="changeAccess(access, false)">
									{{ t('contractmanager', 'Entsperren') }}
								</NcButton>
								<NcButton v-else :disabled="busy" @click="changeAccess(access, true)">
									{{ t('contractmanager', 'Sperren') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p class="mcp__hint mcp__hint--small">
				{{ t('contractmanager', 'Alle Zugänge auf einmal sperrst du, indem du den MCP-Endpunkt ausschaltest.') }}
			</p>
		</template>
	</div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import McpService, { type McpAccess, type McpStatus } from '../services/McpService'
import { formatUnixDate } from '../utils/dateUtils.js'
import WerkPlusUnlockLink from './WerkPlusUnlockLink.vue'

const status = ref<McpStatus | null>(null)
const busy = ref(false)
const loadError = ref('')
const actionError = ref('')
const days = ref('')
const daysError = ref('')

async function load(): Promise<void> {
	try {
		status.value = await McpService.get()
		days.value = String(status.value.keyDays)
	} catch {
		loadError.value = t('contractmanager', 'Der Stand des KI-Zugriffs konnte nicht geladen werden.')
	}
}

async function toggle(on: boolean): Promise<void> {
	busy.value = true
	actionError.value = ''
	try {
		status.value = await McpService.setSwitchedOn(on)
	} catch (e: unknown) {
		actionError.value = errorMessage(e)
	} finally {
		busy.value = false
	}
}

function errorMessage(e: unknown): string {
	const data = (e as { response?: { data?: { error?: string } } }).response?.data
	return data?.error ?? t('contractmanager', 'Die Einstellung konnte nicht gespeichert werden.')
}

async function saveDays(): Promise<void> {
	daysError.value = ''
	const value = Number(days.value)
	if (days.value.trim() === '' || !Number.isInteger(value)) {
		daysError.value = t('contractmanager', 'Bitte eine ganze Zahl eingeben.')
		return
	}

	busy.value = true
	try {
		status.value = await McpService.setKeyDays(value)
		days.value = String(status.value.keyDays)
	} catch (e: unknown) {
		daysError.value = errorMessage(e)
	} finally {
		busy.value = false
	}
}

function accessText(access: McpAccess): string {
	if (access.via === 'key') {
		return access.keyName === null
			? t('contractmanager', 'Schlüssel (gelöscht)')
			: t('contractmanager', 'Schlüssel „{name}“', { name: access.keyName })
	}
	const short = access.credential.length > 16 ? `${access.credential.slice(0, 16)}…` : access.credential
	return t('contractmanager', 'OAuth-Client {id}', { id: short })
}

async function changeAccess(access: McpAccess, block: boolean): Promise<void> {
	busy.value = true
	actionError.value = ''
	try {
		status.value = block ? await McpService.blockAccess(access.id) : await McpService.unblockAccess(access.id)
	} catch (e: unknown) {
		actionError.value = errorMessage(e)
	} finally {
		busy.value = false
	}
}

onMounted(load)
</script>

<style scoped>
.mcp__hint {
	color: var(--color-text-maxcontrast);
	margin: 0 0 12px;
}

.mcp__hint--small {
	margin-top: 12px;
	font-size: 0.9em;
}

.mcp__problem + .mcp__problem {
	margin-top: 8px;
}

.mcp__link {
	display: inline-block;
	font-weight: 600;
}

.mcp__subheading {
	margin: 24px 0 8px;
	font-size: 14px;
}

.mcp__row {
	display: flex;
	align-items: center;
	gap: 8px;
}

.mcp__days {
	max-width: 160px;
}

.mcp__scroll {
	overflow-x: auto;
}

.mcp__table {
	width: 100%;
	border-collapse: collapse;
}

.mcp__table th,
.mcp__table td {
	padding: 6px 8px;
	text-align: start;
	vertical-align: middle;
}

.mcp__sub {
	display: block;
	font-size: 13px;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
}

.mcp__blocked {
	color: var(--color-error-text, var(--color-error));
}

.mcp :deep(code) {
	word-break: break-all;
}
</style>
