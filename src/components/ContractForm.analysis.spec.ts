/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { translate, translatePlural } from '@nextcloud/l10n'
import { getFilePickerBuilder, showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import ExtractionService from '../services/ExtractionService'
import ContractForm from './ContractForm.vue'

const { stub } = vi.hoisted(() => ({
	stub: (name: string) => ({
		default: {
			name,
			props: ['disabled'],
			emits: ['click'],
			template: '<div :data-disabled="disabled"><slot /><slot name="icon" /></div>',
		},
	}),
}))
vi.mock('@nextcloud/vue/components/NcModal', () => stub('NcModal'))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: { name: 'NcButton', props: ['disabled'], emits: ['click'], template: '<button type="button" :disabled="disabled" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>' },
}))
vi.mock('@nextcloud/vue/components/NcSelect', () => stub('NcSelect'))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => stub('NcCheckboxRadioSwitch'))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => stub('NcLoadingIcon'))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => stub('NcNoteCard'))
vi.mock('@nextcloud/dialogs', () => ({ getFilePickerBuilder: vi.fn(), showSuccess: vi.fn(), showError: vi.fn(), showWarning: vi.fn() }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'admin' }) }))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn().mockResolvedValue({ data: {} }), post: vi.fn() } }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: (_app: string, _key: string, fallback: unknown) => fallback }))
vi.mock('../services/ExtractionService', () => ({ default: { getStatus: vi.fn(), extractFromPdf: vi.fn() } }))
vi.mock('../services/SettingsService', () => ({ default: { getUserSettings: vi.fn().mockResolvedValue({}) } }))
vi.mock('../services/ContactService', () => ({ default: { isAvailable: vi.fn().mockResolvedValue(false) } }))
vi.mock('../services/ContractService', () => ({ default: { getVendors: vi.fn().mockResolvedValue([]), getReminderOptOut: vi.fn() } }))

const STANDARD = 'PDF-Vertrag analysieren und Felder automatisch ausfüllen'
const ASSISTANT = 'Die Analyse läuft über den Nextcloud-Assistenten und kann etwas dauern.'

type Vm = {
	aiSource: string
	aiAvailable: boolean
	extracting: boolean
	extractionAbort: AbortController | null
	form: Record<string, unknown>
	extractionNotes: string | null
}

async function mountForm(status: Record<string, unknown> = { configured: true, source: 'own' }) {
	vi.mocked(ExtractionService.getStatus).mockResolvedValue(status as never)
	const wrapper = mount(ContractForm, {
		attachTo: document.body,
		props: { show: true },
		global: {
			plugins: [createPinia()],
			mocks: { t: translate, n: translatePlural },
		},
	})
	await flushPromises()
	return wrapper
}

function pickFile(path: string | null) {
	vi.mocked(getFilePickerBuilder).mockReturnValue({
		setMultiSelect() { return this },
		setType() { return this },
		setMimeTypeFilter() { return this },
		build: () => ({ pick: vi.fn().mockResolvedValue(path) }),
	} as never)
}

const hint = (wrapper: ReturnType<typeof mount>) => wrapper.find('.ai-hint').text()

