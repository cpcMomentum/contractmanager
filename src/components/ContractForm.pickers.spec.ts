/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { useContractsStore } from '../store/contracts'
import { translate, translatePlural } from '@nextcloud/l10n'
import ContractForm from './ContractForm.vue'

const { stub } = vi.hoisted(() => ({
	stub: (name: string, props: string[] = []) => ({
		default: { name, props, template: '<div><slot /><slot name="icon" /></div>' },
	}),
}))
vi.mock('@nextcloud/vue/components/NcModal', () => stub('NcModal'))
vi.mock('@nextcloud/vue/components/NcButton', () => stub('NcButton'))
vi.mock('@nextcloud/vue/components/NcSelect', () => stub('NcSelect', ['filterable', 'placeholder', 'options', 'modelValue']))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => stub('NcCheckboxRadioSwitch'))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => stub('NcLoadingIcon'))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => stub('NcNoteCard'))
vi.mock('@nextcloud/dialogs', () => ({ getFilePickerBuilder: vi.fn(), showSuccess: vi.fn(), showError: vi.fn(), showWarning: vi.fn() }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'admin' }) }))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn().mockResolvedValue({ data: {} }), post: vi.fn() } }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: (_app: string, _key: string, fallback: unknown) => fallback }))
vi.mock('../services/ExtractionService', () => ({ default: { getStatus: vi.fn().mockRejectedValue(new Error('x')) } }))
vi.mock('../services/SettingsService', () => ({ default: { getUserSettings: vi.fn().mockResolvedValue({}) } }))
vi.mock('../services/ContactService', () => ({ default: { isAvailable: vi.fn().mockResolvedValue(false) } }))
vi.mock('../services/ContractService', () => ({ default: { getVendors: vi.fn().mockResolvedValue([]), getReminderOptOut: vi.fn() } }))

describe('ContractForm: Personen- und Gruppensuche', () => {
	it('filtert die Treffer des Servers nicht noch einmal nach dem Anzeigenamen', async () => {
		// The server matches the login name too; a local filter on the label would drop "testlea" shown as "Lea Testfall".
		const pinia = createPinia()
		setActivePinia(pinia)
		const store = useContractsStore()
		store.permissions = { ...store.permissions, contractAccessAvailable: true, groupResponsibleAvailable: true }
		const wrapper = mount(ContractForm, { props: { show: true }, global: { plugins: [pinia], mocks: { t: translate, n: translatePlural } } })
		await flushPromises()
		;(wrapper.vm as unknown as { form: Record<string, unknown> }).form.isPrivate = true
		await flushPromises()

		const pickers = wrapper.findAllComponents({ name: 'NcSelect' }).filter(s => /suchen/.test(String(s.props('placeholder'))))
		expect(pickers.length).toBeGreaterThanOrEqual(2)
		for (const picker of pickers) {
			expect(picker.props('filterable'), String(picker.props('placeholder'))).toBe(false)
		}
	})
})
