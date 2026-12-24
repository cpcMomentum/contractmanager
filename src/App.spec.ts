/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { translate, translatePlural } from '@nextcloud/l10n'
import App from './App.vue'

const contracts = vi.hoisted(() => ({ hasRole: false }))
vi.mock('./store/contracts', async () => {
	const { defineStore } = await import('pinia')
	return {
		useContractsStore: defineStore('contracts', {
			state: () => ({ permissionsLoaded: false }),
			getters: {
				allContracts: () => [],
				archivedContracts: () => [],
				trashedContracts: () => [],
				canEdit: () => false,
				hasRole: () => contracts.hasRole,
			},
			actions: {
				async fetchPermissions() {
					this.permissionsLoaded = true
				},
				fetchArchivedContracts: vi.fn(),
				fetchTrashedContracts: vi.fn(),
				setContractCategory: vi.fn(),
			},
		}),
	}
})
vi.mock('./store/categories', async () => {
	const { defineStore } = await import('pinia')
	return { useCategoriesStore: defineStore('categories', { getters: { allCategories: () => [] } }) }
})

const { box } = vi.hoisted(() => ({
	box: (name: string, template = '<div><slot /><slot name="icon" /></div>', props: string[] = []) => ({ default: { name, props, template } }),
}))
vi.mock('@nextcloud/vue/components/NcContent', () => box('NcContent'))
vi.mock('@nextcloud/vue/components/NcAppContent', () => box('NcAppContent'))
vi.mock('@nextcloud/vue/components/NcAppNavigation', () => box('NcAppNavigation', '<nav><slot /><slot name="footer" /></nav>'))
vi.mock('@nextcloud/vue/components/NcAppNavigationItem', () => box('NcAppNavigationItem'))
vi.mock('@nextcloud/vue/components/NcCounterBubble', () => box('NcCounterBubble'))
vi.mock('@nextcloud/vue/components/NcTextField', () => box('NcTextField'))
vi.mock('@nextcloud/vue/components/NcEmptyContent', () => box('NcEmptyContent', '<section class="stub-empty"><h2>{{ name }}</h2><p>{{ description }}</p><slot /><slot name="icon" /><slot name="action" /></section>', ['name', 'description']))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('./views/ContractList.vue', () => box('ContractList'))
vi.mock('./views/ArchiveView.vue', () => box('ArchiveView'))
vi.mock('./views/TrashView.vue', () => box('TrashView'))
vi.mock('./views/SettingsView.vue', () => box('SettingsView'))
vi.mock('./views/AdminView.vue', () => box('AdminView'))
vi.mock('./components/WhatsNewDialog.vue', () => box('WhatsNewDialog'))
vi.mock('./components/SourceCodeLink.vue', () => box('SourceCodeLink'))
vi.mock('./components/McpKeysSettings.vue', () => ({
	default: { name: 'McpKeysSettings', props: ['quiet'], template: '<div class="stub-mcp-keys" />' },
}))

async function mountApp() {
	const wrapper = mount(App, {
		global: { plugins: [createPinia()], mocks: { t: translate, n: translatePlural } },
	})
	await flushPromises()
	return wrapper
}

describe('App without a VertragsWerk role', () => {
	beforeEach(() => {
		contracts.hasRole = false
	})

	it('keeps the explanation and adds the own keys below it, in quiet mode', async () => {
		const wrapper = await mountApp()

		expect(wrapper.find('.stub-empty h2').text()).toBe('Kein Zugriff auf VertragsWerk')
		expect(wrapper.find('.stub-empty p').text()).toContain('Dir wurde noch keine Rolle')
		const keys = wrapper.findComponent({ name: 'McpKeysSettings' })
		expect(keys.exists()).toBe(true)
		expect(keys.props('quiet')).toBe(true)
	})

	it('puts the keys into the action slot so the empty page keeps its layout', async () => {
		const wrapper = await mountApp()

		expect(wrapper.find('.stub-empty .no-access-keys .stub-mcp-keys').exists()).toBe(true)
	})
})

describe('App with a role', () => {
	it('does not mount the key list on the main page', async () => {
		contracts.hasRole = true
		const wrapper = await mountApp()

		expect(wrapper.findComponent({ name: 'McpKeysSettings' }).exists()).toBe(false)
	})
})

describe('App with a VertragsWerk role', () => {
	it('shows the source code link to a person without admin rights', async () => {
		contracts.hasRole = true
		const wrapper = mount(App, {
			global: { plugins: [createPinia()], mocks: { t: translate, n: translatePlural, $isAdmin: false } },
		})
		await flushPromises()

		expect(wrapper.findComponent({ name: 'SourceCodeLink' }).exists()).toBe(true)
	})
})
