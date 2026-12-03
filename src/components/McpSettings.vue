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
				{{ t('contractmanager', 'Die zugelassenen oidc-Clients und die Endpunkt-URL werden per occ eingetragen. Die Schritte stehen in der Anleitung.') }}
				<a class="mcp__link"
					href="https://github.com/cpcMomentum/contractmanager/blob/main/README.md#ki-zugriff-über-mcp"
					target="_blank"
					rel="noopener noreferrer">{{ t('contractmanager', 'Anleitung öffnen') }}</a>
			</p>
		</template>
	</div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import McpService, { type McpStatus } from '../services/McpService'
import WerkPlusUnlockLink from './WerkPlusUnlockLink.vue'

const status = ref<McpStatus | null>(null)
const busy = ref(false)
const loadError = ref('')
const actionError = ref('')

async function load(): Promise<void> {
	try {
		status.value = await McpService.get()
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
		const data = (e as { response?: { data?: { error?: string } } }).response?.data
		actionError.value = data?.error ?? t('contractmanager', 'Die Einstellung konnte nicht gespeichert werden.')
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

.mcp :deep(code) {
	word-break: break-all;
}
</style>
