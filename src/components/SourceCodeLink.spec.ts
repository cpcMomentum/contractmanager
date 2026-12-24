/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const links = vi.hoisted(() => ({ source: '' }))
vi.mock('../werkplusLinks', () => ({ werkplusLinks: () => links }))

vi.mock('@nextcloud/vue/components/NcAppNavigationItem', () => ({
	default: {
		name: 'NcAppNavigationItem',
		props: ['name', 'href'],
		template: '<li><a :href="href" target="_blank">{{ name }}</a></li>',
	},
}))

const { default: SourceCodeLink } = await import('./SourceCodeLink.vue')

const SOURCE = 'https://werkwolke.de/quellcode?app=vertragswerk&version=1.18.0'

describe('SourceCodeLink', () => {
	beforeEach(() => {
		links.source = SOURCE
	})

	it('links to the source of the installed version in a new tab without referrer', async () => {
		const wrapper = mount(SourceCodeLink, { attachTo: document.body })
		await wrapper.vm.$nextTick()
		const link = wrapper.find('a')
		expect(link.attributes('href')).toBe(SOURCE)
		expect(link.attributes('target')).toBe('_blank')
		expect(link.attributes('rel')).toBe('noopener noreferrer')
		expect(link.text()).toContain('Quellcode (AGPL)')
		wrapper.unmount()
	})

	it('renders nothing without an address from the backend', () => {
		links.source = ''
		expect(mount(SourceCodeLink).find('a').exists()).toBe(false)
	})
})
