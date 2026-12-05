/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import axios from '@nextcloud/axios'
import McpKeyService from './McpKeyService'
import { confirmPassword } from './passwordConfirmation'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path: string) => path }))
vi.mock('./passwordConfirmation', () => ({ confirmPassword: vi.fn() }))

const key = { id: 7, name: 'Laptop', readOnly: true, createdAt: 1, expiresAt: 2, expired: false, lastUsedAt: null }

describe('McpKeyService', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('loads the list from /api/mcp/keys', async () => {
		const stand = { enabled: true, licensed: true, url: 'https://x/mcp', keyDays: 90, keys: [key] }
		vi.mocked(axios.get).mockResolvedValue({ data: stand })

		await expect(McpKeyService.list()).resolves.toEqual(stand)
		expect(axios.get).toHaveBeenCalledWith('/apps/contractmanager/api/mcp/keys')
	})

	it('creates only after the password confirmation', async () => {
		let confirm = (): void => {}
		vi.mocked(confirmPassword).mockReturnValue(new Promise<void>((resolve) => {
			confirm = resolve
		}))
		vi.mocked(axios.post).mockResolvedValue({ data: { token: 'secret', key } })

		const running = McpKeyService.create('Laptop', true)
		await Promise.resolve()
		expect(axios.post).not.toHaveBeenCalled()

		confirm()
		await expect(running).resolves.toEqual({ token: 'secret', key })
		expect(axios.post).toHaveBeenCalledWith('/apps/contractmanager/api/mcp/keys', { name: 'Laptop', readOnly: true })
	})

	it('sends nothing when the confirmation is cancelled', async () => {
		vi.mocked(confirmPassword).mockRejectedValue(new Error('cancelled'))

		await expect(McpKeyService.create('Laptop', false)).rejects.toThrow('cancelled')
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('revokes by id', async () => {
		vi.mocked(axios.delete).mockResolvedValue({})

		await McpKeyService.revoke(7)

		expect(axios.delete).toHaveBeenCalledWith('/apps/contractmanager/api/mcp/keys/7')
	})
})