describe('ContractForm: Dokumentanalyse', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		pickFile('/Verträge/a.pdf')
	})

	it('übernimmt die Quelle aus dem Status', async () => {
		const wrapper = await mountForm({ configured: true, source: 'assistant' })

		expect((wrapper.vm as unknown as Vm).aiSource).toBe('assistant')
		expect((wrapper.vm as unknown as Vm).aiAvailable).toBe(true)
	})

	it('nimmt eigene Eintragung, wenn der Status keine Quelle nennt', async () => {
		const wrapper = await mountForm({ configured: true })

		expect((wrapper.vm as unknown as Vm).aiSource).toBe('own')
	})

	it('blendet den Analyse-Bereich aus, wenn die KI nicht eingerichtet ist', async () => {
		vi.mocked(ExtractionService.getStatus).mockRejectedValue(new Error('x'))
		const wrapper = mount(ContractForm, { props: { show: true }, global: { plugins: [createPinia()], mocks: { t: translate, n: translatePlural } } })
		await flushPromises()

		expect(wrapper.find('.ai-section').exists()).toBe(false)
		expect((wrapper.vm as unknown as Vm).aiSource).toBe('own')
	})

	it.each([
		['assistant', ASSISTANT],
		['own', STANDARD],
	])('zeigt während der Analyse bei Quelle %s den passenden Hinweis, davor den Standardtext', async (source, during) => {
		const wrapper = await mountForm({ configured: true, source })
		let release: (v: unknown) => void = () => {}
		vi.mocked(ExtractionService.extractFromPdf).mockReturnValue(new Promise((resolve) => { release = resolve }) as never)
		expect(hint(wrapper)).toBe(STANDARD)

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect((wrapper.vm as unknown as Vm).extracting).toBe(true)
		expect(hint(wrapper)).toBe(during)

		release({ success: false, error: 'x' })
		await flushPromises()
		expect(hint(wrapper)).toBe(STANDARD)
	})

	it('übergibt dem Dienst Pfad und Abbruch-Signal und übernimmt das Ergebnis', async () => {
		const wrapper = await mountForm()
		vi.mocked(ExtractionService.extractFromPdf).mockResolvedValue({
			success: true,
			data: { name: 'Strom', vendor: 'Stadtwerke', confidence: 0.9, extractionNotes: 'Preis geschätzt' },
		} as never)

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		const [path, signal] = vi.mocked(ExtractionService.extractFromPdf).mock.calls[0]
		expect(path).toBe('/Verträge/a.pdf')
		expect(signal).toBeInstanceOf(AbortSignal)
		const vm = wrapper.vm as unknown as Vm
		expect(vm.form.name).toBe('Strom')
		expect(vm.form.vendor).toBe('Stadtwerke')
		expect(vm.form.mainDocument).toBe('/Verträge/a.pdf')
		expect(vm.extractionNotes).toBe('Preis geschätzt')
		expect(showSuccess).toHaveBeenCalledWith('Vertragsdaten erfolgreich erkannt')
		expect(showError).not.toHaveBeenCalled()
		expect(vm.extracting).toBe(false)
		expect(vm.extractionAbort).toBeNull()
	})

	it('warnt bei niedriger Erkennungsgenauigkeit', async () => {
		const wrapper = await mountForm()
		vi.mocked(ExtractionService.extractFromPdf).mockResolvedValue({ success: true, data: { name: 'X', confidence: 0.2 } } as never)

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(showWarning).toHaveBeenCalled()
		expect(showSuccess).not.toHaveBeenCalled()
	})

	it('zeigt die Fehlermeldung aus der Antwort des Servers', async () => {
		const wrapper = await mountForm()
		vi.spyOn(console, 'error').mockImplementation(() => {})
		vi.mocked(ExtractionService.extractFromPdf).mockRejectedValue({ response: { data: { error: 'Kein Textanbieter im Assistenten' } } })

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledWith('Kein Textanbieter im Assistenten')
		expect((wrapper.vm as unknown as Vm).extracting).toBe(false)
	})

	it('zeigt ohne Meldung vom Server den Standardfehler', async () => {
		const wrapper = await mountForm()
		vi.spyOn(console, 'error').mockImplementation(() => {})
		vi.mocked(ExtractionService.extractFromPdf).mockRejectedValue(new Error('netz'))

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Analyse fehlgeschlagen')
	})

	it('zeigt den Fehler aus einer nicht erfolgreichen Antwort', async () => {
		const wrapper = await mountForm()
		vi.mocked(ExtractionService.extractFromPdf).mockResolvedValue({ success: false, error: 'PDF leer' } as never)

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('PDF leer')
	})

	it('zeigt bei AbortError keinen Fehler und gibt den Zustand frei', async () => {
		const wrapper = await mountForm()
		vi.mocked(ExtractionService.extractFromPdf).mockRejectedValue(new DOMException('aborted', 'AbortError'))

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(showError).not.toHaveBeenCalled()
		const vm = wrapper.vm as unknown as Vm
		expect(vm.extracting).toBe(false)
		expect(vm.extractionAbort).toBeNull()
	})

	it('startet nichts, wenn keine Datei gewählt wird', async () => {
		pickFile(null)
		const wrapper = await mountForm()

		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		expect(ExtractionService.extractFromPdf).not.toHaveBeenCalled()
		expect((wrapper.vm as unknown as Vm).extracting).toBe(false)
	})

	it('bricht beim Schließen der Maske eine laufende Analyse ab', async () => {
		const wrapper = await mountForm()
		let signal: AbortSignal | undefined
		vi.mocked(ExtractionService.extractFromPdf).mockImplementation((_p: string, s?: AbortSignal) => {
			signal = s
			return new Promise((_resolve, reject) => s?.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')))) as never
		})
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()
		const abort = vi.spyOn((wrapper.vm as unknown as Vm).extractionAbort!, 'abort')
		expect(signal?.aborted).toBe(false)

		wrapper.unmount()
		await flushPromises()

		expect(abort).toHaveBeenCalledTimes(1)
		expect(signal?.aborted).toBe(true)
		expect(showError).not.toHaveBeenCalled()
	})

	it('bricht beim Schließen ohne laufende Analyse nichts ab und wirft nicht', async () => {
		const wrapper = await mountForm()

		expect(() => wrapper.unmount()).not.toThrow()
	})

	function hangingExtraction() {
		const signals: AbortSignal[] = []
		const resolvers: Array<(v: unknown) => void> = []
		vi.mocked(ExtractionService.extractFromPdf).mockImplementation((_p: string, s?: AbortSignal) => {
			signals.push(s!)
			return new Promise((resolve) => { resolvers.push(resolve) }) as never
		})
		return { signals, resolvers }
	}

	it('bricht beim Ausblenden der Maske (show=false) die laufende Analyse ab', async () => {
		const wrapper = await mountForm()
		const { signals } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()

		await wrapper.setProps({ show: false })

		expect(signals[0].aborted).toBe(true)
		expect(showSuccess).not.toHaveBeenCalled()
	})

	it('übernimmt ein spätes Ergebnis nach dem Schließen nicht ins Formular', async () => {
		const wrapper = await mountForm()
		const { resolvers } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()
		await wrapper.setProps({ show: false })

		resolvers[0]({ success: true, data: { name: 'Spät', vendor: 'Alt', confidence: 0.9 } })
		await flushPromises()

		const vm = wrapper.vm as unknown as Vm
		expect(vm.form.name).not.toBe('Spät')
		expect(vm.form.mainDocument).not.toBe('/Verträge/a.pdf')
		expect(showSuccess).not.toHaveBeenCalled()
		expect(showWarning).not.toHaveBeenCalled()
		expect(showError).not.toHaveBeenCalled()
	})

	it('startet keine Analyse, wenn die Maske während der Dateiwahl geschlossen wurde', async () => {
		let choose: (path: string) => void = () => {}
		vi.mocked(getFilePickerBuilder).mockReturnValue({
			setMultiSelect() { return this },
			setType() { return this },
			setMimeTypeFilter() { return this },
			build: () => ({ pick: () => new Promise<string>((resolve) => { choose = resolve }) }),
		} as never)
		const wrapper = await mountForm()
		const { signals } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await wrapper.setProps({ show: false })

		choose('/Verträge/a.pdf')
		await flushPromises()

		expect(signals).toHaveLength(0)
		expect((wrapper.vm as unknown as Vm).extracting).toBe(false)
	})

	it('startet keine Analyse im neu geöffneten Formular, wenn die alte Dateiwahl spät zurückkommt', async () => {
		let choose: (path: string) => void = () => {}
		vi.mocked(getFilePickerBuilder).mockReturnValue({
			setMultiSelect() { return this },
			setType() { return this },
			setMimeTypeFilter() { return this },
			build: () => ({ pick: () => new Promise<string>((resolve) => { choose = resolve }) }),
		} as never)
		const wrapper = await mountForm()
		const { signals } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await wrapper.setProps({ show: false })
		await wrapper.setProps({ show: true })

		choose('/Verträge/a.pdf')
		await flushPromises()

		expect(signals).toHaveLength(0)
		expect((wrapper.vm as unknown as Vm).extracting).toBe(false)
	})

	it('startet keine Analyse, wenn das Formular während der Dateiwahl entfernt wurde', async () => {
		let choose: (path: string) => void = () => {}
		vi.mocked(getFilePickerBuilder).mockReturnValue({
			setMultiSelect() { return this },
			setType() { return this },
			setMimeTypeFilter() { return this },
			build: () => ({ pick: () => new Promise<string>((resolve) => { choose = resolve }) }),
		} as never)
		const wrapper = await mountForm()
		const { signals } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		wrapper.unmount()

		choose('/Verträge/a.pdf')
		await flushPromises()

		expect(signals).toHaveLength(0)
	})

	it('zeigt nach Schließen und Wiederöffnen den Analyse-Knopf wieder aktiv', async () => {
		const wrapper = await mountForm()
		hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()
		await wrapper.setProps({ show: false })
		await wrapper.setProps({ show: true })
		await flushPromises()

		const vm = wrapper.vm as unknown as Vm
		expect(vm.extracting).toBe(false)
		expect(vm.extractionAbort).toBeNull()
		expect(wrapper.find('.ai-extract-row button').attributes('disabled')).toBeUndefined()
	})

	it('lässt das Ergebnis einer alten Analyse die neue nicht zurücksetzen', async () => {
		const wrapper = await mountForm()
		const { resolvers } = hangingExtraction()
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()
		await wrapper.setProps({ show: false })
		await wrapper.setProps({ show: true })
		await wrapper.find('.ai-extract-row button').trigger('click')
		await flushPromises()
		const vm = wrapper.vm as unknown as Vm

		resolvers[0]({ success: false, error: 'alt' })
		await flushPromises()

		expect(vm.extracting).toBe(true)
		expect(vm.extractionAbort).not.toBeNull()
	})
})
