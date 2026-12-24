/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { McpKey, McpKeyList } from '../services/McpKeyService'
import { PasswordConfirmationCancelled } from '../services/passwordConfirmation'
import McpKeysSettings from './McpKeysSettings.vue'

const service = vi.hoisted(() => ({ list: vi.fn(), create: vi.fn(), revoke: vi.fn() }))
vi.mock('../services/McpKeyService', () => ({ default: service }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/dialogs', () => dialogs)
const copyText = vi.hoisted(() => vi.fn())
vi.mock('../utils/clipboard', () => ({ copyText }))
vi.mock('../werkplusLinks', () => ({ werkplusLinks: () => ({ buy: 'https://werkwolke.de/preis?app=vertragswerk' }) }))

const { stub } = vi.hoisted(() => ({
	stub: (name: string, template: string, props: string[] = []) => ({
		default: { name, props, emits: ['click', 'update:modelValue', 'update:open'], template },
	}),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => stub('NcButton', '<button class="stub-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>', ['variant', 'disabled']))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => stub('NcNoteCard', '<div :class="[\'stub-note\', \'stub-note--\' + type]"><slot>{{ text }}</slot></div>', ['type', 'text']))
vi.mock('@nextcloud/vue/components/NcTextField', () => stub('NcTextField', '<input class="stub-field" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" @keydown.enter="$emit(\'keydown\', $event)">', ['modelValue']))
vi.mock('@nextcloud/vue/components/NcCheckboxRadioSwitch', () => stub('NcCheckboxRadioSwitch', '<button class="stub-switch" :data-on="modelValue" @click="$emit(\'update:modelValue\', !modelValue)"><slot /></button>', ['modelValue', 'disabled']))
vi.mock('@nextcloud/vue/components/NcDialog', () => stub('NcDialog', '<div v-if="open" class="stub-dialog"><slot /><slot name="actions" /></div>', ['open', 'name']))

const key: McpKey = { id: 7, name: 'Laptop', readOnly: true, createdAt: 1700000000, expiresAt: 1800000000, expired: false, lastUsedAt: null }
const stand = (overrides: Partial<McpKeyList> = {}): McpKeyList => ({
	enabled: true,
	licensed: true,
	url: 'https://nc.example/apps/contractmanager/mcp',
	keyDays: 90,
	maxKeys: 5,
	keys: [key],
	allowed: true,
	...overrides,
})

function buttons(wrapper: ReturnType<typeof mount>, label: string) {
	return wrapper.findAll('button').filter((b) => b.text() === label)
}

async function mountLoaded(list = stand()) {
	service.list.mockResolvedValue(list)
	const wrapper = mount(McpKeysSettings)
	await flushPromises()
	return wrapper
}

describe('McpKeysSettings', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('shows the server address and lists the keys', async () => {
		const wrapper = await mountLoaded()

		expect((wrapper.find('#mcp-keys-url').element as HTMLInputElement).value).toBe('https://nc.example/apps/contractmanager/mcp')
		expect(wrapper.find('tbody th').text()).toContain('Laptop')
		expect(wrapper.find('tbody th').text()).toContain('Nur lesen')
		expect(wrapper.find('tbody').text()).toContain('Noch nie')
		expect(wrapper.text()).toContain('Ein Schlüssel gilt 90 Tage.')
	})

	it('shows the token once and clears it on close', async () => {
		service.create.mockResolvedValue({ token: 'vwk_secret', key })
		const wrapper = await mountLoaded()
		expect(wrapper.find('.stub-note--success').exists()).toBe(false)

		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(service.create).toHaveBeenCalledWith('Neu', false)
		const box = wrapper.find('.stub-note--success')
		expect((box.find('.stub-field').element as HTMLInputElement).value).toBe('vwk_secret')
		expect(box.text()).toContain('nur dieses eine Mal')

		await buttons(wrapper, 'Schließen')[0]!.trigger('click')
		expect(wrapper.html()).not.toContain('vwk_secret')
	})

	it('puts the new key into ready commands for every tool until closed', async () => {
		service.create.mockResolvedValue({ token: 'vwk_secret', key })
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		const commands = wrapper.find('.stub-note--success').findAll('pre').map((pre) => pre.text())
		expect(commands).toHaveLength(3)
		expect(commands[0]).toContain('claude mcp add --transport http vertragswerk https://nc.example/apps/contractmanager/mcp --header "Authorization: Bearer vwk_secret"')
		expect(commands[1]).toContain('opencode mcp add vertragswerk --global --url https://nc.example/apps/contractmanager/mcp --header "Authorization=Bearer vwk_secret"')
		expect(commands[2]).toContain('"Authorization": "Bearer vwk_secret"')

		await wrapper.find('.stub-note--success').findAll('.mcp-keys__copy')[1]!.trigger('click')
		expect(copyText).toHaveBeenCalledWith(commands[1])

		await buttons(wrapper, 'Schließen')[0]!.trigger('click')
		expect(wrapper.html()).not.toContain('vwk_secret')
	})

	it('lists OpenCode with a placeholder when no new key is shown', async () => {
		const wrapper = await mountLoaded()

		const setup = wrapper.find('.mcp-keys__setup').text()
		expect(setup).toContain('OpenCode')
		expect(setup).toContain('Authorization=Bearer DEIN_SCHLÜSSEL')
	})

	it('copies the token', async () => {
		service.create.mockResolvedValue({ token: 'vwk_secret', key })
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		await wrapper.find('.stub-note--success').findAll('button')[0]!.trigger('click')

		expect(copyText).toHaveBeenCalledWith('vwk_secret')
	})

	it('sends the read-only switch', async () => {
		service.create.mockResolvedValue({ token: 'x', key })
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await wrapper.find('.stub-switch').trigger('click')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(service.create).toHaveBeenCalledWith('Neu', true)
	})

	it('keeps the create button disabled without a name', async () => {
		const wrapper = await mountLoaded()

		expect(buttons(wrapper, 'Schlüssel erzeugen')[0]!.attributes('disabled')).toBeDefined()
	})

	it.each([[409, 'Zu viele Schlüssel.'], [402, 'Teil von WerkPlus.'], [403, 'Keine Rolle.'], [400, 'Name fehlt.']])('shows the server message on %i', async (status, error) => {
		service.create.mockRejectedValue({ response: { status, data: { error } } })
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toBe(error)
		expect(wrapper.find('.stub-note--success').exists()).toBe(false)
	})

	it('shows the cancel message as a note, not as a failure toast', async () => {
		service.create.mockRejectedValue(new PasswordConfirmationCancelled())
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toBe('Die Passwortbestätigung wurde abgebrochen.')
		expect(dialogs.showError).not.toHaveBeenCalled()
	})

	it('renders the key limits with plural forms', async () => {
		let wrapper = await mountLoaded(stand({ maxKeys: 1, keyDays: 1 }))
		expect(wrapper.text()).toContain('Höchstens 1 gültiger Schlüssel.')
		expect(wrapper.text()).toContain('Ein Schlüssel gilt 1 Tag.')
		wrapper = await mountLoaded(stand({ maxKeys: 5, keyDays: 90 }))
		expect(wrapper.text()).toContain('Höchstens 5 gültige Schlüssel.')
		expect(wrapper.text()).toContain('Ein Schlüssel gilt 90 Tage.')
	})

	it('reports other create errors as a toast', async () => {
		service.create.mockRejectedValue({ response: { status: 500, data: {} } })
		const wrapper = await mountLoaded()
		await wrapper.find('#mcp-keys-name').setValue('Neu')
		await buttons(wrapper, 'Schlüssel erzeugen')[0]!.trigger('click')
		await flushPromises()

		expect(dialogs.showError).toHaveBeenCalledWith('Schlüssel konnte nicht erzeugt werden')
	})

	it('revokes only after confirmation', async () => {
		service.revoke.mockResolvedValue(undefined)
		const wrapper = await mountLoaded()

		await buttons(wrapper, 'Widerrufen')[0]!.trigger('click')
		expect(service.revoke).not.toHaveBeenCalled()
		expect(wrapper.find('.stub-dialog').text()).toContain('Schlüssel „Laptop“ widerrufen?')

		service.list.mockResolvedValue(stand({ keys: [] }))
		await wrapper.find('.stub-dialog').findAll('button').filter((b) => b.text() === 'Widerrufen')[0]!.trigger('click')
		await flushPromises()

		expect(service.revoke).toHaveBeenCalledWith(7)
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)
		expect(wrapper.text()).toContain('Du hast noch keinen Schlüssel.')
	})

	it('marks expired keys', async () => {
		const wrapper = await mountLoaded(stand({ keys: [{ ...key, expired: true }] }))

		expect(wrapper.find('.mcp-keys__expired').text()).toBe('Abgelaufen')
	})

	it('names WerkPlus when not licensed', async () => {
		const wrapper = await mountLoaded(stand({ licensed: false }))

		expect(wrapper.find('.stub-note--info').text()).toContain('Teil von WerkPlus')
		expect(wrapper.find('.werkplus-unlock').attributes('href')).toContain('werkwolke.de')
	})

	it('tells users to ask the administration when the endpoint is off', async () => {
		const wrapper = await mountLoaded(stand({ enabled: false }))

		expect(wrapper.find('.stub-note--info').text()).toContain('noch nicht eingeschaltet')
		expect(wrapper.find('.werkplus-unlock').exists()).toBe(false)
	})

	it('shows the 403 message of the server on load', async () => {
		service.list.mockRejectedValue({ response: { status: 403, data: { error: 'Keine VertragsWerk-Rolle.' } } })
		const wrapper = mount(McpKeysSettings)
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toBe('Keine VertragsWerk-Rolle.')
	})

	it('shows a generic message when loading fails', async () => {
		service.list.mockRejectedValue(new Error('network'))
		const wrapper = mount(McpKeysSettings)
		await flushPromises()

		expect(wrapper.find('.stub-note--error').text()).toBe('Der Stand des KI-Zugriffs konnte nicht geladen werden.')
	})

	describe('without the right to create keys', () => {
		const noAccessHint = 'Du hast keinen Zugriff mehr auf VertragsWerk. Deine Schlüssel funktionieren deshalb nicht, würden aber wieder gelten, sobald du den Zugriff zurückbekommst. Hier kannst du sie widerrufen.'

		it('shows the hint and the keys with revoke, nothing else', async () => {
			const wrapper = await mountLoaded(stand({ allowed: false, licensed: false }))

			expect(wrapper.text()).toContain(noAccessHint)
			expect(wrapper.find('tbody th').text()).toContain('Laptop')
			expect(buttons(wrapper, 'Widerrufen')).toHaveLength(1)
			expect(wrapper.find('#mcp-keys-url').exists()).toBe(false)
			expect(wrapper.find('#mcp-keys-name').exists()).toBe(false)
			expect(buttons(wrapper, 'Schlüssel erzeugen')).toHaveLength(0)
			expect(wrapper.find('.mcp-keys__setup').exists()).toBe(false)
			expect(wrapper.find('.werkplus-unlock').exists()).toBe(false)
			expect(wrapper.text()).not.toContain('WerkPlus')
			expect(wrapper.text()).not.toContain('Höchstens')
			expect(wrapper.text()).not.toContain('Ein KI-Werkzeug wie Claude Code')
		})

		it('does not announce a switched-off endpoint', async () => {
			const wrapper = await mountLoaded(stand({ allowed: false, enabled: false }))

			expect(wrapper.text()).not.toContain('noch nicht eingeschaltet')
		})

		it('still revokes after confirmation', async () => {
			service.revoke.mockResolvedValue(undefined)
			const wrapper = await mountLoaded(stand({ allowed: false }))
			await buttons(wrapper, 'Widerrufen')[0]!.trigger('click')
			service.list.mockResolvedValue(stand({ allowed: false, keys: [] }))
			await wrapper.find('.stub-dialog').findAll('button').filter((b) => b.text() === 'Widerrufen')[0]!.trigger('click')
			await flushPromises()

			expect(service.revoke).toHaveBeenCalledWith(7)
			expect(wrapper.text()).not.toContain(noAccessHint)
		})

		it('shows nothing without keys', async () => {
			const wrapper = await mountLoaded(stand({ allowed: false, keys: [] }))

			expect(wrapper.text()).toBe('')
			expect(wrapper.find('table').exists()).toBe(false)
		})
	})

	describe('quiet mode', () => {
		it('shows no error box when loading fails', async () => {
			service.list.mockRejectedValue(new Error('network'))
			const wrapper = mount(McpKeysSettings, { props: { quiet: true } })
			await flushPromises()

			expect(wrapper.find('.stub-note--error').exists()).toBe(false)
			expect(wrapper.text()).toBe('')
		})

		it('shows the keys with revoke once the list is loaded', async () => {
			service.list.mockResolvedValue(stand({ allowed: false }))
			const wrapper = mount(McpKeysSettings, { props: { quiet: true } })
			await flushPromises()

			expect(wrapper.find('tbody th').text()).toContain('Laptop')
			expect(buttons(wrapper, 'Widerrufen')).toHaveLength(1)
		})

		it('shows nothing before the list is loaded', () => {
			service.list.mockReturnValue(new Promise(() => {}))
			const wrapper = mount(McpKeysSettings, { props: { quiet: true } })

			expect(wrapper.text()).toBe('')
		})
	})
})
