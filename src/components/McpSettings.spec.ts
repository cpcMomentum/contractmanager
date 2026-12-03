/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { McpStatus } from '../services/McpService'
import McpSettings from './McpSettings.vue'

const get = vi.fn<() => Promise<McpStatus>>()
const setSwitchedOn = vi.fn<(on: boolean) => Promise<McpStatus>>()

vi.mock('../services/McpService', () => ({
	default: {
		get: () => get(),
		setSwitchedOn: (on: boolean) => setSwitchedOn(on),
	},
}))
vi.mock('../werkplusLinks', () => ({ werkplusLinks: () => ({ buy: 'https://werkwolke.de/preis?app=vertragswerk' }) }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({
	default: {
		name: 'NcNoteCard',
		props: ['type', 'text'],
		template: '<div :class="[\'stub-note\', \'stub-note--\' + type]"><slot>{{ text }}</slot></div>',
	},
}))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => ({
	default: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'disabled', 'type'],
		emits: ['update:modelValue'],
		template: '<label class="stub-switch"><input type="checkbox" :checked="modelValue" :disabled="disabled" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
	},
}))

const status = (overrides: Partial<McpStatus> = {}): McpStatus => ({
	switchedOn: false,
	ready: false,
	licensed: true,
	resourceUrl: 'https://cloud.example/apps/contractmanager/mcp',
	clients: 2,
	problems: [],
	...overrides,
})

describe('McpSettings', () => {
	beforeEach(() => {
		get.mockReset()
		setSwitchedOn.mockReset()
	})

	it('names WerkPlus and locks the switch without a license', async () => {
		get.mockResolvedValue(status({ licensed: false }))
		const wrapper = mount(McpSettings)
		await flushPromises()

		expect(wrapper.find('.stub-note--info').text()).toContain('Teil von WerkPlus')
		expect(wrapper.find('.werkplus-unlock').attributes('href')).toContain('werkwolke.de')
		expect(wrapper.find('input').attributes('disabled')).toBeDefined()
	})

	it('keeps an already switched-on endpoint switchable off without a license', async () => {
		get.mockResolvedValue(status({ licensed: false, switchedOn: true }))
		setSwitchedOn.mockResolvedValue(status({ licensed: false, switchedOn: false }))
		const wrapper = mount(McpSettings)
		await flushPromises()

		const input = wrapper.find('input')
		expect(input.attributes('disabled')).toBeUndefined()
		await input.setValue(false)
		await flushPromises()

		expect(setSwitchedOn).toHaveBeenCalledWith(false)
		expect((wrapper.find('input').element as HTMLInputElement).checked).toBe(false)
	})

	it('shows the address to enter in Claude once ready', async () => {
		get.mockResolvedValue(status({ switchedOn: true, ready: true }))
		const wrapper = mount(McpSettings)
		await flushPromises()

		expect(wrapper.find('.stub-note--success code').text()).toBe('https://cloud.example/apps/contractmanager/mcp')
		expect(wrapper.find('.stub-note--info').exists()).toBe(false)
	})

	it('lists what is missing while switched on', async () => {
		get.mockResolvedValue(status({ switchedOn: true, problems: ['oidc fehlt', 'URL fehlt'] }))
		const wrapper = mount(McpSettings)
		await flushPromises()

		expect(wrapper.findAll('.stub-note--warning p').map((p) => p.text())).toEqual(['oidc fehlt', 'URL fehlt'])
	})

	it('shows the server message when switching on is refused', async () => {
		get.mockResolvedValue(status())
		setSwitchedOn.mockRejectedValue({ response: { data: { error: 'Der KI-Zugriff über MCP ist Teil von WerkPlus.' } } })
		const wrapper = mount(McpSettings)
		await flushPromises()

		await wrapper.find('input').setValue(true)
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toBe('Der KI-Zugriff über MCP ist Teil von WerkPlus.')
	})
})
