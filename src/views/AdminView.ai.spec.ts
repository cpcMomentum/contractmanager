/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { translate, translatePlural } from '@nextcloud/l10n'
import SettingsService from '../services/SettingsService'
import AdminView from './AdminView.vue'

const { stub } = vi.hoisted(() => ({
	stub: (name: string) => ({ default: { name, template: '<div><slot /><slot name="actions" /></div>' } }),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => stub('NcButton'))
vi.mock('@nextcloud/vue/components/NcDialog', () => stub('NcDialog'))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => stub('NcCheckboxRadioSwitch'))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => stub('NcLoadingIcon'))
vi.mock('@nextcloud/vue/components/NcTextField', () => stub('NcTextField'))
vi.mock('@nextcloud/vue/components/NcSelect', () => stub('NcSelect'))
vi.mock('@nextcloud/dialogs', () => ({ getFilePickerBuilder: vi.fn(), showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('@nextcloud/dialogs/style.css', () => ({}))
vi.mock('../components/WerkPlusSettings.vue', () => ({ default: { name: 'WerkPlusSettings', template: '<div />' } }))
vi.mock('../components/McpSettings.vue', () => ({ default: { name: 'McpSettings', template: '<div />' } }))
vi.mock('../services/CategoryService', () => ({ default: { getAll: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/ImportService', () => ({ default: {} }))
vi.mock('../services/ContractService', () => ({ default: { searchUsers: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/SettingsService', () => ({
	default: {
		getUserSettings: vi.fn().mockResolvedValue({}),
		getAdminSettings: vi.fn(),
		getPermissionSettings: vi.fn().mockResolvedValue({ editors: [], viewers: [] }),
		searchUsersAndGroups: vi.fn().mockResolvedValue([]),
		updateAdminSettings: vi.fn(),
	},
}))

type Vm = {
	adminSettings: Record<string, unknown>
	aiStatusText: string
	saveAiSettings: () => Promise<void>
}

async function mountAdmin(settings: Record<string, unknown>) {
	vi.mocked(SettingsService.getAdminSettings).mockResolvedValue(settings as never)
	const wrapper = mount(AdminView, {
		attachTo: document.body,
		global: {
			plugins: [createPinia()],
			mocks: { t: translate, n: translatePlural, $isAdmin: true },
		},
	})
	await flushPromises()
	return wrapper
}

const aiSection = (wrapper: ReturnType<typeof mount>) => wrapper.findAll('.settings-section')
	.find((s) => s.find('h3').text() === 'KI-Vertragsanalyse')!

const labels = (wrapper: ReturnType<typeof mount>) => aiSection(wrapper).findAll('.settings-label').map((l) => l.text())

describe('AdminView: KI-Vertragsanalyse, Quelle', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('zeigt bei eigener Eintragung Anbieter, Key, URL und Modell und keinen Assistent-Hinweis', async () => {
		const wrapper = await mountAdmin({ aiSource: 'own', aiProvider: 'claude', aiApiKey: '••••' })

		expect(labels(wrapper)).toEqual(['Quelle der KI', 'KI-Provider', 'API Key', 'API URL', 'Modell'])
		expect(wrapper.find('.ai-assistant-status').exists()).toBe(false)
		expect(aiSection(wrapper).text()).toContain('Provider, API-Key, URL und Modell werden zusammen gespeichert.')
	})

	it('fällt bei fehlender Quelle auf eigene Eintragung zurück', async () => {
		const wrapper = await mountAdmin({})

		expect((wrapper.vm as unknown as Vm).adminSettings.aiSource).toBe('own')
		expect(labels(wrapper)).toEqual(['Quelle der KI', 'KI-Provider'])
	})

	it('ersetzt bei Assistent die Felder durch Hinweis und zwei Statuszeilen', async () => {
		const wrapper = await mountAdmin({ aiSource: 'assistant', aiProvider: 'claude', aiApiKey: '••••', aiAssistant: { text: true, ocr: false } })

		expect(labels(wrapper)).toEqual(['Quelle der KI'])
		const text = aiSection(wrapper).text()
		expect(text).toContain('Die Analyse läuft über den Nextcloud-Assistenten.')
		expect(text).toContain('Die gewählte Quelle wird gespeichert. Die eigenen Eintragungen bleiben erhalten.')
		expect(text).not.toContain('Provider, API-Key, URL und Modell werden zusammen gespeichert.')
		expect(wrapper.findAll('.ai-assistant-status li')).toHaveLength(2)
	})

	it.each([
		[{ text: true, ocr: true }, 'Textanalyse: verfügbar', 'Texterkennung für gescannte PDFs: verfügbar', 'ai-status--active', 'ai-status--active'],
		[{ text: true, ocr: false }, 'Textanalyse: verfügbar', 'Texterkennung für gescannte PDFs: nicht verfügbar', 'ai-status--active', 'ai-status--inactive'],
		[{ text: false, ocr: true }, 'Textanalyse: nicht verfügbar', 'Texterkennung für gescannte PDFs: verfügbar', 'ai-status--inactive', 'ai-status--active'],
		[{ text: false, ocr: false }, 'Textanalyse: nicht verfügbar', 'Texterkennung für gescannte PDFs: nicht verfügbar', 'ai-status--inactive', 'ai-status--inactive'],
	])('Assistent %j: Statuszeilen mit Text und Klasse', async (aiAssistant, textLine, ocrLine, textCls, ocrCls) => {
		const wrapper = await mountAdmin({ aiSource: 'assistant', aiAssistant })

		const [text, ocr] = wrapper.findAll('.ai-assistant-status li')
		expect(text.text()).toBe(textLine)
		expect(text.classes()).toContain(textCls)
		expect(ocr.text()).toBe(ocrLine)
		expect(ocr.classes()).toContain(ocrCls)
	})

	it('behandelt nur true als verfügbar', async () => {
		const wrapper = await mountAdmin({ aiSource: 'assistant', aiAssistant: { text: 'yes', ocr: 1 } })

		expect(wrapper.findAll('.ai-assistant-status li').map((l) => l.text())).toEqual([
			'Textanalyse: nicht verfügbar',
			'Texterkennung für gescannte PDFs: nicht verfügbar',
		])
	})

	it.each([
		[{ aiSource: 'own', aiProvider: 'claude', aiApiKey: '••••' }, 'Aktiv – Analyse verfügbar', 'ai-status--active'],
		[{ aiSource: 'own', aiProvider: 'claude', aiApiKey: '' }, 'Inaktiv – kein API-Key gespeichert', 'ai-status--inactive'],
		[{ aiSource: 'own', aiProvider: '' }, 'Deaktiviert – kein Provider gewählt', 'ai-status--inactive'],
		[{ aiSource: 'assistant', aiAssistant: { text: true, ocr: false } }, 'Aktiv – Analyse über den Nextcloud-Assistenten verfügbar', 'ai-status--active'],
		[{ aiSource: 'assistant', aiAssistant: { text: false, ocr: true } }, 'Inaktiv – im Nextcloud-Assistenten ist kein Anbieter für Textanalyse eingerichtet', 'ai-status--inactive'],
	])('Statuszeile für %j', async (settings, expected, cls) => {
		const wrapper = await mountAdmin(settings)

		const status = aiSection(wrapper).find('p.ai-status')
		expect(status.text()).toBe(expected)
		expect(status.classes()).toContain(cls)
		expect((wrapper.vm as unknown as Vm).aiStatusText).toBe(expected)
	})

	it('sendet beim Speichern die Quelle mit und übernimmt Quelle und Assistent-Status aus der Antwort', async () => {
		const wrapper = await mountAdmin({ aiSource: 'own', aiProvider: 'claude', aiApiKey: 'sk-1', aiApiUrl: 'http://x', aiModel: 'm' })
		const vm = wrapper.vm as unknown as Vm
		vi.mocked(SettingsService.updateAdminSettings).mockResolvedValue({
			aiSource: 'assistant',
			aiAssistant: { text: true, ocr: true },
			aiProvider: 'claude',
			aiApiKey: '••••',
			aiApiUrl: 'http://x',
			aiModel: 'm',
		} as never)

		await vm.saveAiSettings()
		await flushPromises()

		expect(SettingsService.updateAdminSettings).toHaveBeenCalledWith({
			aiSource: 'own',
			aiProvider: 'claude',
			aiApiKey: 'sk-1',
			aiApiUrl: 'http://x',
			aiModel: 'm',
		})
		expect(vm.adminSettings.aiSource).toBe('assistant')
		expect(vm.adminSettings.aiAssistant).toEqual({ text: true, ocr: true })
		expect(wrapper.findAll('.ai-assistant-status li').map((l) => l.classes())).toEqual([
			expect.arrayContaining(['ai-status--active']),
			expect.arrayContaining(['ai-status--active']),
		])
	})

	it('sendet die gewählte Quelle Assistent beim Speichern', async () => {
		const wrapper = await mountAdmin({ aiSource: 'assistant', aiAssistant: { text: true, ocr: false } })
		vi.mocked(SettingsService.updateAdminSettings).mockResolvedValue({ aiSource: 'assistant' } as never)

		await (wrapper.vm as unknown as Vm).saveAiSettings()

		expect(vi.mocked(SettingsService.updateAdminSettings).mock.calls[0][0]).toMatchObject({ aiSource: 'assistant' })
	})

	it('behält den Assistent-Status, wenn die Antwort keinen liefert, und normalisiert eine unbekannte Quelle', async () => {
		const wrapper = await mountAdmin({ aiSource: 'assistant', aiAssistant: { text: true, ocr: true } })
		const vm = wrapper.vm as unknown as Vm
		vi.mocked(SettingsService.updateAdminSettings).mockResolvedValue({ aiSource: 'bogus' } as never)

		await vm.saveAiSettings()

		expect(vm.adminSettings.aiSource).toBe('own')
		expect(vm.adminSettings.aiAssistant).toEqual({ text: true, ocr: true })
	})
})
